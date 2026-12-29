<?php

namespace Tests\Feature;

use App\Mail\NewDeviceLoginMail;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LoginDeviceTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const UA_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
    private const UA_FIREFOX = 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0';

    private Tenant $tenant;
    private User $user;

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

        $this->user = User::create([
            'name' => 'Admin Test',
            'email' => 'admin@ville-test.fr',
            'password' => bcrypt('Password-123!'),
            'is_active' => true,
            'tenant_id' => $this->tenant->id,
        ]);
        $this->user->assignRole('admin');

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        Mail::fake();
    }

    private function login(array $headers = []): \Illuminate\Testing\TestResponse
    {
        return $this->post('/login', [
            'email' => 'admin@ville-test.fr',
            'credential' => 'Password-123!',
        ], $headers);
    }

    public function test_first_login_from_a_device_sends_notification_email(): void
    {
        $this->login(['User-Agent' => self::UA_CHROME]);

        Mail::assertSent(NewDeviceLoginMail::class, 1);

        $this->user->refresh();
        $this->assertSame('Chrome sur Windows', $this->user->last_login_device);
        $this->assertCount(1, $this->user->known_devices);
    }

    public function test_same_device_next_login_is_silent(): void
    {
        $this->login(['User-Agent' => self::UA_CHROME]);
        $this->login(['User-Agent' => self::UA_CHROME]);

        // Un seul email : le premier enchaînement depuis cet appareil
        Mail::assertSent(NewDeviceLoginMail::class, 1);
        $this->assertCount(1, $this->user->fresh()->known_devices);
    }

    public function test_new_device_triggers_new_notification(): void
    {
        $this->login(['User-Agent' => self::UA_CHROME]);
        $this->login(['User-Agent' => self::UA_FIREFOX]);

        Mail::assertSent(NewDeviceLoginMail::class, 2);

        $this->user->refresh();
        $this->assertCount(2, $this->user->known_devices);
        $this->assertSame('Firefox sur Linux', $this->user->last_login_device);
    }

    public function test_previous_login_is_flashed_for_display(): void
    {
        // Première connexion : pas d'info de dernière connexion
        $this->login(['User-Agent' => self::UA_CHROME]);
        $this->assertFalse(session()->has('last_login_info'));

        // Deuxième connexion : la première apparaît comme « dernière »
        $response = $this->login(['User-Agent' => self::UA_CHROME]);
        $response->assertSessionHas('last_login_info');

        $info = session('last_login_info');
        $this->assertArrayHasKey('date', $info);
        $this->assertSame('Chrome sur Windows', $info['device']);
    }

    public function test_remember_me_checkbox_is_prechecked(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('value="1" checked', false);
    }
}
