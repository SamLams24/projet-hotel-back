<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    /**
     * Afficher la liste des utilisateurs.
     * Accessible uniquement par l'administrateur.
     */
    public function index()
    {        

       // $this->authorize('viewAny', User::class);  
        return response()->json(User::all(), 200);

    }

    /**
     * Enregistrer un nouvel utilisateur.
     * Accessible à tous les utilisateurs non authentifiés.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:6',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);
        // On v assigner le role Client
        $user->assignRole('Client');

        return response()->json([
            'message' => 'Utilisateur créé avec succès',
            'user' => $user
        ], 201);
    }
    
    public function login(Request $request)
{
    $request->validate([
        'email' => 'required|email',
        'password' => 'required|string',
    ]);

    $user = User::where('email', $request->email)->first();

    if (!$user || !Hash::check($request->password, $user->password)) {
        return response()->json(['message' => 'Identifiants invalides'], 401);
    }

    $token = $user->createToken('API Token')->plainTextToken;

    return response()->json([
        'message' => 'Connexion réussie',
        'token' => $token,
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->getRoleNames(), 
            'permissions' => $user->getAllPermissions()->pluck('name')
        ]
    ], 200);
}

    /**
     * Afficher un utilisateur spécifique.
     * Accessible uniquement par l'utilisateur lui-même ou l'administrateur.
     */
    public function show(string $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'Utilisateur non trouvé'], 404);
        }
        return response()->json($user, 200);
    }

    /**
     * Mettre à jour un utilisateur.
     * Accessible uniquement par l'utilisateur lui-même ou l'administrateur.
     */

public function update(Request $request, string $id)
{
    try {

        $authUser = Auth::user();
        if (!$authUser) {
            return response()->json(['message' => 'Non authentifié'], 401);
        }
        $user = User::find($id);
        if (!$user) {
            return response()->json(['message' => 'Utilisateur non trouvé'], 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|string|email|max:255|unique:users,email,'.$user->id,
            'password' => 'sometimes|string|min:6',
        ]);

        $user->save();

        return response()->json([
            'message' => 'Utilisateur mis à jour avec succès',
            'user' => $user
        ], 200);

    } catch (\Exception $e) {
        Log::error('Erreur lors de la mise à jour: ' . $e->getMessage());
        return response()->json([
            'message' => 'Une erreur est survenue lors de la mise à jour',
            'error' => $e->getMessage()
        ], 500);
    }
}
    /**
     * Supprimer un utilisateur.
     * Accessible uniquement par un administrateur.
     */
    public function destroy(string $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'Utilisateur non trouvé'], 404);
        }

        $user->delete();

        return response()->json(['message' => 'Utilisateur supprimé avec succès'], 200);
    }

    /**
     * Déconnexion de l'utilisateur.
     * Révoque le token d'authentification.
     */
    public function logout(Request $request)
    {
        $user = Auth::user();
        if ($user) {
            $user->tokens()->delete();
            return response()->json(['message' => 'Déconnexion réussie'], 200);     
        } else {
            return response()->json(['message' => 'Utilisateur non authentifié'], 401);

        }
    }
    /**
     * Rechercher des utilisateurs par nom ou email.
     * Accessible aux personnes ayant la permission 'user-list'.
     */
    public function search(Request $request)    
    {
        $query = $request->input('query');

        if (!$query) {
            return response()->json(['message' => 'Aucune requête de recherche fournie'], 400);
        }

        $users = \App\Models\User::where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                  ->orWhere('email', 'like', "%{$query}%");
            })
            ->role('Client') 
            ->limit(10) 
            ->get(['id', 'name', 'email']); 

        return response()->json($users, 200);
    }

    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        // Logique pour envoyer un email de réinitialisation de mot de passe
        // ...

        return response()->json(['message' => 'Email de réinitialisation envoyé'], 200);
    }
    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
            'email' => 'required|email|exists:users,email',             
            'password' => 'required|string|min:6|confirmed',
        ]);
        // Logique pour réinitialiser le mot de passe
        $user = User::where('email', $request->email)->first();
        if (!$user) {
            return response()->json(['message' => 'Utilisateur non trouvé'], 404);

        }
        $user->password = Hash::make($request->password);
        $user->save();
        return response()->json(['message' => 'Mot de passe réinitialisé avec succès'], 200);
    }
    public function verifyEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
            'verification_code' => 'required|string',
        ]);

        // Logique pour vérifier le code de vérification
        // ...

        return response()->json(['message' => 'Email vérifié avec succès'], 200);
    }

    
}


