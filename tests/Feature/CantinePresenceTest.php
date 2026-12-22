<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Family;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Cantine\Models\CantinePresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CantinePresenceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $cook;
    private Child $child;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $this->tenant = Tenant::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Ville Test',
            'slug' => 'ville-test',
            'status' => 'active',
        ]);

        $this->cook = User::create([
            'name' => 'Cuisinier Test',
            'email' => 'cook@ville-test.fr',
            'password' => bcrypt('Password-123!'),
            'is_active' => true,
            'tenant_id' => $this->tenant->id,
        ]);
        $this->cook->assignRole('cantine');

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $family = Family::create([
            'family_name' => 'Famille Test',
            'address' => '1 rue A',
            'postal_code' => '31000',
            'city' => 'Toulouse',
            'phone' => '0561234567',
            'is_active' => true,
            'tenant_id' => $this->tenant->id,
        ]);
        $this->child = Child::create([
            'family_id' => $family->id,
            'tenant_id' => $this->tenant->id,
            'first_name' => 'Léo',
            'last_name' => 'Test',
            'birth_date' => '2018-05-15',
            'gender' => 'M',
            'cantine_subscribed' => true,
            'is_active' => true,
        ]);
    }

    /**
     * Régression : le rôle cantine (cuisinier) doit pouvoir marquer
     * un enfant absent — la permission record_cantine_presence lui
     * manquait (boutons absents + PATCH en 403).
     */
    public function test_cook_can_toggle_presence_to_absent(): void
    {
        $presence = CantinePresence::create([
            'child_id' => $this->child->id,
            'tenant_id' => $this->tenant->id,
            'date' => today()->toDateString(),
            'meal_type' => 'lunch',
            'is_present' => true,
            'recorded_by' => $this->cook->id,
        ]);

        // Les boutons d'action sont visibles pour le cuisinier
        $this->actingAs($this->cook)
            ->get("/{$this->tenant->slug}/cantine")
            ->assertOk()
            ->assertSee('toggleCantinePresence(' . $presence->id . ', false)');

        // Le basculement vers absent fonctionne
        $this->actingAs($this->cook)
            ->patchJson("/{$this->tenant->slug}/cantine/presences/{$presence->id}", ['is_present' => false])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertFalse((bool) $presence->fresh()->is_present);
    }

    public function test_cook_can_create_presence_for_non_enrolled_child(): void
    {
        $this->child->update(['cantine_subscribed' => false]);

        $this->actingAs($this->cook)
            ->postJson("/{$this->tenant->slug}/cantine/children/{$this->child->id}/record", [
                'date' => today()->toDateString(),
                'meal_type' => 'lunch',
                'is_present' => true,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertTrue(CantinePresence::where('child_id', $this->child->id)->where('is_present', true)->exists());
    }
}
