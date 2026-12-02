![logo](logo.png)
# Alertes Licences - Plugin GLPI

Plugin GLPI pour le suivi et les alertes d'expiration des licences logicielles.

## Apercu

### Tableau de bord
![Tableau de bord](dashboard.PNG)

### Configuration
![Configuration](configuration.PNG)

### Synchronisation Microsoft 365
![Synchronisation Microsoft 365](configuration-m365.png)

## Fonctionnalites

- **Tableau de bord** : carte affichant les licences avec dates d'expiration, colorees selon leur statut :
  - Rouge : licence expiree
  - Orange : licence expirant bientot (seuil configurable)
  - Vert : licence valide
- **Notifications email** : alertes automatiques pour les licences expirees ou bientot expirees
- **Configuration** : page de parametrage accessible depuis Configuration > Alertes licences
  - Seuil d'alerte (jours avant expiration)
  - Activation/desactivation des notifications
  - Frequence d'envoi des rappels
  - Email supplementaire destinataire
  - Couleurs personnalisables (fond et texte)

## Synchronisation Microsoft 365 (depuis 1.2.0)

Mise a jour automatique et quotidienne (lecture seule) des licences Microsoft 365 :
- une licence GLPI par produit payant (SKU) : nombre de postes et date de renouvellement ;
- rapprochement avec les licences existantes par leur nom (ex. « Microsoft 365 Business Standard »), sinon creation ;
- optionnel : utilisateurs GLPI affectes a chaque licence, alignes sur les attributions Microsoft 365
  (rapprochement par adresse email, puis par identifiant de connexion).

### Mise en place cote Microsoft (Entra ID)
1. **Entra ID > Inscriptions d'applications > Nouvelle inscription** (ex. « GLPI - License Alerts »), comptes de cet annuaire uniquement.
2. **Autorisations d'API > Ajouter > Microsoft Graph > Autorisations d'application** :
   `LicenseAssignment.Read.All`, `Organization.Read.All`, `User.Read.All`
   puis **Accorder le consentement administrateur**.
3. **Certificats et secrets > Nouveau secret client** : copier la **valeur** (affichee une seule fois) et noter sa date d'expiration.
4. Noter l'**ID d'application (client)** et l'**ID de l'annuaire (tenant)** (page Vue d'ensemble).

### Mise en place cote GLPI
**Configuration > Alertes licences > Synchronisation Microsoft 365** : saisir les trois valeurs, activer,
puis **Enregistrer et tester la connexion**, **Enregistrer et simuler** (aucune modification), et enfin
**Enregistrer et synchroniser maintenant**. La tache automatique `m365sync` tourne ensuite chaque jour (entre 5 h et 7 h).

Le secret est chiffre avec la cle de GLPI. Journal : `files/_log/licenseexpiry-m365.log`.

**Rappel d'expiration du secret (depuis 1.2.1)** : saisir la date d'expiration du secret client (affichee dans Entra ID)
dans le champ prevu. A l'approche de cette date (seuil d'alerte orange), un rappel apparait sur la carte du tableau de bord
(profils ayant le droit Configuration), sur la page de configuration et dans le rapport de synchronisation.

Notice complete (creation de l'application Entra ID, lecture du rapport, depannage) : [docs/synchronisation-microsoft-365.md](docs/synchronisation-microsoft-365.md).

## Prerequis

| Version du plugin | Version de GLPI |
|-------------------|-----------------|
| 1.1.x - 1.2.x     | 12.0.x          |
| 1.0.x             | 11.0.x          |

## Installation

1. Copier le dossier `licenseexpiry` dans `/marketplace/` ou `/plugins/` de votre installation GLPI
2. Aller dans **Configuration > Plugins**
3. Installer puis activer le plugin **Alertes licences**
4. Mise en place automatique d' "Expiration des licences" sur votre tableau de bord central

## Auteur

Jean-Christophe KUBIACZYK

## Licence

GPLv2+
