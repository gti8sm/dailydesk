# Recette de mise en essai — DailyDesk

Check-list de validation avant et pendant l'essai auprès d'une mairie.
Cocher au fur et à mesure. Durée estimée : 1 à 2 journées de tests réels
d'usage en conditions (idéalement avec des vraies journées de cantine
et de garderie).

## Comptes de démonstration (mairie de Beauville)

Mot de passe commun à tous les comptes de démo : **Demo-2026!**

| Compte | Rôle | Usage |
|---|---|---|
| marie.dupont@beauville.fr | admin | Admin mairie — accès complet |
| sophie.martin@beauville.fr | personnel_mairie | Agent garderie + saisie cantine |
| karim.benali@beauville.fr | alsh | Animateur ALSH — garderie |
| jean.rocher@beauville.fr | cantine | Cuisinier — menus et présences repas |
| claire.moreau@beauville.fr | enseignant | Enseignante — événements |
| nathalie.dupont@famille.fr (et autres @famille.fr) | parent | Portail parent |

Compte central (plateforme) : simonmaraval@smallwebconcept.fr — super admin.

---

## A. Préparation (avant l'essai)

- [ ] Tenant de la mairie créé (via `/central/tenants` ou validation d'une demande démo)
- [ ] `php artisan permissions:sync` exécuté (rôles et permissions à jour)
- [ ] Sauvegarde manuelle créée (page Système) avec commentaire « avant essai »
- [ ] Cron actif (sauvegardes nocturnes) — vérifier une sauvegarde « automatique nocturne » le lendemain
- [ ] Monitoring UptimeRobot opérationnel sur `/health`
- [ ] Écoles et classes de la mairie créées
- [ ] Agents de la mairie créés avec les rôles adaptés (+ leur faire activer la 2FA)

## B. Connexion et comptes

- [ ] Connexion avec chaque rôle → tableau de bord adapté (cuisinier → cantine, agent ALSH → garderie selon l'heure, admin → dashboard complet)
- [ ] « Mot de passe oublié » → email reçu → nouveau mot de passe
- [ ] Activation de la 2FA depuis le profil → déconnexion → reconnexion → code par email
- [ ] Un compte désactivé ne peut plus se connecter
- [ ] Déconnexion (menu et mobile)

## C. Familles et enfants

- [ ] Création manuelle : famille + parent (contact principal, autorisation de récupération) + enfant
- [ ] Édition d'une famille (parent conservé, ligne vide ignorée)
- [ ] Suppression (corbeille) puis réimport possible
- [ ] Export RGPD d'une famille (JSON complet)
- [ ] Import CSV familles (modèle téléchargé) — avec parents et sans
- [ ] Import CSV enfants : écoles/classes reconnues, abonnements cantine/garderie, allergies, dates JJ/MM/AAAA acceptées
- [ ] Ré-import du même fichier : doublons ignorés, aucune erreur

## D. Garderie — pointage quotidien (tablette)

- [ ] Pavé alphabétique : recherche par lettres, sélection automatique
- [ ] Pointage arrivée → heure horodatée, panneau « présences du jour » à jour
- [ ] Pointage départ → durée totale calculée
- [ ] Enfant non inscrit présent exceptionnellement : pointable + badge
- [ ] Signalement d'un fait (chute, incident) horodaté
- [ ] Rapport mensuel : jours, heures totales, moyenne — export CSV
- [ ] Changement de date : présences d'un autre jour

## E. Cantine — pointage quotidien (tablette) — points sensibles récents

- [ ] Enfants inscrits pré-cochés présents
- [ ] Passage « Présent → Absent » **avec chaque rôle** (admin, personnel, cuisinier) — doit fonctionner sans message d'erreur
- [ ] Rétablissement « Absent → Présent »
- [ ] Enfant non inscrit : bouton « + Présent » (repas exceptionnel)
- [ ] Allergies visibles sur la fiche enfant (signalement cuisinier)
- [ ] Goûter (si activé) : saisie séparée
- [ ] Rapport mensuel + export CSV (nombre de repas par type)
- [ ] Test en 4G/wifi faible si applicable (rechargement de page)

## F. Menus de la cantine

- [ ] Catalogue de plats pré-chargé, création d'un plat avec allergènes
- [ ] Composition d'un menu de semaine (par catégories)
- [ ] Menu publié par défaut → visible par les parents
- [ ] Menu en brouillon → invisible des parents
- [ ] Duplication d'un menu d'une semaine à l'autre

## G. Portail parent

- [ ] Invitation d'un parent (fiche famille) → email reçu
- [ ] Le parent définit son mot de passe et se connecte
- [ ] Agenda : menus et événements de SES enfants uniquement
- [ ] Allergènes de l'enfant signalés sur les menus
- [ ] Un parent ne voit pas les données d'une autre famille
- [ ] Téléchargement du menu en PDF

## H. Site public de la commune

- [ ] Page d'accueil avec blocs, actualités, agenda
- [ ] Création d'une actualité → visible sur l'accueil
- [ ] Création d'un événement → visible dans l'agenda
- [ ] Formulaire de contact : envoi d'un message → reçu dans l'interface → réponse par email
- [ ] Menus cantine publics à jour
- [ ] Mentions légales / accessibilité complétées

## I. Stock (si module activé)

- [ ] Lieux de stockage, articles avec seuil d'alerte
- [ ] Mouvements entrée/sortie → stock courant juste
- [ ] Passage sous le seuil → alerte email reçue

## J. Rapports et exports

- [ ] Export par plage de dates : cantine (repas par type + totaux)
- [ ] Export par plage de dates : garderie (jours, heures, moyenne)
- [ ] Ouverture des CSV dans Excel (séparateur points-virgules, accents corrects)

## K. Aide et support

- [ ] Bulle d'aide contextuelle sur chaque module
- [ ] Guide utilisateur PDF téléchargeable (bulle d'aide)
- [ ] Création d'un ticket support → réponse → conversation tracée

## L. Clôture de l'essai

- [ ] Sauvegarde finale (avec commentaire « fin d'essai »)
- [ ] Recueillir les retours de la mairie (points bloquants, manques, confort)
- [ ] Décider : purge des données de test ou bascule en réel
- [ ] Vérifier les sauvegardes automatiques de la période d'essai
