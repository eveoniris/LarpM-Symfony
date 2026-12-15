# RGPD : registre des traitements et durées de conservation

Document de travail du chantier « demande de données personnelles » (plan en mémoire : `plan-purge-comptes-inactifs`).
**Les durées et bases légales ci-dessous sont à faire valider** par la personne compétente (trésorier, expert-comptable, DPO ou CNIL) avant la mise en production. Ce n'est pas un avis juridique.

Contact RGPD : gestion@eveoniris.com

## Règles de durée retenues

| Catégorie | Durée | Départ | Source / état |
|---|---|---|---|
| Profil, état civil, messages, logs de connexion et d'action, registre des demandes | 5 ans | Fin de la relation = dernière manifestation de la personne, sinon date de désactivation pour inactivité | Décision gestion, 2026-12-15 |
| Pièces comptables et justificatifs de paiement | 10 ans | Clôture de l'exercice | Code de commerce L123-22 (citée par la CNIL), à confirmer. Hors LarpManager : HelloAsso et comptabilité de l'association |
| Documents fiscaux | 6 ans (ou 10 ans pour les échéances après le 1er janvier 2027, sources divergentes) | Voir texte | Livre des procédures fiscales L102 B, à confirmer |
| Lutte anti-blanchiment (5 ans après la fin de la relation) | Sans objet pour l'association | | Code monétaire et financier L561-12 : vise les établissements assujettis, portée par HelloAsso |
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

## Cas bloquants

- **Participation à un GN à venir** : blocage total. La personne contacte gestion@eveoniris.com pour annuler la participation (billet délié, remboursement ou non), puis le traitement reprend. Pas d'anonymisation automatique.
- **Personnage avec héritier** : l'option supprimer / anonymiser le personnage reste suspendue tant que le joueur de l'héritier n'a pas fait la même demande. La personne peut contacter l'héritier ou gestion@eveoniris.com, ou choisir une autre option. Sans réponse sous 7 jours, le personnage est anonymisé (jamais supprimé).

## Information des scénaristes

À l'exécution, notification au scénariste du personnage et à celui du groupe du personnage : nettoyer les informations sur les drives et le poste local, voir avec la personne s'il faut purger les mails d'échange. Suivi « nettoyage fait » par scénariste.

## À valider

1. Durées 5 / 10 ans et fiscalité ci-dessus (trésorier, expert-comptable).
2. Que la référence technique HelloAsso, le montant et la date puissent rester après effacement.
3. Durée de conservation du registre des demandes (5 ans après exécution retenus).
4. Politique de confidentialité à mettre à jour (étape D10).
