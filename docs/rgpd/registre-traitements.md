# RGPD : registre des traitements et durées de conservation

Document de travail du chantier « demande de données personnelles » (plan en mémoire : `plan-purge-comptes-inactifs`).
**Les durées et bases légales ci-dessous sont à faire valider** par la personne compétente (trésorier, expert-comptable, DPO ou CNIL) avant la mise en production. Ce n'est pas un avis juridique.

Contact RGPD : gestion@eveoniris.com

## Règles de durée retenues

| Catégorie | Durée | Départ | Source / état |
|---|---|---|---|
| Compte sans état civil ou sans personnage | 12 mois sans manifestation (alerte à 11 mois), puis anonymisation | Dernière manifestation | Décision gestion, 2026-12-16 |
| Profil, état civil, messages, logs de connexion et d'action, registre des demandes | 5 ans | Fin de la relation = dernière manifestation de la personne, sinon date de désactivation pour inactivité | Décision gestion, 2026-12-15 |
| Journaux techniques sur fichier (`prod-*.log`, `csp-*.log`, `error_acces.log`) : peuvent contenir IP, URL et identifiants | 31 jours | Écriture | `app:journaux:purger` et `app:acces-log:purger`, cron `bin/cron-purge-logs.php` |
| Pièces comptables et justificatifs de paiement | 10 ans | Clôture de l'exercice | Code de commerce L123-22 (citée par la CNIL), à confirmer. Hors LarpManager : HelloAsso et comptabilité de l'association |
| Documents fiscaux | 6 ans (ou 10 ans pour les échéances après le 1er janvier 2027, sources divergentes) | Voir texte | Livre des procédures fiscales L102 B, à confirmer |
| Lutte anti-blanchiment (5 ans après la fin de la relation) | Sans objet pour l'association | | Code monétaire et financier L561-12 : vise les établissements assujettis, portée par HelloAsso |
| Emprunt de matériel : coordonnées de l'emprunteur (nom, téléphone, e-mail, adresse, commentaire) | 12 mois | Fin de la relation = dernière manifestation du compte, et au plus tôt la clôture du dossier (litige compris). Sans compte : clôture du dossier | Décision gestion, 2027-01-01. `app:stock:purger-emprunts`, cron `bin/cron-purge-logs.php` |
| Emprunt de matériel : pièce d'identité | 1 mois | Clôture du dossier, refus ou annulation de la demande | Proposition, à valider |
| Stock : sauvegardes ZIP avant suppression en masse (noms des responsables d'achat et des auteurs de modifications) | 6 mois | Création de la sauvegarde | Décision gestion, 2027-01-02. `app:stock:purger-sauvegardes`, cron `bin/cron-purge-logs.php` |
| Demande RGPD : délai de réponse | 1 mois | Réception | RGPD art. 12 |
| Rétractation après confirmation | 24 h (aucun pour un export seul) | Clic sur le lien de confirmation | Choix interne |
| Lien de téléchargement de l'export | 1 à 30 jours, choix de la personne (7 par défaut) | Génération | Choix interne |

## Données par traitement

| Bloc | Données (entité, champ) | Effacement | Conservé malgré la demande |
|---|---|---|---|
| A Identité | `EtatCivil` : nom, prénom, prénom d'usage, téléphone, photo, date de naissance, personne à prévenir, tel PAP, fedegn | Champs vidés | Non |
| B Santé | `EtatCivil.probleme_medicaux`, restrictions alimentaires (`user_has_restriction`), `restrictionsSaisiesLe`, couchage / spécial | Supprimés | Non (alerte si GN en cours) |
| C Coordonnées de compte | `User` : email_contact, discordPseudo, discordId, trombineUrl, uiTheme | Vidés, bot Discord délié | Email de connexion tant que le compte existe |
| D Appartenances | Groupe, groupe secondaire, religion (via les personnages) | Retrait des participations à venir | Voir E |
| E Personnages | `Personnage` (nom, surnom, photo, trombine, matériel), `PersonnageBackground`, `Background`, questions / réponses | Au choix : conserver, délier, anonymiser, supprimer les textes, supprimer (refusé si héritier) | Données de jeu des autres joueurs |
| F Compte | `User` : email, username, password, tokens, refresh tokens, `ApiClient`, `LoginHistory`, `LogAction` (ip, user-agent) | Anonymisation du compte (le `User` n'est pas supprimé : les clés étrangères l'interdisent) | Logs de sécurité jusqu'au terme des 5 ans |
| G Autres | Messages, notifications, fichiers (`Document`, `DepouillementPhoto`), `Debriefing`, `FicheRetourGroupe`, `Intrigue`, `Rumeur`, `Relecture` | Messages et fichiers supprimés (par défaut) ; écrits d'orga conservés avec l'auteur retiré | Écrits d'orga anonymisés |
| Billetterie | `Billet`, `BilletSync` (email, nom, `raw_data`) | Email, nom et données brutes vidés | Référence technique HelloAsso (ID event ou ID transaction, champ à venir), montant, date |
| Emprunts de matériel | `StockPanier`, `StockEmprunt` (nom, téléphone, email, adresse, pièce d'identité, commentaire), noms libres de responsables (`StockEmprunt`, `StockRetour`, `StockObjet`) | Anonymisés par `EmpruntsStockService` | Jusqu'à 12 mois (litige). Numéro, objets, dates et caution sans limite : suivi du stock |

## Exports de données par les scénaristes

| Export | Finalité | Données | Destinataires | Réserve |
|---|---|---|---|---|
| CSV des membres d'une session de groupe (`groupe.membres.export`) | Préparer le GN : suivre la composition du groupe (classe, croyances, ferveur, ancienneté du personnage) | Participant, nom, prénom, email de connexion, chef de groupe, date du premier GN du personnage, personnage, classe, croyances et niveaux de ferveur, indicateur « sensible » (`Personnage::isSensible()`, vrai pour un joueur de moins de 18 ans : l'indicateur peut donc révéler un mineur) | Scénaristes et organisateurs (`ROLE_SCENARISTE`, `ROLE_ORGA`, `ROLE_ADMIN` par héritage) | Pas d'adresse, de téléphone, de santé ni de date de naissance. Fichier téléchargé sur le poste du destinataire : à supprimer après le GN |
| Sauvegarde complète du stock (`gestion_stock.csv.sauvegarde_complete`) | Garder une copie de la gestion de stock hors du site | Toutes les tables `stock_*`, dont les coordonnées des emprunteurs et la pièce d'identité tant qu'elles ne sont pas effacées, photos et factures | `ROLE_STOCK_ADMIN` (et `ROLE_ADMIN` par héritage) | Rien n'est gardé sur le serveur. Fichier téléchargé sur le poste du destinataire : hors des effacements automatiques, à supprimer quand il ne sert plus |

## Cas bloquants

- **Participation à un GN à venir** : blocage total. La personne contacte gestion@eveoniris.com pour annuler la participation (billet délié, remboursement ou non), puis le traitement reprend. Pas d'anonymisation automatique.
- **Personnage avec héritier** : l'option supprimer / anonymiser le personnage reste suspendue tant que le joueur de l'héritier n'a pas fait la même demande. La personne peut contacter l'héritier ou gestion@eveoniris.com, ou choisir une autre option. Sans réponse sous 7 jours, le personnage est anonymisé (jamais supprimé).

## Comptes inactifs (purge automatique)

Commande `app:comptes:purger` (simulation par défaut, `--apply`, `--lot` 60 par défaut, `--now`), cron `bin/cron-comptes-inactifs.php` (constante `COMPTES_INACTIFS_APPLY` à `false` tant que la simulation n'est pas validée). Service `App\Service\Rgpd\ComptesInactifsService`.

| Profil | Alerte par mail | Anonymisation |
|---|---|---|
| Compte sans état civil ou sans personnage (`personnage.user_id` ou `user.personnage_id`) | 11 mois après la dernière manifestation | 12 mois après, et au moins 30 jours après l'alerte réussie |
| Compte avec état civil et personnage | 4 ans 11 mois | 5 ans, et au moins 30 jours après l'alerte réussie |

- **Dernière manifestation** (`user.derniere_manifestation_at`) : connexion réussie (formulaire, remember_me, login de l'API ; pas la prise de contrôle par un admin), création d'une demande de données. Une manifestation remet `alerte_inactivite_at` à NULL. Initialisée par la migration `Version20261216100000` avec la trace la plus récente : création du compte, `lastConnectionDate`, connexion réussie de `login_history` (hors `switch_user`), inscription et fin de GN passées, `participant.billet_date` passée, message écrit, `api_client.last_used_at`, demande de données. Un compte sans aucune trace est traité comme ancien : alerte d'abord.
- **Alerte** : jamais d'anonymisation sans alerte réussie ; si l'envoi échoue, `alerte_inactivite_at` n'est pas posée. Un compte sans adresse valide n'est ni alerté ni anonymisé. Une alerte antérieure au seuil du profil actuel ne compte pas.
- **Exclusions** : rôle autre que `ROLE_USER` / `ROLE_BETA_TEST`, participation à un GN à venir (un GN sans aucune date compte comme à venir), demande de données ouverte, compte déjà anonymisé. Un compte désactivé (à la demande de la personne ou jamais confirmé) reste soumis au délai ; son mail l'invite à écrire à gestion@eveoniris.com.
- **Action** : tous les blocs (A, B, C, E, G, billetterie, F), personnages **déliés** (nom et textes conservés, possible aussi avec un héritier). Une ligne `demande_donnees` de type `inactivite`, statut exécutée, identifiant pseudonymisé calculé avant l'anonymisation et rapport JSON, sert de registre. Pas de mail de rapport final ni de notification aux scénaristes.

## Information des scénaristes

À l'exécution, notification au scénariste du personnage et à celui du groupe du personnage : nettoyer les informations sur les drives et le poste local, voir avec la personne s'il faut purger les mails d'échange. Suivi « nettoyage fait » par scénariste.

## À valider

1. Durées 5 / 10 ans et fiscalité ci-dessus (trésorier, expert-comptable).
2. Que la référence technique HelloAsso, le montant et la date puissent rester après effacement.
3. Durée de conservation du registre des demandes (5 ans après exécution retenus).
4. Politique de confidentialité à mettre à jour (étape D10).
