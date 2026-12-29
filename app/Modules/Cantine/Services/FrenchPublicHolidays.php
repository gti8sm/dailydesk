<?php

namespace App\Modules\Cantine\Services;

use Carbon\CarbonInterface;

/**
 * Jours fériés français (métropole) — calculés algorithmiquement,
 * sans dépendance externe : dates fixes + fêtes mobiles basées sur
 * Pâques (algorithme grégorien anonyme).
 */
class FrenchPublicHolidays
{
    /**
     * Retourne le libellé du jour férié, ou null si la date est ouvrée.
     * Les fériés tombant un samedi ou dimanche ne sont pas signalés
     * (le week-end est déjà exclu du service de cantine).
     */
    public function labelFor(CarbonInterface $date): ?string
    {
        $key = $date->format('d/m');

        // NB : clés au format d/m (jour/mois)
        $fixed = [
            '01/01' => 'Jour de l\'An',       // 1er janvier
            '01/05' => 'Fête du Travail',     // 1er mai
            '08/05' => 'Victoire 1945',       // 8 mai
            '14/07' => 'Fête nationale',      // 14 juillet
            '15/08' => 'Assomption',          // 15 août
            '01/11' => 'Toussaint',           // 1er novembre
            '11/11' => 'Armistice 1918',      // 11 novembre
            '25/12' => 'Jour de Noël',        // 25 décembre
        ];

        if (isset($fixed[$key])) {
            // Un férié de week-end ne change rien : déjà non compté
            return $date->isWeekend() ? null : $fixed[$key];
        }

        $easter = $this->easter($date->year);

        $movable = [
            [$easter->copy()->addDay(), 'Lundi de Pâques'],            // Pâques est un dimanche
            [$easter->copy()->addDays(39), 'Ascension'],
            [$easter->copy()->addDays(50), 'Lundi de Pentecôte'],
        ];

        foreach ($movable as [$day, $label]) {
            if ($day->isSameDay($date) && !$date->isWeekend()) {
                return $label;
            }
        }

        return null;
    }

    public function isHoliday(CarbonInterface $date): bool
    {
        return $this->labelFor($date) !== null;
    }

    /**
     * Date de Pâques (algorithme grégorien dit « anonyme »).
     */
    private function easter(int $year): \Carbon\Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return \Carbon\Carbon::create($year, $month, $day);
    }
}
