<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Modules\Cantine\Services\CantinePresenceService;
use Illuminate\Console\Command;

/**
 * Génère chaque matin les présences de cantine du jour pour toutes les
 * communes actives : le comptage des repas ne dépend plus de l'ouverture
 * de la page par le cuisinier. Les week-ends et jours de fermeture
 * (fériés, vacances scolaires, décisions de la mairie) sont exclus.
 */
class GenerateCantineDay extends Command
{
    protected $signature = 'cantine:generate-day {--date= : Date au format AAAA-MM-JJ (défaut : aujourd\'hui)}';

    protected $description = 'Génère les présences de cantine du jour (toutes communes actives, fermetures respectées)';

    public function handle(CantinePresenceService $service): int
    {
        $date = $this->option('date') ?? today()->toDateString();

        foreach (Tenant::where('status', 'active')->get() as $tenant) {
            tenancy()->initialize($tenant);

            $created = $service->generateForDate($date, 'lunch');

            // Goûter si l'option est activée pour cette commune
            if (\App\Models\Setting::get('cantine_enable_snack', false)) {
                $created += $service->generateForDate($date, 'snack');
            }

            tenancy()->end();

            if ($created > 0) {
                $this->info("{$tenant->name} : {$created} présence(s) générée(s) pour le {$date}.");
            }
        }

        return self::SUCCESS;
    }
}
