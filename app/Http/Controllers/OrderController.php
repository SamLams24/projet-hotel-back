<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\MenuItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;

class OrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * Affiche la liste des commandes. (Personnel uniquement)
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Order::class);

        $query = Order::with('orderItems.menuItem')->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('q')) {
            // Recherche sur le nouveau champ 'location'
            $query->where('location', 'like', "%{$request->q}%");
        }

        return response()->json($query->paginate($request->input('per_page', 15)));
    }

    /**
     * Crée une nouvelle commande.
     */
    public function store(Request $request)
    {
        $this->authorize('create', Order::class);

        $validated = $request->validate([
            'order_type' => ['required', Rule::in([Order::TYPE_ROOM_SERVICE, Order::TYPE_RESTAURANT])],
            'location'   => 'required|string|max:255',
            'items'      => 'required|array|min:1',
            'items.*.menu_item_id' => 'required|integer|exists:menu_items,id',
            'items.*.quantity'     => 'required|integer|min:1',
            'note'       => 'nullable|string|max:1000',
        ]);

        $order = DB::transaction(function () use ($validated, $request) {
            $menuItems = MenuItem::find(collect($validated['items'])->pluck('menu_item_id'));
            $total = collect($validated['items'])->sum(function ($item) use ($menuItems) {
                $menuItem = $menuItems->find($item['menu_item_id']);
                return $menuItem->price * $item['quantity'];
            });

            $newOrder = Order::create([
                'user_id'    => $request->user()->id,
                'order_type' => $validated['order_type'],
                'location'   => $validated['location'],
                'status'     => 'pending',
                'total'      => $total,
                'note'       => $validated['note'] ?? null,
            ]);

            foreach ($validated['items'] as $item) {
                $menuItem = $menuItems->find($item['menu_item_id']);
                $newOrder->orderItems()->create([
                    'menu_item_id' => $item['menu_item_id'],
                    'quantity'     => $item['quantity'],
                    'unit_price'   => $menuItem->price,
                    'line_total'   => $menuItem->price * $item['quantity'],
                ]);
            }
            return $newOrder;
        });

        return response()->json(['message' => 'Commande créée.', 'data' => $order->load('orderItems.menuItem')], 201);
    }

    /**
     * Affiche une commande spécifique.
     */
    public function show(Order $order)
    {
        $this->authorize('view', $order);
        return response()->json($order->load('orderItems.menuItem'));
    }

    /**
     * Met à jour le statut d'une commande.
     */
    public function update(Request $request, Order $order)
    {
        $this->authorize('update', $order);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending', 'preparing', 'ready', 'delivered', 'cancelled'])],
        ]);

        $order->update($validated);

        return response()->json(['message' => 'Statut mis à jour.', 'data' => $order->fresh()]);
    }

    /**
     * Annule/Supprime une commande.
     */
    public function destroy(Order $order)
    {
        $this->authorize('delete', $order);

        $order->delete();

        return response()->json(['message' => 'Commande supprimée.']);
    }
}
