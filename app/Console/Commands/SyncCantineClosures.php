<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Modules\Cantine\Models\CantineClosure;
use App\Modules\Cantine\Services\FrenchPublicHolidays;
use App\Modules\Cantine\Services\SchoolHolidayZone;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SyncCantineClosures extends Command
{
    protected $signature = 'cantine:sync-closures {tenant? : Slug ou ID d\'une seule commune} {--year= : Année de début de l\'année scolaire (défaut : en cours)}';

    protected $description = 'Alimente les jours de fermeture de la cantine : jours fériés (calculés) et vacances scolaires (zone détectée par le code postal de la commune)';

    private const API_URL = 'https://openholidaysapi.org/SchoolHolidays';

    public function handle(FrenchPublicHolidays $holidays, SchoolHolidayZone $zones): int
    {
        $year = (int) ($this->option('year') ?? now()->month >= 8 ? now()->year : now()->year - 1);
        if ((int) $this->option('year') > 0) {
            $year = (int) $this->option('year');
        }

        $from = Carbon::create($year, 8, 1)->startOfDay();
        $to = Carbon::create($year + 1, 7, 31)->endOfDay();

        $query = Tenant::query();

        if ($this->argument('tenant')) {
            $query->where(fn($q) => $q->where('slug', $this->argument('tenant'))->orWhere('id', $this->argument('tenant')));
        }

        $tenants = $query->get();

        if ($tenants->isEmpty()) {
            $this->warn('Aucune commune trouvée.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            $this->info("— {$tenant->name} :");

            // 1. Les fermetures automatiques chevauchant l'année scolaire
            //    sont régénérées (chevauchement : les grandes vacances
            //    commencent avant le 1er août) ; les saisies manuelles
            //    de la mairie sont conservées
            CantineClosure::where('tenant_id', $tenant->id)
                ->where('is_manual', false)
                ->where('starts_on', '<=', $to->toDateString())
                ->where('ends_on', '>=', $from->toDateString())
                ->delete();

            // 2. Jours fériés (calculés, aucune dépendance externe)
            $created = 0;
            for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                if ($label = $holidays->labelFor($day)) {
                    CantineClosure::create([
                        'tenant_id' => $tenant->id,
                        'starts_on' => $day->toDateString(),
                        'ends_on' => $day->toDateString(),
                        'type' => 'public_holiday',
                        'label' => $label,
                        'is_manual' => false,
                    ]);
                    $created++;
                }
            }
            $this->line("   {$created} jour(s) férié(s) synchronisé(s).");

            // 3. Vacances scolaires : zone par code postal, dates officielles
            $subdivision = $zones->apiSubdivision($tenant->postal_code);

            if (!$subdivision) {
                $this->warn("   Code postal « {$tenant->postal_code} » : zone de vacances indéterminable (DOM ?) — vacances non synchronisées.");

                continue;
            }

            try {
                $response = Http::timeout(20)->retry(2, 500)->get(self::API_URL, [
                    'countryIsoCode' => 'FR',
                    'subdivisionCode' => $subdivision,
                    'validFrom' => $from->toDateString(),
                    'validTo' => $to->toDateString(),
                ]);

                $vacations = $response->json() ?? [];

                foreach ($vacations as $vacation) {
                    $label = collect($vacation['name'] ?? [])->firstWhere('language', 'FR')['text'] ?? 'Vacances scolaires';

                    CantineClosure::create([
                        'tenant_id' => $tenant->id,
                        'starts_on' => $vacation['startDate'],
                        'ends_on' => $vacation['endDate'],
                        'type' => 'school_holiday',
                        'label' => $label . ' (zone ' . $zones->zoneForPostalCode($tenant->postal_code) . ')',
                        'is_manual' => false,
                    ]);
                }

                $this->line('   ' . count($vacations) . ' période(s) de vacances synchronisée(s) — zone ' . $zones->zoneForPostalCode($tenant->postal_code) . ' (' . $subdivision . ').');
            } catch (\Throwable $e) {
                $this->warn('   API vacances scolaires injoignable (' . $e->getMessage() . ') — relancez plus tard, les jours fériés sont déjà synchronisés.');
            }
        }

        $this->info('Synchronisation des fermetures terminée.');

        return self::SUCCESS;
    }
}
