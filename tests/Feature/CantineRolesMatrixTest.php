<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Family;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Cantine\Models\CantinePresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vérifie que chaque rôle ayant accès à la cantine peut bien y
 * pointer des présences (boutons visibles + PATCH autorisé),
 * et que les autres sont refusés proprement.
 */
class CantineRolesMatrixTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private CantinePresence $presence;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->tenant = Tenant::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Ville Test',
            'slug' => 'ville-test',
            'status' => 'active',
        ]);

        $family = Family::create([
            'family_name' => 'Famille Test',
            'address' => '1 rue A',
            'postal_code' => '31000',
            'city' => 'Toulouse',
            'phone' => '0561234567',
            'is_active' => true,
            'tenant_id' => $this->tenant->id,
        ]);
        $child = Child::create([
            'family_id' => $family->id,
            'tenant_id' => $this->tenant->id,
            'first_name' => 'Léo',
            'last_name' => 'Test',
            'birth_date' => '2018-05-15',
            'gender' => 'M',
            'cantine_subscribed' => true,
            'is_active' => true,
        ]);

        $this->presence = CantinePresence::create([
            'child_id' => $child->id,
            'tenant_id' => $this->tenant->id,
            'date' => today()->toDateString(),
            'meal_type' => 'lunch',
            'is_present' => true,
            'recorded_by' => 1,
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::create([
            'name' => "User {$role}",
            'email' => "{$role}@ville-test.fr",
            'password' => bcrypt('Password-123!'),
            'is_active' => true,
            'tenant_id' => $this->tenant->id,
        ]);
        $user->assignRole($role);

        return $user;
    }

    /**
     * @dataProvider cantineRolesProvider
     */
    public function test_role_can_or_cannot_record_cantine_presence(
        string $role,
        bool $shouldSeePage,
        bool $shouldSeeButtons,
        bool $shouldPatchSucceed,
    ): void {
        $user = $this->userWithRole($role);

        $page = $this->actingAs($user)->get("/{$this->tenant->slug}/cantine");

        if (!$shouldSeePage) {
            $page->assertForbidden();

            return;
        }

        $page->assertOk();

        if ($shouldSeeButtons) {
            $page->assertSee('toggleCantinePresence(' . $this->presence->id . ', false)');
        } else {
            // Le nom de la fonction figure toujours dans le script :
            // on vérifie l'absence des boutons (attribut onclick)
            $page->assertDontSee('onclick="toggleCantinePresence(');
            $page->assertDontSee('onclick="createCantinePresence(');
        }

        $patch = $this->actingAs($user)
            ->patchJson("/{$this->tenant->slug}/cantine/presences/{$this->presence->id}", ['is_present' => false]);

        if ($shouldPatchSucceed) {
            $patch->assertOk();
            $this->assertFalse((bool) $this->presence->fresh()->is_present);
            // remise en état pour le data provider suivant
            $this->presence->fresh()->update(['is_present' => true]);
        } else {
            $patch->assertForbidden();
        }
    }

    public static function cantineRolesProvider(): array
    {
        return [
            // rôle, page visible, boutons visibles, PATCH autorisé
            'admin' => ['admin', true, true, true],
            'admin_mairie' => ['admin_mairie', true, true, true],
            'personnel_mairie' => ['personnel_mairie', true, true, true],
            'cantine (cuisinier)' => ['cantine', true, true, true],
            'alsh' => ['alsh', true, true, true],
            'enseignant' => ['enseignant', true, false, false],
            'parent' => ['parent', false, false, false],
        ];
    }
}
