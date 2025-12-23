<?php

namespace App\Http\Controllers;

use App\Models\MenuItem;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class MenuItemController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * GET /api/menu-items
     * Pagination, recherche par nom/catégorie, filtre disponibilité.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', MenuItem::class);
        $query = MenuItem::query()->orderBy('name');

        if ($request->filled('q')) {
            $query->where('name', 'like', "%{$request->q}%");
        }
        return response()->json($query->paginate($request->input('per_page', 15)));
    }

    /**
     * GET /api/menu-items/{id}
     */
    public function show(MenuItem $menuItem)
    {
        $this->authorize('view', $menuItem);
        return response()->json($menuItem);
    }

    /**
     * POST /api/menu-items
     */
    public function store(Request $request)
    {
        $this->authorize('create', MenuItem::class);

        $validated = $request->validate([
            'name'        => 'required|string|max:255',
            'category'    => 'required|string|max:255',
            'price'       => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'available'   => 'required|boolean',
            'image'       => 'nullable|image|max:4096',
        ]);

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('menu-items', 'public');
        }

        $menuItem = MenuItem::create($validated);

        return response()->json(['message' => 'Article créé.', 'menuItem' => $menuItem], 201);
    }

    /**
     * PATCH /api/menu-items/{menuItem}
     */
    public function update(Request $request, MenuItem $menuItem)
    {
        $this->authorize('update', $menuItem);

        $validated = $request->validate([
            'name'        => 'sometimes|required|string|max:255',
            'category'    => 'sometimes|required|string|max:255',
            'price'       => 'sometimes|required|numeric|min:0',
            'description' => 'nullable|string',
            'available'   => 'sometimes|required|boolean',
            'image'       => 'nullable|image|max:4096',
        ]);
        if ($request->hasFile('image')) {
            if ($menuItem->image) Storage::disk('public')->delete($menuItem->image);
            $validated['image'] = $request->file('image')->store('menu-items', 'public');
        }

        $menuItem->update($validated);

        return response()->json(['message' => 'Article mis à jour.', 'menuItem' => $menuItem->fresh()]);
    }

    /**
     * DELETE /api/menu-items/{menuItem}
     */
    public function destroy(MenuItem $menuItem)
    {
        $this->authorize('delete', $menuItem);

        if ($menuItem->image) {
            Storage::disk('public')->delete($menuItem->image);
        }
        $menuItem->delete();

        return response()->json(['message' => 'Article supprimé.']);
    }
}
