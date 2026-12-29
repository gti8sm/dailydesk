<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cantine_closures', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->date('starts_on');
            $table->date('ends_on');
            // public_holiday (jour férié), school_holiday (vacances
            // scolaires), custom (fermeture ponctuelle décidée par la mairie)
            $table->string('type', 30);
            $table->string('label');
            // Les fermetures automatiques sont régénérées à chaque sync :
            // les saisies manuelles de la mairie sont toujours conservées
            $table->boolean('is_manual')->default(false);
            $table->timestamps();

            $table->index(['tenant_id', 'starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cantine_closures');
    }
};
