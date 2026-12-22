<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\Central\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Artisan;

class TenantController extends Controller
{
    public function index()
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403, 'Accès non autorisé');
        }
        
        $statusFilter = request()->get('status', 'all');
        $query = Tenant::with('domains')->latest();
        
        if ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }
        
        $tenants = $query->paginate(15);
        $statusCounts = [
            'all' => Tenant::count(),
            'active' => Tenant::where('status', 'active')->count(),
            'pending' => Tenant::where('status', 'pending')->count(),
            'prospect' => Tenant::where('status', 'prospect')->count(),
            'suspended' => Tenant::where('status', 'suspended')->count(),
        ];
        
        return view('central.tenants.index', compact('tenants', 'statusFilter', 'statusCounts'));
    }

    public function create()
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403, 'Accès non autorisé');
        }
        
        $plans = SubscriptionPlan::where('is_active', true)->orderBy('sort_order')->get();
        return view('central.tenants.create', compact('plans'));
    }

    public function store(Request $request)
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403, 'Accès non autorisé');
        }
        
        $planSlugs = SubscriptionPlan::where('is_active', true)->pluck('slug')->implode(',');
        
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:tenants,slug|alpha_dash',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:10',
            'insee_code' => 'nullable|string|max:5',
            'population' => 'nullable|integer|min:0',
            'subscription_plan' => "required|in:{$planSlugs}",
            'trial_days' => 'nullable|integer|min:0|max:90',
            'admin_name' => 'required|string|max:255',
            'admin_email' => 'required|email|max:255',
            'admin_login' => 'nullable|string|max:255|regex:/^[a-zA-Z0-9_-]+$/',
            'admin_password' => 'required|string|min:8|confirmed',
        ]);

        try {
            // Créer le tenant
            $tenant = Tenant::create([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'address' => $validated['address'] ?? null,
                'city' => $validated['city'] ?? null,
                'postal_code' => $validated['postal_code'] ?? null,
                'insee_code' => $validated['insee_code'] ?? null,
                'population' => $validated['population'] ?? null,
                'status' => 'active',
                'subscription_plan' => $validated['subscription_plan'],
                'subscription_starts_at' => now(),
                'subscription_expires_at' => now()->addYear(),
                'trial_ends_at' => (!empty($validated['trial_days']) && $validated['trial_days'] > 0) ? now()->addDays((int)$validated['trial_days']) : null,
                'primary_color' => '#3B82F6',
                'secondary_color' => '#6366F1',
                'modules_enabled' => array_keys(config('modules', [])),
                'max_children' => null,
            ]);

            // Créer le domaine
            $baseDomain = config('app.tenant_domain', env('TENANT_DOMAIN', 'dailydesk.fr'));
            $domain = $validated['slug'] . '.' . $baseDomain;
            $tenant->domains()->create(['domain' => $domain]);

            // En single-DB : pas de création de base, juste l'admin et les settings
            $this->createTenantAdmin($tenant, $validated);
            $this->seedTenantSettings($tenant);

            return redirect()
                ->route('central.dashboard')
                ->with('success', "Tenant '{$tenant->name}' créé avec succès ! URL : " . url('/' . $tenant->slug));

        } catch (\Exception $e) {
            if (isset($tenant)) {
                $tenant->delete();
            }
            
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Erreur lors de la création du tenant : ' . $e->getMessage());
        }
    }

    public function show(Tenant $tenant)
    {
        $tenant->load('domains');
        return view('central.tenants.show', compact('tenant'));
    }

    public function edit(Tenant $tenant)
    {
        $plans = SubscriptionPlan::where('is_active', true)->orderBy('sort_order')->get();
        
        // Récupérer l'admin du tenant (single-DB: filtrer par tenant_id)
        $admin = \App\Models\User::where('tenant_id', $tenant->id)
            ->whereHas('roles', fn($q) => $q->where('name', 'admin'))
            ->first();
        
        return view('central.tenants.edit', compact('tenant', 'plans', 'admin'));
    }

    public function update(Request $request, Tenant $tenant)
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403, 'Accès non autorisé');
        }

        $planSlugs = SubscriptionPlan::where('is_active', true)->pluck('slug')->implode(',');
        
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:10',
            'insee_code' => 'nullable|string|max:5',
            'population' => 'nullable|integer|min:0',
            'subscription_plan' => "required|in:{$planSlugs}",
            'status' => 'required|in:active,suspended,cancelled',
            'admin_login' => 'nullable|string|max:255|regex:/^[a-zA-Z0-9_-]+$/',
        ]);

        // Tous les modules sont toujours activés (le plan ne limite plus les modules)
        $validated['modules_enabled'] = array_keys(config('modules', []));
        $validated['max_children'] = null;

        $tenant->update($validated);

        // Mettre à jour le login de l'admin si fourni
        if ($request->has('admin_login')) {
            $admin = \App\Models\User::where('tenant_id', $tenant->id)
                ->whereHas('roles', fn($q) => $q->where('name', 'admin'))
                ->first();
            if ($admin) {
                $admin->update(['login' => $request->input('admin_login')]);
            }
        }

        return redirect()
            ->route('central.tenants.show', $tenant)
            ->with('success', 'Tenant mis à jour avec succès !');
    }

    public function toggleStatus(Tenant $tenant)
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403, 'Accès non autorisé');
        }

        try {
            $newStatus = $tenant->status === 'active' ? 'suspended' : 'active';
            $tenant->update(['status' => $newStatus]);

            // Auto-archive des tickets de support quand le tenant est suspendu
            if ($newStatus === 'suspended') {
                \App\Models\SupportTicket::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenant->id)
                    ->where('is_archived', false)
                    ->whereNotIn('status', ['closed'])
                    ->each(fn($t) => $t->archive());
            }

            $message = $newStatus === 'active'
                ? "Tenant '{$tenant->name}' activé avec succès !"
                : "Tenant '{$tenant->name}' suspendu avec succès ! (tickets de support archivés)";

            return redirect()
                ->back()
                ->with('success', $message);

        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', 'Erreur lors du changement de statut : ' . $e->getMessage());
        }
    }

    /**
     * Valide une demande de démo (tenant en attente) : active le compte
     * et envoie au prospect le lien de création de mot de passe — la
     * première fois que son espace devient réellement accessible.
     */
    public function validateDemo(Tenant $tenant)
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403, 'Accès non autorisé');
        }

        if ($tenant->status !== 'pending') {
            return redirect()->route('central.tenants.index', ['status' => 'pending'])
                ->with('error', "La commune « {$tenant->name} » n'est pas en attente de validation.");
        }

        try {
            $tenant->update([
                'status' => 'active',
                // L'essai démarre à la validation, pas à la demande
                'subscription_starts_at' => now(),
                'trial_ends_at' => now()->addDays(30),
            ]);

            $contactName = $tenant->settings['contact_name'] ?? $tenant->name;
            $token = \Illuminate\Support\Str::random(60);

            \DB::table('password_resets')->updateOrInsert(
                ['email' => $tenant->email],
                ['token' => \Illuminate\Support\Facades\Hash::make($token), 'created_at' => now()]
            );

            try {
                \Illuminate\Support\Facades\Mail::to($tenant->email)->send(
                    new \App\Mail\WelcomeProspectMail(
                        $contactName,
                        $tenant->email,
                        $token,
                        $tenant->slug
                    )
                );
            } catch (\Exception $e) {
                \Log::error("Email de bienvenue non envoyé ({$tenant->email}) : " . $e->getMessage());
            }

            return redirect()->route('central.tenants.index', ['status' => 'pending'])
                ->with('success', "Demande validée — « {$tenant->name} » est active et le prospect a reçu son lien de connexion.");
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Erreur lors de la validation : ' . $e->getMessage());
        }
    }

    /**
     * Rejette une demande de démo : le tenant reste enregistré (statut
     * rejected) mais inaccessible — revalidation possible.
     */
    public function rejectDemo(Request $request, Tenant $tenant)
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403, 'Accès non autorisé');
        }

        if ($tenant->status !== 'pending') {
            return redirect()->route('central.tenants.index', ['status' => 'pending'])
                ->with('error', "La commune « {$tenant->name} » n'est pas en attente de validation.");
        }

        $tenant->update(['status' => 'rejected']);

        return redirect()->route('central.tenants.index', ['status' => 'pending'])
            ->with('success', "Demande de « {$tenant->name} » rejetée.");
    }

    public function destroy(Tenant $tenant)
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403, 'Accès non autorisé');
        }

        try {
            $tenantName = $tenant->name;
            
            // Single-DB: supprimer les données du tenant
            $tenantId = $tenant->id;
            \App\Models\User::where('tenant_id', $tenantId)->delete();
            \App\Models\Family::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->delete();
            \App\Models\Child::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->delete();
            \App\Models\ParentModel::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->delete();
            \App\Models\SchoolClass::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->delete();
            \App\Models\Setting::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->delete();
            \App\Models\FamilyInvitation::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->delete();
            \App\Modules\Garderie\Models\GarderiePresence::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->delete();
            \App\Modules\Garderie\Models\GarderieEvent::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->delete();
            \App\Modules\Cantine\Models\CantinePresence::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->delete();
            \App\Modules\Cantine\Models\CantineEvent::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->delete();

            // Archiver les tickets de support (conservés pour historique)
            \App\Models\SupportTicket::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('is_archived', false)
                ->each(fn($t) => $t->archive());

            // Supprimer le tenant (les domaines seront supprimés en cascade)
            $tenant->delete();

            return redirect()
                ->route('central.dashboard')
                ->with('success', "Tenant '{$tenantName}' supprimé avec succès !");

        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', 'Erreur lors de la suppression : ' . $e->getMessage());
        }
    }

    // In single-DB mode, tables are created via migrations, not per-tenant

    private function createTenantAdmin(Tenant $tenant, array $data)
    {
        // Single-DB: create user with tenant_id, assign admin role within tenant context
        $admin = \App\Models\User::create([
            'name' => $data['admin_name'],
            'email' => $data['admin_email'],
            'login' => $data['admin_login'] ?? null,
            'password' => Hash::make($data['admin_password']),
            'is_active' => true,
            'tenant_id' => $tenant->id,
        ]);

        // Initialize tenancy to assign roles within tenant context
        tenancy()->initialize($tenant);
        
        // Ensure roles and permissions exist
        $this->seedRolesAndPermissions();
        
        $admin->assignRole('admin');
        
        tenancy()->end();
    }

    private function seedRolesAndPermissions(): void
    {
        $permissions = [
            'view_dashboard',
            'manage_users',
            'view_garderie', 'manage_garderie',
            'record_garderie_presence',
            'create_garderie_event',
            'view_garderie_events',
            'view_cantine', 'manage_cantine',
            'record_cantine_presence',
            'create_cantine_event',
            'view_cantine_events',
            'manage_families', 'manage_children',
            'import_families',
            'export_data',
            'manage_settings',
            'manage_notifications',
            'notify_event_parents',
            'view_own_children',
            'view_own_events',
            'manage_stock', 'view_stock', 'record_stock_movement',
        ];

        foreach ($permissions as $perm) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $adminRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);
        
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'parent', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'alsh', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'cantine', 'guard_name' => 'web']);
    }

    private function seedTenantSettings(Tenant $tenant)
    {
        tenancy()->initialize($tenant);

        $settings = [
            ['key' => 'app_name', 'value' => $tenant->name, 'type' => 'string', 'group' => 'general'],
            ['key' => 'garderie_morning_start', 'value' => '07:00', 'type' => 'string', 'group' => 'garderie'],
            ['key' => 'garderie_morning_end', 'value' => '09:00', 'type' => 'string', 'group' => 'garderie'],
            ['key' => 'garderie_evening_start', 'value' => '16:30', 'type' => 'string', 'group' => 'garderie'],
            ['key' => 'garderie_evening_end', 'value' => '19:00', 'type' => 'string', 'group' => 'garderie'],
        ];

        foreach ($settings as $setting) {
            \App\Models\Setting::create($setting);
        }

        tenancy()->end();
    }

    // updateTenantAdminLogin removed — handled inline in update() method
}
