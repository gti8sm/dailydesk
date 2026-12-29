<x-mail::message>
# Nouvelle connexion détectée

Bonjour {{ $user->name }},

Votre compte **{{ config('app.name', 'DailyDesk') }}** vient d'être utilisé depuis un **nouvel appareil** :

<x-mail::table>
| Information | Valeur |
|-------------|--------|
| Date | {{ now()->locale('fr')->translatedFormat('d/m/Y à H:i') }} |
| Appareil | {{ $deviceLabel }} |
| Adresse IP | {{ $ip ?? 'inconnue' }} |
</x-mail::table>

## Si c'était vous

Aucune action nécessaire : c'est simplement la première connexion depuis cet appareil.

## Si ce n'était PAS vous

Agissez immédiatement :

1. **Changez votre mot de passe** dès maintenant
2. Activez la **double authentification** dans votre profil (un code par email à chaque connexion)
3. Prévenez l'administrateur de votre mairie

Si vous utilisez un mot de passe identique sur d'autres services, changez-le également.

À bientôt sur DailyDesk
</x-mail::message>
