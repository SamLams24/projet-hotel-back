<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;

class InvoiceController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * Génère une facture pour une réservation donnée.
     * C'est la fonction principale de ce module.
     */
    public function generateForReservation(Reservation $reservation)
    {
        // Vérifier si une facture existe déjà pour éviter les doublons
        if (Invoice::where('reservation_id', $reservation->id)->exists()) {
            return response()->json(['message' => 'Une facture existe déjà pour cette réservation.'], 409);
        }

        $invoice = DB::transaction(function () use ($reservation) {
            // 1. Créer la facture de base
            $newInvoice = Invoice::create([
                'reservation_id' => $reservation->id,
                'invoice_number' => 'INV-' . \date('Y') . '-' . \str_pad(Invoice::count() + 1, 4, '0', \STR_PAD_LEFT),
                'status' => Invoice::STATUS_UNPAID,
                'issued_date' => now(),
                'due_date' => $reservation->date_depart,
            ]);

            $total = 0;

            // 2. Ajouter le coût de la chambre comme première ligne
            $roomCost = $reservation->dure_reservation * $reservation->chambre->prix_nuite;
            $newInvoice->items()->create([
                'description' => "Séjour Chambre {$reservation->chambre->numero_chambre} ({$reservation->dure_reservation} nuits)",
                'quantity' => $reservation->dure_reservation,
                'unit_price' => $reservation->chambre->prix_nuite,
                'line_total' => $roomCost,
            ]);
            $total += $roomCost;

            // 3. Trouver et ajouter toutes les commandes (bar, restaurant) pendant le séjour
            $orders = Order::where('user_id', $reservation->user_id)
                ->whereBetween('created_at', [$reservation->date_arrive, $reservation->date_depart])
                ->get();

            foreach ($orders as $order) {
                $newInvoice->items()->create([
                    'description' => "Commande #" . $order->id . " ({$order->order_type})",
                    'quantity' => 1,
                    'unit_price' => $order->total,
                    'line_total' => $order->total,
                ]);
                $total += $order->total;
            }

            // 4. Mettre à jour le montant total de la facture
            $newInvoice->total_amount = $total;
            $newInvoice->save();

            return $newInvoice;
        });

        return response()->json([
            'message' => 'Facture générée avec succès.',
            'invoice' => $invoice->load('items'),
        ], 201);
    }

    /**
     * Affiche toutes les factures (pour admin).
     */
    public function index()
    {
        $invoices = Invoice::with('reservation.user')->latest()->paginate(15);
        return response()->json($invoices);
    }

    /**
     * Affiche une facture spécifique.
     */
    public function show(Invoice $invoice)
    {
        return response()->json($invoice->load(['items', 'reservation.user', 'reservation.chambre']));
    }

    /**
     * Marque une facture comme payée.
     */
    public function markAsPaid(Invoice $invoice)
    {
        $invoice->status = Invoice::STATUS_PAID;
        $invoice->amount_paid = $invoice->total_amount;
        $invoice->save();

        return response()->json(['message' => 'Facture marquée comme payée.', 'invoice' => $invoice]);
    }
}
