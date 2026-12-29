<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Sauvegarde complète automatique nocturne (base, uploads, code)
// Nécessite le cron serveur : * * * * * php artisan schedule:run
Schedule::command('backup:nightly')->daily()->at('02:30');

// Comptage automatique des repas de cantine (tous les matins à 6h15,
// week-ends et jours de fermeture exclus)
Schedule::command('cantine:generate-day')->daily()->at('06:15');

// Fermetures de cantine : jours fériés calculés + vacances scolaires
// par zone académique (redite en novembre pour récupérer le calendrier
// officiel publié en octobre)
Schedule::command('cantine:sync-closures')->yearlyOn(8, 15)->at('03:00');
Schedule::command('cantine:sync-closures')->yearlyOn(11, 1)->at('03:00');
