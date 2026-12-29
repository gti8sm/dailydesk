<?php

namespace App\Modules\Cantine\Services;

/**
 * Zone de vacances scolaires (A/B/C) d'une commune française,
 * déterminée par son code postal : les deux premiers chiffres
 * désignent le département, lui-même rattaché à une académie.
 *
 * Répartition officielle (arrêté, JO) :
 * Zone A : Besançon, Bordeaux, Clermont-Ferrand, Dijon, Grenoble,
 *          Limoges, Lyon, Poitiers
 * Zone B : Aix-Marseille, Amiens, Lille, Nancy-Metz, Nantes, Nice,
 *          Normandie, Orléans-Tours, Reims, Rennes, Strasbourg
 * Zone C : Créteil, Montpellier, Paris, Toulouse, Versailles
 * La Corse suit un calendrier propre.
 */
class SchoolHolidayZone
{
    private const DEPARTMENT_ZONES = [
        // Zone A — Besançon, Bordeaux, Clermont-Ferrand, Dijon, Grenoble,
        // Limoges, Lyon, Poitiers (33 départements)
        'A' => [
            '01', '03', '05', '07', '15', '16', '17', '19', '21', '23', '24',
            '25', '26', '33', '38', '39', '40', '42', '43', '47', '58', '63',
            '64', '69', '70', '71', '73', '74', '79', '86', '87', '89', '90',
        ],
        // Zone B — Aix-Marseille, Amiens, Lille, Nancy-Metz, Nantes, Nice,
        // Normandie, Orléans-Tours, Reims, Rennes, Strasbourg (40 départements)
        'B' => [
            '02', '04', '06', '08', '10', '13', '14', '18', '22', '27', '28',
            '29', '35', '36', '37', '41', '44', '45', '49', '50', '51', '52',
            '53', '54', '55', '56', '57', '59', '60', '61', '62', '67', '68',
            '72', '76', '80', '83', '84', '85', '88',
        ],
        // Zone C — Créteil, Montpellier, Paris, Toulouse, Versailles
        // (21 départements)
        'C' => [
            '09', '11', '12', '30', '31', '32', '34', '46', '48', '65', '66',
            '75', '77', '78', '81', '82', '91', '92', '93', '94', '95',
        ],
    ];

    /**
     * Code de zone ('A', 'B', 'C', 'Corse') pour un code postal,
     * ou null si indéterminable.
     */
    public function zoneForPostalCode(?string $postalCode): ?string
    {
        $postalCode = trim((string) $postalCode);

        if (!preg_match('/^(\d{2})\d{3}$/', $postalCode, $m)) {
            return null;
        }

        $department = $m[1];

        if ($department === '20') {
            return 'Corse'; // 2A/2B (Corse-du-Sud / Haute-Corse)
        }

        foreach (self::DEPARTMENT_ZONES as $zone => $departments) {
            if (in_array($department, $departments, true)) {
                return $zone;
            }
        }

        return null; // DOM (97x) ou code inconnu : calendrier spécifique
    }

    /**
     * Code de subdivision pour l'API OpenHoliday :
     * FR-ZA / FR-ZB / FR-ZC / FR-CO (Corse).
     */
    public function apiSubdivision(?string $postalCode): ?string
    {
        $zone = $this->zoneForPostalCode($postalCode);

        return match ($zone) {
            'A' => 'FR-ZA',
            'B' => 'FR-ZB',
            'C' => 'FR-ZC',
            'Corse' => 'FR-CO',
            default => null,
        };
    }
}
