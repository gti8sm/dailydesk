<?php

namespace Tests\Feature;

use App\Mail\WelcomeProspectMail;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class DemoRequestValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@dailydesk.fr',
            'password' => bcrypt('Password-123!'),
            'is_active' => true,
            'tenant_id' => null,
        ]);
        $this->superAdmin->assignRole('super_admin');

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        Mail::fake();
    }

    /**
     * Régression : une demande de démo depuis le landing ne doit PLUS
     * créer un tenant actif — elle passe en statut « pending », sans
     * envoyer de lien de connexion au prospect.
     */
    public function test_landing_demo_request_creates_pending_tenant_without_access(): void
    {
        $response = $this->post('/accueil/register', [
            'name' => 'Marie Durand',
            'email' => 'marie.durand@commune-demo.fr',
            'phone' => '0561234567',
            'address' => '1 rue de la Mairie',
            'city' => 'Toulouse',
            'postal_code' => '31000',
            'organization_name' => 'Commune Démo',
            'population' => 1200,
        ]);

        $response->assertRedirect(route('landing.thank-you'));

        $tenant = Tenant::where('email', 'marie.durand@commune-demo.fr')->first();
        $this->assertNotNull($tenant, 'Le tenant doit être créé');
        $this->assertSame('pending', $tenant->status, 'Le tenant doit être en attente de validation');

        // Aucun lien de connexion envoyé au prospect
        Mail::assertNotSent(WelcomeProspectMail::class);

        // L'espace est inaccessible tant que la demande n'est pas validée
        $this->get('/' . $tenant->slug)->assertForbidden();
    }

    public function test_super_admin_can_validate_pending_demo(): void
    {
        $tenant = $this->createPendingTenant();

        $response = $this->actingAs($this->superAdmin)
            ->post(route('central.tenants.validate-demo', $tenant));

        $response->assertRedirect(route('central.tenants.index', ['status' => 'pending']));

        $tenant->refresh();
        $this->assertSame('active', $tenant->status);
        $this->assertTrue($tenant->trial_ends_at->isFuture(), "L'essai de 30 jours démarre à la validation");

        // Le prospect reçoit enfin son lien de connexion
        Mail::assertSent(WelcomeProspectMail::class, 1);

        // Un token de réinitialisation existe pour l'admin du tenant
        $this->assertSame(
            1,
            DB::table('password_resets')->where('email', $tenant->email)->count()
        );

        // L'espace est désormais accessible
        $this->get('/commune-demo')->assertOk();
    }

    public function test_super_admin_can_reject_pending_demo(): void
    {
        $tenant = $this->createPendingTenant();

        $this->actingAs($this->superAdmin)
            ->post(route('central.tenants.reject-demo', $tenant))
            ->assertRedirect(route('central.tenants.index', ['status' => 'pending']));

        $tenant->refresh();
        $this->assertSame('rejected', $tenant->status);
        Mail::assertNotSent(WelcomeProspectMail::class);

        $this->get('/commune-demo')->assertForbidden();
    }

    public function test_only_pending_tenants_can_be_validated(): void
    {
        $tenant = $this->createPendingTenant();
        $tenant->update(['status' => 'active']);

        $this->actingAs($this->superAdmin)
            ->post(route('central.tenants.validate-demo', $tenant))
            ->assertRedirect(route('central.tenants.index', ['status' => 'pending']))
            ->assertSessionHas('error');

        Mail::assertNotSent(WelcomeProspectMail::class);
    }

    private function createPendingTenant(): Tenant
    {
        $tenant = Tenant::create([
            'id' => (string) Str::uuid(),
            'name' => 'Commune Démo',
            'slug' => 'commune-demo',
            'email' => 'contact@commune-demo.fr',
            'phone' => '0561234567',
            'address' => '1 rue de la Mairie',
            'status' => 'pending',
            'subscription_plan' => 'village',
            'trial_ends_at' => now()->addDays(30),
            // Module site public : permet de vérifier l'accessibilité HTTP
            // après validation (pages provisionnées à la création)
            'modules_enabled' => ['public_site'],
            'settings' => ['contact_name' => 'Marie Durand'],
        ]);
        $tenant->domains()->create(['domain' => 'commune-demo.dailydesk.fr']);

        return $tenant;
    }
}
