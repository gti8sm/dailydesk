<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Family;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Cantine\Models\CantineClosure;
use App\Modules\Cantine\Models\CantinePresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CantineClosuresTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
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
            // 31 = Haute-Garonne (académie de Toulouse) → Zone C
            'postal_code' => '31000',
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

    public function test_zone_detection_from_postal_code(): void
    {
        $zones = new \App\Modules\Cantine\Services\SchoolHolidayZone();

        $this->assertSame('C', $zones->zoneForPostalCode('31000'));   // Toulouse
        $this->assertSame('A', $zones->zoneForPostalCode('33000'));   // Bordeaux
        $this->assertSame('B', $zones->zoneForPostalCode('44000'));   // Nantes
        $this->assertSame('B', $zones->zoneForPostalCode('84000'));   // Vaucluse
        $this->assertSame('A', $zones->zoneForPostalCode('24000'));   // Dordogne
        $this->assertSame('C', $zones->zoneForPostalCode('32000'));   // Gers
        $this->assertSame('C', $zones->zoneForPostalCode('30000'));   // Gard
        $this->assertSame('Corse', $zones->zoneForPostalCode('20000'));
        $this->assertNull($zones->zoneForPostalCode('97100'));         // DOM
        $this->assertNull($zones->zoneForPostalCode(null));
    }

    public function test_public_holidays_are_computed_correctly(): void
    {
        $holidays = new \App\Modules\Cantine\Services\FrenchPublicHolidays();

        // Dates fixes (2027 : toutes en semaine)
        $this->assertSame('Jour de l\'An', $holidays->labelFor(\Carbon\Carbon::parse('2027-01-01')));
        $this->assertSame('Fête du Travail', $holidays->labelFor(\Carbon\Carbon::parse('2026-05-01')));
        $this->assertSame('Fête nationale', $holidays->labelFor(\Carbon\Carbon::parse('2027-07-14')));

        // Fêtes mobiles (Pâques 2027 = 28 mars)
        $this->assertSame('Lundi de Pâques', $holidays->labelFor(\Carbon\Carbon::parse('2027-03-29')));
        $this->assertSame('Ascension', $holidays->labelFor(\Carbon\Carbon::parse('2027-05-06')));
        $this->assertSame('Lundi de Pentecôte', $holidays->labelFor(\Carbon\Carbon::parse('2027-05-17')));

        // Un jour ouvré ordinaire
        $this->assertNull($holidays->labelFor(\Carbon\Carbon::parse('2027-03-15')));

        // Un férié tombant un samedi n'est pas signalé (déjà non compté)
        $this->assertNull($holidays->labelFor(\Carbon\Carbon::parse('2027-05-08')));
    }

    public function test_no_presence_generated_on_weekend(): void
    {
        // Samedi 6 février 2027 (zone C : semaine de cours)
        $this->assertEquals(0, $this->generateFor('2027-02-06'));
    }

    public function test_no_presence_generated_on_closure_day(): void
    {
        // Mercredi 27 janvier 2027 : fermeture manuelle de la mairie
        CantineClosure::create([
            'tenant_id' => $this->tenant->id,
            'starts_on' => '2027-01-27',
            'ends_on' => '2027-01-27',
            'type' => 'custom',
            'label' => 'Cantine fermée (travaux)',
            'is_manual' => true,
        ]);

        $this->assertEquals(0, $this->generateFor('2027-01-27'));
    }

    public function test_presences_generated_on_school_day(): void
    {
        // Lundi 25 janvier 2027 : jour d'école ordinaire
        $this->assertEquals(1, $this->generateFor('2027-01-25'));
        $this->assertTrue(CantinePresence::where('child_id', $this->child->id)->where('is_present', true)->exists());
    }

    public function test_sync_command_creates_holidays_and_vacations_idempotently(): void
    {
        // Vacances d'hiver Zone C : 6 février → 22 février 2027
        Http::fake([
            'openholidaysapi.org/*' => Http::response([
                [
                    'startDate' => '2027-02-06',
                    'endDate' => '2027-02-22',
                    'name' => [['language' => 'FR', 'text' => 'Vacances d\'hiver']],
                ],
            ]),
        ]);

        $this->artisan('cantine:sync-closures', [
            'tenant' => $this->tenant->slug,
            '--year' => '2026',
        ])->assertSuccessful();

        // Fériés calculés + la période de vacances par API
        $this->assertTrue(CantineClosure::where('type', 'public_holiday')->exists());
        $vacation = CantineClosure::where('type', 'school_holiday')->first();
        $this->assertNotNull($vacation);
        $this->assertSame('2027-02-06', $vacation->starts_on->toDateString());
        $this->assertStringContainsString('zone C', $vacation->label);

        // Aucune présence pendant ces vacances
        $this->assertEquals(0, $this->generateFor('2027-02-10'));

        // Re-sync : pas de doublon (les fermetures auto sont régénérées)
        $this->artisan('cantine:sync-closures', [
            'tenant' => $this->tenant->slug,
            '--year' => '2026',
        ])->assertSuccessful();

        $this->assertSame(1, CantineClosure::where('type', 'school_holiday')->count());
        $this->assertSame(
            CantineClosure::where('type', 'public_holiday')->count(),
            CantineClosure::where('type', 'public_holiday')->get()->unique(fn($c) => $c->starts_on->toDateString())->count()
        );
    }

    private function generateFor(string $date): int
    {
        tenancy()->initialize($this->tenant);

        $created = app(\App\Modules\Cantine\Services\CantinePresenceService::class)
            ->generateForDate($date, 'lunch');

        tenancy()->end();

        return $created;
    }
}
