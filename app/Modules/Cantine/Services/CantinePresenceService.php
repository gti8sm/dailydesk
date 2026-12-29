<?php

namespace App\Modules\Cantine\Services;

use App\Models\Child;
use App\Modules\Cantine\Models\CantineClosure;
use App\Modules\Cantine\Models\CantinePresence;
use Carbon\Carbon;

/**
 * Génération des présences de cantine pour une date, partagée entre
 * la page (à l'ouverture) et la génération quotidienne automatique.
 * Aucune présence n'est créée les week-ends ni les jours de fermeture
 * (fériés, vacances scolaires, fermetures décidées par la mairie).
 */
class CantinePresenceService
{
    /**
     * Crée les présences du jour pour les enfants inscrits (présents
     * par défaut). Retourne le nombre de présences créées.
     */
    public function generateForDate(string $date, string $mealType = 'lunch', ?int $schoolId = null): int
    {
        $day = Carbon::parse($date);

        // Pas de service de cantine le week-end
        if ($day->isWeekend()) {
            return 0;
        }

        // Jour férié, vacances scolaires ou fermeture décidée par la mairie
        if (CantineClosure::forDate($day)->exists()) {
            return 0;
        }

        $query = CantinePresence::forDate($day->toDateString())->where('meal_type', $mealType);

        if ($schoolId) {
            // École intercommunale : des enfants d'autres communes peuvent y être scolarisés
            $query->withoutGlobalScope('tenant')
                ->whereHas('child', fn($q) => $q->where('school_id', $schoolId));
        }

        $existingChildIds = $query->pluck('child_id')->toArray();

        $childrenQuery = Child::active()
            ->where('cantine_subscribed', true)
            ->whereNotIn('id', $existingChildIds);

        if ($schoolId) {
            $childrenQuery->withoutGlobalScope('tenant')->where('school_id', $schoolId);
        }

        $created = 0;

        foreach ($childrenQuery->get() as $child) {
            CantinePresence::create([
                'child_id' => $child->id,
                'date' => $day->toDateString(),
                'meal_type' => $mealType,
                'is_present' => true,
                'recorded_by' => auth()->id(),
                'notes' => null,
            ]);
            $created++;
        }

        return $created;
    }
}
