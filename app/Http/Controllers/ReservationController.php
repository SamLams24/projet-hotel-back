<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\User;
use FedaPay\FedaPay;
use App\Models\Chambre;
use FedaPay\Transaction;
use App\Models\Reservation;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Requests\UpdateReservationRequest;

class ReservationController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        FedaPay::setEnvironment(env('FEDAPAY_ENVIRONMENT', 'sandbox'));
        FedaPay::setApiKey(env('FEDAPAY_SECRET_KEY'));
    }

    /**
     * Display a listing of the reservations.
     */
    public function index()
    {
        $reservations = Reservation::with(['user', 'chambre'])->paginate(10);
        return response()->json($reservations);
    }

    /**
     * Store a newly created reservation in storage.
     */
    public function store(StoreReservationRequest $request)
    {
        $validated = $request->validated();
        $user = Auth::user();

        try {
            if ($validated['user_id'] != $user->id) {
                if (!$user->can('reservation-create-for-others')) {
                    return response()->json(['message' => 'Action non autorisée. Vous ne pouvez réserver que pour vous-même.'], 403);
                }
            }

            $dateArrive = Carbon::parse($validated['date_arrive']);
            $dateDepart = Carbon::parse($validated['date_depart']);

            // Vérifier que la chambre est disponible
            $chambre = Chambre::findOrFail($validated['chambre_id']);
            if (!$chambre->disponibilite) {
                return response()->json(['message' => 'Cette chambre n\'est pas disponible'], 400);
            }

            // Vérifier qu'il n'y a pas de conflit de réservation
            $existingReservation = Reservation::where('chambre_id', $validated['chambre_id'])
                ->where(function ($query) use ($dateArrive, $dateDepart) {
                    $query->whereBetween('date_arrive', [$dateArrive, $dateDepart])
                        ->orWhereBetween('date_depart', [$dateArrive, $dateDepart]);
                })->exists();

            if ($existingReservation) {
                return response()->json(['message' => 'La chambre est déjà réservée pour cette période'], 400);
            }

             $dureeReservation = Carbon::parse($validated['date_arrive'])->diffInDays(Carbon::parse($validated['date_depart']));

            $reservation = Reservation::create([
                'user_id' => $validated['user_id'],
                'chambre_id' => $validated['chambre_id'],
                'numero_reservation' => 'RES-' . strtoupper(uniqid()),
                'date_arrive' => $validated['date_arrive'],
                'date_depart' => $validated['date_depart'],
                'dure_reservation' => $dureeReservation,
            ]);

            $chambre = Chambre::findOrFail($validated['chambre_id']);
             // Si l'utilisateur qui fait l'action est un réceptionniste (ou rôle supérieur)
        if ($user->can('reservation-create-for-others')) {
            // C'est une réservation en direct, on ne déclenche pas le paiement.
            // On confirme juste la réservation.
            $chambre->disponibilite = 0; 
            $chambre->save();

            return response()->json([
                'success' => true,
                'message' => 'Réservation créée avec succès par le réceptionniste.',
                'reservation' => $reservation
            ], 201);

        } else {
             // C'est un client qui réserve en ligne, on déclenche FedaPay.
            $client = User::findOrFail($validated['user_id']);
            $montantTotal = $chambre->prix_nuite * $dureeReservation;
            
            $nameParts = explode(' ', $client->name);
            $firstName = $nameParts[0];
            $lastName = isset($nameParts[1]) ? $nameParts[1] : '';
           
            // Paiement avec FedaPay
            $transaction = Transaction::create([
                'description' => "Paiement réservation chambre {$chambre->type} (n°{$chambre->numero_chambre}) pour {$dureeReservation} nuit(s)",
                'amount' => $montantTotal,
                'currency' => ['iso' => 'XOF'],
                'customer' => [
                    'firstname' => $firstName,
                    'lastname' => $lastName,
                    'email' => $client->email,
                    'phone_number' => [
                        'number' => $request->phone_number,
                        'country' => 'TG'
                    ]
                ]
            ]);
            $token = $transaction->generateToken();
            
             if ($token) {
                $chambre->disponibilite = 0;
                $chambre->save();
                
                return response()->json([
                    'success' => true,
                    'redirect_url' => $token->url,
                    'reservation' => $reservation
                ]);
            }

             return response()->json(['error' => 'Erreur lors de la génération du lien de paiement'], 500);
        }
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Erreur lors de la création de la réservation',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified reservation.
     */
    public function show($id)
    {
        $reservation = Reservation::with(['user', 'chambre'])->findOrFail($id);

        $user = Auth::user();
        if ($reservation->user_id != $user->id && !$user->can('reservation-list-all')) {
            return response()->json(['message' => 'Accès non autorisé'], 403);
        }

        return response()->json($reservation);
    }

    /**
     * Update the specified reservation in storage.
     */
    public function update(UpdateReservationRequest $request, $id)
    {
        $reservation = Reservation::findOrFail($id);
        $validated = $request->validated();

        try {
            $dateArrive = Carbon::parse($validated['date_arrive']);
            $dateDepart = Carbon::parse($validated['date_depart']);
            $dureeReservation = $dateArrive->diffInDays($dateDepart);

            $reservation->update([
                'date_arrive' => $validated['date_arrive'],
                'date_depart' => $validated['date_depart'],
                'dure_reservation' => $dureeReservation,
            ]);

            return response()->json($reservation);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Erreur lors de la mise à jour',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified reservation from storage.
     */
    public function destroy($id)
    {
        $reservation = Reservation::findOrFail($id);


        try {
            $chambre = $reservation->chambre;
            $chambre->disponibilite = 1;
            $chambre->save();

            $reservation->delete();

            return response()->json(['message' => 'Réservation annulée avec succès']);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Erreur lors de la suppression',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get user's reservations.
     */
    public function userReservations()
    {
        $reservations = Reservation::with('chambre')
            ->where('user_id', Auth::id())
            ->orderBy('date_arrive', 'desc')
            ->get();

        return response()->json($reservations);
    }

    /**
     * Search reservations by date range (admin only).
     */
    public function search(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        $reservations = Reservation::with(['user', 'chambre'])
            ->whereBetween('date_arrive', [$request->start_date, $request->end_date])
            ->orWhereBetween('date_depart', [$request->start_date, $request->end_date])
            ->get();

        return response()->json($reservations);
    }
}
