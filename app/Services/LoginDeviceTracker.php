<?php

namespace App\Services;

use App\Mail\NewDeviceLoginMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Suit les appareils de connexion des utilisateurs : à la première
 * connexion depuis un appareil/navigateur inconnu, un email de
 * sécurité est envoyé (« si ce n'était pas vous »). Les connexions
 * suivantes depuis un appareil connu sont silencieuses.
 */
class LoginDeviceTracker
{
    private const MAX_DEVICES = 20;

    /**
     * Enregistre la connexion et notifie si l'appareil est nouveau.
     * Retourne les infos de connexion précédente (affichage « dernière
     * connexion »), ou null si première connexion.
     */
    public function track(User $user, Request $request): ?array
    {
        $previousLogin = $user->last_login_at ? [
            'date' => $user->last_login_at->copy(),
            'device' => $user->last_login_device,
        ] : null;

        $fingerprint = hash('sha256', (string) $request->userAgent());
        $label = $this->deviceLabel((string) $request->userAgent());
        $ip = $request->ip();

        $devices = $user->known_devices ?? [];
        $existingIndex = null;

        foreach ($devices as $index => $device) {
            if (($device['fingerprint'] ?? null) === $fingerprint) {
                $existingIndex = $index;
                break;
            }
        }

        if ($existingIndex === null) {
            $devices[] = [
                'fingerprint' => $fingerprint,
                'label' => $label,
                'ip' => $ip,
                'first_seen' => now()->toIso8601String(),
                'last_seen' => now()->toIso8601String(),
            ];

            $this->notifyNewDevice($user, $label, $ip);
        } else {
            $devices[$existingIndex]['last_seen'] = now()->toIso8601String();
            $devices[$existingIndex]['ip'] = $ip;
            $devices[$existingIndex]['label'] = $label;
        }

        // Conserve les N appareils les plus récemment utilisés
        usort($devices, fn($a, $b) => strcmp($b['last_seen'] ?? '', $a['last_seen'] ?? ''));
        $devices = array_slice($devices, 0, self::MAX_DEVICES);

        $user->forceFill([
            'known_devices' => $devices,
            'last_login_device' => $label,
        ])->save();

        return $previousLogin;
    }

    private function notifyNewDevice(User $user, string $label, ?string $ip): void
    {
        try {
            Mail::to($user->email)->send(new NewDeviceLoginMail($user, $label, $ip));
        } catch (\Throwable $e) {
            // La notification ne doit jamais bloquer la connexion
            Log::warning('Email nouvel appareil non envoyé : ' . $e->getMessage());
        }
    }

    /**
     * Étiquette lisible du navigateur/système : « Chrome sur Windows »,
     * « Safari sur iPhone », « Firefox sur Android »...
     */
    public function deviceLabel(string $userAgent): string
    {
        $ua = strtolower($userAgent);

        // Navigateur (du plus spécifique au plus générique)
        $browser = match (true) {
            str_contains($ua, 'edg/') || str_contains($ua, 'edge') => 'Edge',
            str_contains($ua, 'opr/') || str_contains($ua, 'opera') => 'Opera',
            str_contains($ua, 'samsungbrowser') => 'Samsung Internet',
            str_contains($ua, 'chrome') && !str_contains($ua, 'chromium') => 'Chrome',
            str_contains($ua, 'chromium') => 'Chromium',
            str_contains($ua, 'firefox') => 'Firefox',
            str_contains($ua, 'safari') => 'Safari',
            default => 'Navigateur inconnu',
        };

        // Système
        $os = match (true) {
            str_contains($ua, 'iphone') => 'iPhone',
            str_contains($ua, 'ipad') => 'iPad',
            str_contains($ua, 'android') => str_contains($ua, 'mobile') ? 'Android' : 'Android (tablette)',
            str_contains($ua, 'windows') => 'Windows',
            str_contains($ua, 'mac os x') || str_contains($ua, 'macintosh') => 'Mac',
            str_contains($ua, 'cros') => 'Chromebook',
            str_contains($ua, 'linux') => 'Linux',
            default => 'appareil inconnu',
        };

        return $browser . ' sur ' . $os;
    }
}
