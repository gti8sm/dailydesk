<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Empreintes des appareils connus (notification « nouvel
            // appareil » uniquement à la première connexion depuis chacun)
            $table->json('known_devices')->nullable()->after('whitelisted_ips');
            // Dernière connexion : appareil affiché à la connexion suivante
            $table->string('last_login_device')->nullable()->after('known_devices');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['known_devices', 'last_login_device']);
        });
    }
};
