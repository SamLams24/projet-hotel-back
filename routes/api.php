<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ChambreController;


use App\Http\Controllers\BarStatsController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\ReservationController;

// Je vais reclean le fichier

//=======================================
// SECTION 1: ROUTES PUBLIQUES
// No need to be connected
//=======================================

//new utilisateur
Route::post('/users', [UserController::class, 'store']);

//Connxion et reset de pass
Route::post('/users/login', [UserController::class, 'login']);
Route::post('/users/forgot-password', [UserController::class, 'forgotPassword']);
Route::post('/users/reset-password', [UserController::class, 'resetPassword']);

// Consultation de chambres
Route::get('/chambres', [ChambreController::class, 'index']);
Route::get('/chambre/{id}', [ChambreController::class, 'show']);
Route::post('/search_chambres', [ChambreController::class, 'searchChambres']);



// ===================================
// SECTION 2 : ROUTES PROTÉGÉES
// Need to be connected
// ==================================

Route::middleware(['auth:sanctum'])->group(function () {

    Route::post('/users/logout', [UserController::class, 'logout']);
    Route::get('/user', function (Request $request) {
        $user = $request->user();
        $user->load('roles', 'permissions');
        return response()->json($user);
    });
    
    Route::get('/reservations/user/{userId}', [ReservationController::class, 'userReservations'])
        ->middleware('permission:reservation-list-own');

    //Gestion des Chambres : Super-Admin / Réceptionniste
    Route::post('/chambre', [ChambreController::class, 'store'])->middleware('permission:room-create');
    Route::put('/chambre/{id}', [ChambreController::class, 'update'])->middleware('permission:room-edit');
    Route::delete('/chambre/{id}', [ChambreController::class, 'destroy'])->middleware('permission:room-delete');

    //Gestion des Utilisateurs : Super-Admin
    Route::get('/users', [UserController::class, 'index'])->middleware('permission:user-list');
    Route::get('/users/{id}', [UserController::class, 'show'])->middleware('permission:user-list');
    Route::get('/users/search', [UserController::class, 'search'])->middleware('permission:user-list');
    Route::put('/users/{id}', [UserController::class, 'update'])->middleware('permission:user-edit');
    Route::delete('/users/{id}', [UserController::class, 'destroy'])->middleware('permission:user-delete');
    


    //Gestion des Réservations
    Route::post('/reservation', [ReservationController::class, 'store'])->middleware('permission:reservation-create-own|reservation-create-for-others');
    
    //Admins/Réceptionnistes 
    Route::get('/reservations', [ReservationController::class, 'index'])->middleware('permission:reservation-list-all');
    Route::get('/search_reservations', [ReservationController::class, 'search'])->middleware('permission:reservation-list-all');

    Route::get('/reservation/{id}', [ReservationController::class, 'show']); 

    //Gerer reservation : pour l'utilisateur
    Route::put('/reservation/{id}', [ReservationController::class, 'update'])->middleware('permission:reservation-cancel');
    Route::delete('/reservation/{id}', [ReservationController::class, 'destroy'])->middleware('permission:reservation-cancel');

    //Gestion du Bar 
    Route::get('/orders', [OrderController::class, 'index'])->middleware('permission:bar-orders-manage');
    Route::post('/orders', [OrderController::class, 'store'])->middleware('permission:bar-orders-manage');
    Route::put('/orders/{order}/status', [OrderController::class, 'update'])->middleware('permission:bar-orders-manage');
    Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->middleware('permission:bar-orders-manage');
    
    Route::get('/menu-items', [MenuItemController::class, 'index']);
    Route::post('/menu-items', [MenuItemController::class, 'store'])->middleware('permission:bar-menu-manage');
    Route::put('/menu-items/{menuItem}', [MenuItemController::class, 'update'])->middleware('permission:bar-menu-manage');
    Route::delete('/menu-items/{menuItem}', [MenuItemController::class, 'destroy'])->middleware('permission:bar-menu-manage');
    
    Route::get('/categories', [CategoryController::class, 'index']); // pas besoin de perm specifiques
    
    Route::get('/bar-stats', [BarStatsController::class, 'index'])->middleware('permission:bar-stats-view');
});

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return response()->json($request->user());
});
