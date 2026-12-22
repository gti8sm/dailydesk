<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SyncRolePermissions extends Command
{
    protected $signature = 'permissions:sync';
    protected $description = 'Synchronise les permissions des rôles avec le seeder (sans recréer les données)';

    /**
     * Doit refléter EXACTMENT RolesAndPermissionsSeeder : en cas
     * d'ajout/retrait de permission dans le seeder, reporter la
     * modification ici pour que les installations existantes
     * soient mises à jour via cette commande.
     */
    private array $mapping = [
        'admin' => [
            'view_dashboard', 'manage_users', 'manage_families', 'manage_children',
            'import_families', 'export_data', 'manage_settings',
            'view_garderie', 'record_garderie_presence', 'create_garderie_event', 'view_garderie_events',
            'view_cantine', 'record_cantine_presence', 'create_cantine_event', 'view_cantine_events',
            'manage_cantine_menus', 'view_cantine_menus',
            'view_own_children', 'view_own_events', 'manage_notifications',
            'manage_stock', 'view_stock', 'record_stock_movement',
            'notify_event_parents', 'manage_public_site',
        ],
        'admin_mairie' => [
            'view_dashboard', 'manage_users', 'manage_families', 'manage_children',
            'import_families', 'export_data', 'manage_settings',
            'view_garderie', 'record_garderie_presence', 'create_garderie_event', 'view_garderie_events',
            'view_cantine', 'record_cantine_presence', 'create_cantine_event', 'view_cantine_events',
            'manage_cantine_menus', 'view_cantine_menus',
            'view_own_children', 'view_own_events', 'manage_notifications',
            'manage_stock', 'view_stock', 'record_stock_movement',
            'notify_event_parents', 'manage_public_site',
        ],
        'personnel_mairie' => [
            'view_dashboard',
            'view_garderie', 'record_garderie_presence', 'view_garderie_events',
            'view_cantine', 'record_cantine_presence', 'view_cantine_events', 'view_cantine_menus',
        ],
        'enseignant' => [
            'view_dashboard',
            'view_garderie', 'create_garderie_event', 'view_garderie_events',
            'view_cantine', 'create_cantine_event', 'view_cantine_events',
        ],
        'alsh' => [
            'view_dashboard',
            'view_garderie', 'record_garderie_presence', 'create_garderie_event', 'view_garderie_events',
            'view_cantine', 'record_cantine_presence', 'view_cantine_events',
        ],
        'cantine' => [
            'view_dashboard',
            'view_cantine', 'record_cantine_presence', 'create_cantine_event', 'view_cantine_events',
            'manage_cantine_menus', 'view_cantine_menus',
        ],
        'parent' => [
            'view_dashboard',
            'view_own_children', 'view_own_events',
            'view_cantine_menus', 'manage_notifications',
        ],
    ];

    public function handle(): void
    {
        foreach ($this->mapping as $roleName => $permissions) {
            // Crée le rôle s'il manque (installation antérieure à son
            // ajout dans le seeder), sans toucher aux existants
            $role = Role::firstOrCreate(['name' => $roleName]);

            $role->syncPermissions($permissions);
            $this->info("Rôle '{$roleName}' : " . count($permissions) . ' permission(s) appliquée(s).');
        }

        // Le super admin garde toutes les permissions
        $superAdmin = Role::firstOrCreate(['name' => 'super_admin']);
        $superAdmin->syncPermissions(\Spatie\Permission\Models\Permission::all());
        $this->info("Rôle 'super_admin' : toutes les permissions.");

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->info('Synchronisation terminée.');
    }
}
