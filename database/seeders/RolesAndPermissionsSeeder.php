<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        //
        //On va commencer en reinitialisant le cache des roles et permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        //On va créer les Permisions
        $permissions = [
            //Perm pour gerer les utilisateurs
            'user-list', 'user-create', 'user-edit', 'user-delete',
            //Perm pour gerer les chambres
            'room-list', 'room-create', 'room-edit', 'room-delete',
            // Perm pour gerer les reservations
            'reservation-list-all', 'reservation-create-for-others',//Une reservation créer pour un client donc soit par le receptionniste
            'reservation-list-own', 'reservation-create-own', 'reservation-cancel',
            //Perm pour gerer le bar
            'bar-menu-manage', 'bar-orders-manage', 'bar-stats-view', 
            // Perm du Super Admin , le boss koi
            'role-manage'// pour le moment hihi

        ];

        foreach ($permissions as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        //creation role et assign perm
        //Role client
        $clientRole = Role::firstOrCreate(['name' => 'Client', 'guard_name' => 'web'])->givePermissionTo(['reservation-list-own', 'reservation-create-own']);
        //role receptionniste
        $receptionistRole = Role::firstOrCreate(['name' => 'Receptionist', 'guard_name' => 'web'])
            ->givePermissionTo([
                'room-list', 'room-edit', 
                'reservation-list-all',
                'reservation-create-for-others',
                'reservation-cancel',
                'user-list' 
            ]);
        //role manager du bar
        $barManagerRole = Role::firstOrCreate(['name' => 'Bar-Manager', 'guard_name' => 'web'])->givePermissionTo(['bar-menu-manage', 'bar-orders-manage', 'bar-stats-view']);
        //role du super admin
        $superAdminRole = Role::firstOrCreate(['name' => 'Super-Admin', 'guard_name' => 'web']);
        $superAdminRole->givePermissionTo(Permission::all());
        //Test super admin
        $user = \App\Models\User::firstOrCreate(
            ['email' => 'admin@hotel.com'],
            [
                'name' => 'Super Admin',
                'password' => \Illuminate\Support\Facades\Hash::make('password')
            ]
        );
        $user->assignRole($superAdminRole);
    }
}
