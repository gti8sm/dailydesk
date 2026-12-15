<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Family;
use App\Models\ParentModel;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $admin;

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

        $this->admin = User::create([
            'name' => 'Admin Mairie',
            'email' => 'admin@ville-test.fr',
            'password' => bcrypt('Password-123!'),
            'is_active' => true,
            'tenant_id' => $this->tenant->id,
        ]);
        $this->admin->assignRole('admin');

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    private function csvFile(string $content): File
    {
        return File::fake()->createWithContent('import.csv', $content);
    }

    private function familiesCsv(): string
    {
        return "Nom Famille;Email;Téléphone;Adresse;Code Postal;Ville;Prénom Parent;Nom Parent;Mobile Parent;Relation (mere/pere/tuteur)\r\n"
            . "Martin;martin@test.fr;0612345678;1 rue A;31000;Toulouse;Marie;Martin;0698765432;mere\r\n"
            . "Bernard;bernard@test.fr;0561234567;2 rue B;31000;Toulouse;;;;\r\n";
    }

    public function test_families_import_creates_families_and_first_contact(): void
    {
        $response = $this->actingAs($this->admin)
            ->post("/{$this->tenant->slug}/imports/families", [
                'file' => $this->csvFile($this->familiesCsv()),
            ]);

        $response->assertRedirect();
        $this->assertSame(2, Family::count());
        $this->assertSame(1, ParentModel::count());

        $martin = Family::where('email', 'martin@test.fr')->first();
        $this->assertSame('Martin', $martin->family_name);
        $this->assertSame('mother', $martin->parents()->first()->relationship);
        $this->assertSame('0698765432', $martin->parents()->first()->mobile);

        $bernard = Family::where('email', 'bernard@test.fr')->first();
        $this->assertSame(0, $bernard->parents()->count());
    }

    public function test_families_reimport_is_skipped_not_errored(): void
    {
        $file = ['file' => $this->csvFile($this->familiesCsv())];

        $this->actingAs($this->admin)->post("/{$this->tenant->slug}/imports/families", $file);
        $response = $this->actingAs($this->admin)->post("/{$this->tenant->slug}/imports/families", $file);

        $response->assertRedirect()
            ->assertSessionHas('success', fn ($m) => str_contains($m, '2 déjà existante(s) ignorée(s)'));

        // Toujours 2 familles, aucun doublon ni parent dupliqué
        $this->assertSame(2, Family::count());
        $this->assertSame(1, ParentModel::count());
    }

    public function test_children_import_accepts_french_date_format(): void
    {
        $this->actingAs($this->admin)
            ->post("/{$this->tenant->slug}/imports/families", ['file' => $this->csvFile($this->familiesCsv())]);

        $csv = "Prénom;Nom;Date Naissance (YYYY-MM-DD);Genre (M/F);Email Famille;École;Classe;Cantine (oui/non);Garderie (oui/non);Allergies\r\n"
            . "Léo;Martin;15/05/2018;M;martin@test.fr;;;oui;non;arachides\r\n";

        $response = $this->actingAs($this->admin)
            ->post("/{$this->tenant->slug}/imports/children", ['file' => $this->csvFile($csv)]);

        $response->assertRedirect();

        $child = Child::first();
        $this->assertNotNull($child, "L'enfant doit être créé avec une date JJ/MM/AAAA");
        $this->assertSame('2018-05-15', $child->birth_date->format('Y-m-d'));
        $this->assertTrue((bool) $child->cantine_subscribed);
        $this->assertFalse((bool) $child->garderie_subscribed);
        $this->assertSame('arachides', $child->allergies);
    }

    public function test_children_import_rejects_invalid_date_with_clear_message(): void
    {
        $this->actingAs($this->admin)
            ->post("/{$this->tenant->slug}/imports/families", ['file' => $this->csvFile($this->familiesCsv())]);

        $csv = "Prénom;Nom;Date;Genre;Email;École;Classe;Cantine;Garderie;Allergies\r\n"
            . "Léo;Martin;mai 2018;M;martin@test.fr;;;;;\r\n";

        $response = $this->actingAs($this->admin)
            ->post("/{$this->tenant->slug}/imports/children", ['file' => $this->csvFile($csv)]);

        $response->assertRedirect()
            ->assertSessionHas('import_errors', fn ($errors) => collect($errors)->contains(fn ($e) => str_contains($e, 'date de naissance')));

        $this->assertSame(0, Child::count());
    }

    public function test_children_import_flags_ambiguous_class_without_school(): void
    {
        $school1 = School::create(['name' => 'École du Nord', 'is_active' => true, 'owner_tenant_id' => $this->tenant->id]);
        $school2 = School::create(['name' => 'École du Sud', 'is_active' => true, 'owner_tenant_id' => $this->tenant->id]);
        SchoolClass::create(['name' => 'CP', 'school_id' => $school1->id, 'school_year' => '2026-2027', 'is_active' => true, 'tenant_id' => $this->tenant->id]);
        SchoolClass::create(['name' => 'CP', 'school_id' => $school2->id, 'school_year' => '2026-2027', 'is_active' => true, 'tenant_id' => $this->tenant->id]);

        $this->actingAs($this->admin)
            ->post("/{$this->tenant->slug}/imports/families", ['file' => $this->csvFile($this->familiesCsv())]);

        $csv = "Prénom;Nom;Date;Genre;Email;École;Classe;Cantine;Garderie;Allergies\r\n"
            . "Léo;Martin;2018-05-15;M;martin@test.fr;;CP;;;;\r\n";;

        $response = $this->actingAs($this->admin)
            ->post("/{$this->tenant->slug}/imports/children", ['file' => $this->csvFile($csv)]);

        $response->assertRedirect()
            ->assertSessionHas('import_errors', fn ($errors) => collect($errors)->contains(fn ($e) => str_contains($e, 'ambiguë')));

        // Aucun rattachement silencieux à la première école venue
        $this->assertSame(0, Child::count());
    }

    public function test_admin_mairie_role_can_access_imports(): void
    {
        $adminMairie = User::create([
            'name' => 'Admin Mairie',
            'email' => 'adminmairie@ville-test.fr',
            'password' => bcrypt('Password-123!'),
            'is_active' => true,
            'tenant_id' => $this->tenant->id,
        ]);
        $adminMairie->assignRole('admin_mairie');
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->actingAs($adminMairie)
            ->get("/{$this->tenant->slug}/imports")
            ->assertOk();

        $parent = User::create([
            'name' => 'Parent',
            'email' => 'parent@ville-test.fr',
            'password' => bcrypt('Password-123!'),
            'is_active' => true,
            'tenant_id' => $this->tenant->id,
        ]);
        $parent->assignRole('parent');
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->actingAs($parent)
            ->get("/{$this->tenant->slug}/imports")
            ->assertForbidden();
    }
}
