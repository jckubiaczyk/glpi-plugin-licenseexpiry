# Notice — Synchronisation Microsoft 365 du plugin License Alerts

Version du plugin : 1.2.0 et suivantes (GLPI 12).

## À quoi sert la synchronisation

Depuis la version 1.2.0, le plugin License Alerts met à jour chaque jour, tout seul, les licences Microsoft 365 dans GLPI. Plus de saisie manuelle des quantités ni des dates de renouvellement : les alertes d'expiration reposent sur les vraies données de Microsoft.

| Donnée GLPI | Source Microsoft 365 |
| --- | --- |
| Une licence par produit payant (ex. Microsoft 365 Business Standard) | Les produits (SKU) souscrits sur le tenant |
| Nombre de postes | Total des licences des abonnements actifs |
| Date d'expiration | Prochaine date de renouvellement ou d'échéance de l'abonnement |
| Utilisateurs affectés (optionnel) | Les licences attribuées à chaque compte |

La synchronisation est en **lecture seule** côté Microsoft : GLPI ne modifie jamais rien dans Microsoft 365. Elle tourne chaque jour entre 5 h et 7 h, et peut aussi être lancée à la main depuis la page de configuration.

## Prérequis

- **Plugin License Alerts 1.2.0** ou plus, sur GLPI 12.
- Un compte Microsoft **Administrateur général** ou **Administrateur de rôle privilégié** dans Entra ID : seuls ces rôles peuvent accorder le consentement aux autorisations d'application de Microsoft Graph. La création de l'application peut être faite par un Administrateur d'application.
- Un compte GLPI avec le droit **Configuration** en écriture.
- Le serveur GLPI doit pouvoir joindre `login.microsoftonline.com` et `graph.microsoft.com` en HTTPS. Si GLPI passe par un proxy, celui de la configuration GLPI est utilisé.

## Étape 1 — Créer l'application dans Entra ID

Créez une application **dédiée** à cet usage, plutôt que de réutiliser une application existante (envoi de mails, IMAP…) : droits minimaux, secret renouvelé indépendamment, usage clair. Portail : [entra.microsoft.com](https://entra.microsoft.com).

1. **Applications > Inscriptions d'applications > Nouvelle inscription**
    - Nom : `GLPI - License Alerts`
    - Types de comptes pris en charge : **Comptes dans cet annuaire d'organisation uniquement**
    - URI de redirection : laisser vide, puis **Inscrire**.
2. Sur la page **Vue d'ensemble**, noter :
    - l'**ID d'application (client)** ;
    - l'**ID de l'annuaire (locataire)**, aussi appelé ID du tenant.
3. **Autorisations de l'API > Ajouter une autorisation > Microsoft Graph > Autorisations d'application** (et non « déléguées »), puis cocher les trois autorisations du tableau ci-dessous.
4. Cliquer sur **Accorder un consentement d'administrateur pour [votre organisation]**. Les trois lignes doivent passer à l'état « Accordé » (coche verte).
5. **Certificats & secrets > Secrets client > Nouveau secret client** : une description (ex. `GLPI`) et une durée (12 ou 24 mois).
6. Copier immédiatement la colonne **Valeur** : elle n'est affichée qu'une seule fois. Ne pas confondre avec l'« ID de secret », qui ne sert à rien ici.
7. Noter la **date d'expiration** du secret : à cette date, la synchronisation s'arrêtera. Elle se saisit dans GLPI (étape 2), qui vous préviendra avant l'échéance.

| Autorisation (application) | Sert à |
| --- | --- |
| `LicenseAssignment.Read.All` | Lire les produits et le nombre de postes (`/subscribedSkus`) |
| `Organization.Read.All` | Lire les abonnements et leurs dates de renouvellement (`/directory/subscriptions`) |
| `User.Read.All` | Lire qui a quelle licence (uniquement si la synchronisation des utilisateurs est activée) |

Toutes sont en lecture seule. Sources : [subscribedSkus](https://learn.microsoft.com/fr-fr/graph/api/subscribedsku-list?view=graph-rest-1.0), [directory/subscriptions](https://learn.microsoft.com/fr-fr/graph/api/directory-list-subscriptions?view=graph-rest-1.0), [users](https://learn.microsoft.com/fr-fr/graph/api/user-list?view=graph-rest-1.0).

## Étape 2 — Configurer GLPI

Dans GLPI : **Configuration > Alertes licences**, section **Synchronisation Microsoft 365**.

![Section Synchronisation Microsoft 365 (données fictives)](../configuration-m365.png)

| Champ | Valeur |
| --- | --- |
| Activer la synchronisation | Oui |
| ID du tenant (annuaire) | L'ID de l'annuaire (locataire) noté à l'étape 1 |
| ID client (application) | L'ID d'application (client) noté à l'étape 1 |
| Secret client (valeur) | La **Valeur** du secret. Elle est chiffrée avec la clé de GLPI et n'est plus jamais réaffichée : pour la garder, laisser le champ vide aux enregistrements suivants |
| Date d'expiration du secret client (depuis 1.2.1) | La date d'expiration affichée dans Entra ID à côté du secret. À l'approche de cette date (seuil d'alerte orange du plugin), un rappel apparaît sur la carte du tableau de bord, dans la page de configuration et dans le rapport de synchronisation |
| Synchroniser les utilisateurs affectés | Oui pour aligner les utilisateurs de chaque licence sur Microsoft 365. **Les affectations saisies à la main sur ces licences sont remplacées** |
| Ignorer les abonnements d'essai | Oui (recommandé) |
| Produits exclus | Codes SKU à ne pas suivre, séparés par des virgules (ex. `POWER_BI_PRO, VISIOCLIENT`). Les produits gratuits sont déjà ignorés |
| Entité des licences créées | Entité où créer les nouvelles licences (visibles dans les sous-entités) |

## Étape 3 — Tester, simuler, synchroniser

Les trois boutons en bas de la section enregistrent d'abord la configuration, puis lancent l'action. Faites-les dans cet ordre :

1. **Enregistrer et tester la connexion** — résultat attendu : « Connexion OK : X produits, Y abonnements — accès aux utilisateurs OK ». Rien n'est modifié.
2. **Enregistrer et simuler** — la synchronisation complète est calculée puis annulée : **rien n'est modifié dans GLPI**. Lire le rapport (tableau ci-dessous) avant d'aller plus loin.
3. **Enregistrer et synchroniser maintenant** — applique les changements. Le résultat reste affiché dans « Dernière synchronisation ».

Ensuite, la tâche automatique `m365sync` (**Configuration > Actions automatiques**) tourne chaque jour entre 5 h et 7 h. Elle s'active et se désactive avec le réglage « Activer la synchronisation ». Chaque modification de licence apparaît dans l'onglet **Historique** de la licence.

| Ligne du rapport | Ce qu'il faut vérifier |
| --- | --- |
| Créées | Produits sans licence GLPI de même nom : créés avec le nom commercial Microsoft. Pour rattacher plutôt une licence existante, renommez-la avant la première synchronisation |
| Mises à jour | Quantité et date qui vont changer : la date est celle de Microsoft, la plus fiable |
| Inchangées | Déjà à jour |
| Ignorées | Produits gratuits, essais ou exclus |
| Utilisateurs : ajoutés / retirés | Au premier passage, les affectations manuelles absentes de Microsoft 365 sont retirées |
| Introuvables dans GLPI | Comptes Microsoft 365 sans utilisateur GLPI correspondant (comptes de service, boîtes partagées, externes…) |
| Avertissements | Affectation refusée car le quota de la licence est atteint (postes affectés à des ordinateurs, par exemple) |

## Fonctionnement détaillé

Chaque produit Microsoft 365 payant devient une licence GLPI, retrouvée ensuite par son identifiant Microsoft (SKU) : vous pouvez la renommer dans GLPI sans casser le lien.

| Sujet | Règle appliquée |
| --- | --- |
| Rattachement | 1re synchronisation : licence GLPI de même nom que le produit (ex. « Microsoft 365 Business Standard »), sinon création (logiciel du même nom, éditeur Microsoft, type Abonnement). Ensuite : par SKU |
| Nombre de postes | Somme des licences des abonnements actifs du produit (plusieurs abonnements possibles) |
| Date d'expiration | La plus proche date de renouvellement des abonnements actifs |
| Abonnement échu | En période de grâce, suspendu ou bloqué : la licence est datée de la veille, donc affichée en rouge et signalée par les alertes. Le statut apparaît dans le rapport (ex. `Warning×1`) |
| Produits ignorés | Gratuits (Power Automate Free, Power BI gratuit, Teams Exploratory…), essais si l'option est active, SKU exclus |
| Utilisateurs | Compte Microsoft 365 rapproché d'un utilisateur GLPI par adresse email, puis par identifiant de connexion (partie avant le @, comptes issus d'un annuaire uniquement). Ajouts et retraits seulement sur les licences synchronisées. Si Microsoft ne renvoie aucun utilisateur, les affectations ne sont pas touchées |
| Champs non modifiés | Nom, commentaire, numéro de série et autres champs saisis dans GLPI : jamais écrasés |
| Licence supprimée dans GLPI | Recréée à la synchronisation suivante ; pour ne plus la suivre, ajouter son SKU aux produits exclus |

Une synchronisation est tout ou rien : en cas d'erreur (Microsoft injoignable, droits manquants…), aucune modification n'est enregistrée.

## Maintenance et dépannage

**Renouveler le secret avant son expiration.** Dans Entra ID, créer un nouveau secret sur la même application, coller sa **Valeur** et sa nouvelle **date d'expiration** dans GLPI, cliquer sur **Enregistrer et tester la connexion**, puis supprimer l'ancien secret.

**Où regarder.** Le résultat du dernier passage s'affiche dans « Dernière synchronisation » sur la page de configuration. L'historique complet est dans **Configuration > Actions automatiques > m365sync > Journaux**, et dans le fichier `files/_log/licenseexpiry-m365.log` du serveur GLPI.

| Message | Cause probable | Correction |
| --- | --- | --- |
| `AADSTS7000215` invalid client secret | L'« ID de secret » a été saisi au lieu de la Valeur, ou faute de frappe | Créer un nouveau secret et coller sa Valeur |
| `AADSTS7000222` secret expiré | Le secret a dépassé sa date d'expiration | Renouveler le secret (ci-dessus) |
| `AADSTS700016` application introuvable | ID client erroné, ou application d'un autre annuaire | Vérifier l'ID d'application et l'ID du tenant |
| `AADSTS90002` tenant introuvable | ID du tenant erroné | Recopier l'ID de l'annuaire (locataire) |
| `AADSTS53003` bloqué par l'accès conditionnel | Une stratégie d'accès conditionnel vise les identités de charge de travail | Exclure l'application de la stratégie, ou autoriser l'adresse IP du serveur GLPI |
| `Microsoft 403` Authorization_RequestDenied / Insufficient privileges | Autorisation manquante ou consentement non accordé | Revoir l'étape 1, points 3 et 4 (trois coches vertes) |
| Utilisateurs introuvables dans GLPI | Adresse email absente ou différente dans GLPI | Compléter l'email de l'utilisateur dans GLPI (souvent importé par LDAP) |
| Avertissement « quota atteint » | La licence a aussi des postes affectés à des ordinateurs | Retirer ces affectations, ou autoriser le dépassement sur la licence |
