<?php

namespace App\Modules\Cantine\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class CantineClosure extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'starts_on',
        'ends_on',
        'type',
        'label',
        'is_manual',
    ];

    protected $casts = [
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'is_manual' => 'boolean',
    ];

    /**
     * Jour fermé (férié, vacances scolaires ou fermeture mairie).
     */
    public function scopeForDate($query, $date)
    {
        $date = $date instanceof \Carbon\CarbonInterface ? $date->toDateString() : (string) $date;

        return $query->where('starts_on', '<=', $date)->where('ends_on', '>=', $date);
    }
}
