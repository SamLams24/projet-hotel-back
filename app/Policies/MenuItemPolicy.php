<?php

namespace App\Policies;

use App\Models\User;

class MenuItemPolicy
{
    // Seuls les utilisateurs avec la permission 'service-menu-manage' peuvent gérer les articles.
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('service-menu-manage');
    }
    public function view(User $user): bool
    {
        return $user->hasPermissionTo('service-menu-manage');
    }
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('service-menu-manage');
    }
    public function update(User $user): bool
    {
        return $user->hasPermissionTo('service-menu-manage');
    }
    public function delete(User $user): bool
    {
        return $user->hasPermissionTo('service-menu-manage');
    }
}
