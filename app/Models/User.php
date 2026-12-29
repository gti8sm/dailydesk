<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles, SoftDeletes, BelongsToTenant, LogsActivity;

    protected $fillable = [
        'name',
        'email',
        'login',
        'password',
        'confidential_code',
        'ip_whitelist_enabled',
        'two_factor_enabled',
        'whitelisted_ips',
        'known_devices',
        'last_login_device',
        'is_active',
        'last_login_at',
        'notification_preferences',
        'tenant_id',
        'school_id',
        'additional_school_ids',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'confidential_code',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'password' => 'hashed',
        'whitelisted_ips' => 'array',
        'known_devices' => 'array',
        'ip_whitelist_enabled' => 'boolean',
        'two_factor_enabled' => 'boolean',
        'is_active' => 'boolean',
        'notification_preferences' => 'array',
        'additional_school_ids' => 'array',
    ];

    public function parent()
    {
        return $this->hasOne(ParentModel::class);
    }

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    /**
     * Renvoie l'école filtrante pour l'utilisateur connecté.
     * - null = toutes les écoles (admin global)
     * - id = limité à cette école
     */
    public static function getCurrentSchoolId(): ?int
    {
        $user = auth()->user();
        if (!$user) {
            return null;
        }
        // Priorité au school_id de l'utilisateur (limitation permanente)
        if ($user->school_id) {
            return $user->school_id;
        }
        // Sinon, session (sélecteur d'école pour les admins)
        return session('selected_school_id');
    }

    /**
     * Renvoie la liste des écoles accessibles par l'utilisateur connecté.
     * - admin global (school_id null) : toutes les écoles du tenant + interco
     * - agent limité : son école + ses écoles supplémentaires (remplacements)
     */
    public static function getAccessibleSchools()
    {
        $user = auth()->user();
        if (!$user) {
            return collect();
        }

        if (!$user->school_id) {
            // Le scope global de School inclut déjà owner + interco
            return \App\Models\School::active()->orderBy('name')->get();
        }

        $ids = array_filter(array_merge(
            [$user->school_id],
            $user->additional_school_ids ?? []
        ));

        // Sans le scope tenant pour pouvoir accéder aux écoles d'autres tenants (interco)
        return \App\Models\School::active()
            ->withoutGlobalScope('tenant_or_interco')
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get();
    }

    /**
     * Vérifie si l'utilisateur a accès à une école donnée.
     */
    public function canAccessSchool(int $schoolId): bool
    {
        if (!$this->school_id) {
            // Admin global : vérifie via le scope School (owner + interco)
            return \App\Models\School::withoutGlobalScope('tenant_or_interco')
                ->where('id', $schoolId)
                ->where(function ($q) {
                    $tenant = \App\Models\Tenant::find($this->tenant_id);
                    if ($tenant) {
                        $intercoIds = $tenant->getIntercommunalityIds();
                        $q->where('owner_tenant_id', $this->tenant_id);
                        if (!empty($intercoIds)) {
                            $q->orWhereIn('intercommunality_id', $intercoIds);
                        }
                    }
                })
                ->exists();
        }

        if ($this->school_id === $schoolId) {
            return true;
        }

        return in_array($schoolId, $this->additional_school_ids ?? []);
    }

    public function isIpAllowed(string $ip): bool
    {
        if (!$this->ip_whitelist_enabled) {
            return true;
        }

        if (empty($this->whitelisted_ips)) {
            return false;
        }

        return in_array($ip, $this->whitelisted_ips);
    }

    public function verifyConfidentialCode(string $code): bool
    {
        return $this->confidential_code === $code;
    }
}
