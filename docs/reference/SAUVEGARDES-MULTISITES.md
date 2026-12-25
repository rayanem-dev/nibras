# Sauvegardes des applications multisites : règle et contrat (v3, projet du 11/12)

Décision du propriétaire (appel du 11/12) :
- La console JawlaDev a le contrôle total des **comptes suprêmes** de toutes les applications multisites.
- La brique `sauvegardes` de `rayanem-dev/lib` devient **la règle pour toutes les applications multisites**.
- **Programmateur centralisé dans la console** : c'est elle qui déclenche les sauvegardes automatiques des applications (pas dix programmateurs différents). Le client ne programme rien.
- **Rétention applications : 7 jours + le dernier jour de chaque mois** (nombre de mois gardés : à confirmer, 12 proposé). **Console (vitrine) : 30 jours**, fréquence et nombre de jours réglables.
- **Client (dans l'application)** : aperçu de ses sauvegardes, **sauvegarde manuelle**, **téléchargement**, **restauration**. Rien d'autre.
- **Console (compte suprême)** : voit toutes les sauvegardes de toutes les applications, peut en lancer, télécharger, restaurer (support : ex. base de la veille d'un client). Alerte si une sauvegarde échoue ou n'est pas passée.
- La console **n'est plus un cas à part** : la sauvegarde « code + base de chaque site » actuelle (`api/_backup.php`) reste pour la vitrine et les sites non multisites.

## Contrat (même signature que `docs/API-ADMIN-APPS.md` : `X-JD-Time`, `X-JD-Nonce`, `X-JD-Sig`, `X-JD-Idem`)
| Route | Effet |
|---|---|
| `GET /jawla-admin/v1/sauvegardes` | Liste (lecture seule) : `[{id, espace, type (auto\|manuelle\|avant_restauration), portee (espace\|application), date, taille, sha256, version_app, statut, garde (quotidienne\|mensuelle)}]`, plus `derniere_ok`, `prochaine`, `rotation`. |
| `POST /jawla-admin/v1/sauvegarde` `{"espace":"id"\|"tous"}` | Lance une sauvegarde maintenant (appelée par le programmateur de la console ou par le bouton). Idempotente (`X-JD-Idem`). |
| `GET /jawla-admin/v1/sauvegardes/<id>/fichier` | Téléchargement en flux (ou lien signé à usage unique, quelques minutes). Jamais de lien public. |
| `POST /jawla-admin/v1/restauration` `{"id","espace","confirme":"<nom de l'espace retapé>"}` | Restaure. Voir garde-fous. |

Côté application (écrans clients) : mêmes opérations pour **son propre espace uniquement**, sans programmation.

## Garde-fous de restauration (leçon de l'incident Sijil : fichier d'une entreprise restauré dans l'espace éditeur)
1. **Manifeste dans chaque sauvegarde** (`manifest.json`) : application, **identifiant d'espace**, portée (`espace` / `editeur`), version de l'application, version du schéma, date, empreinte SHA-256 du contenu.
2. **Refus** si l'application, l'espace ou la portée du fichier ne correspondent pas à la cible ; **aucune** restauration d'un fichier d'entreprise vers l'espace éditeur (ni l'inverse) ; schéma plus récent que l'application refusé.
3. **Confirmation forte** : retaper le nom de l'espace cible ; console : double authentification + entrée au journal.
4. **Sauvegarde automatique de l'espace cible juste avant** (`avant_restauration`, jamais supprimée par la rotation avant 30 jours) ; restauration dans une transaction ou un espace temporaire puis bascule.
5. Une restauration touche **un seul espace** (jamais « tout » en un clic) ; lecture seule de l'espace pendant l'opération.
6. Journal : qui, quand, quel fichier, quel espace, résultat.

## Autres règles
- Fichiers **chiffrés au repos** (clé propre à l'application, hors dépôt) ; stockés hors du dossier web ; empreinte vérifiée à chaque téléchargement et restauration.
- **Rotation** appliquée par l'application : 7 quotidiennes + dernière de chaque mois ; les sauvegardes `avant_restauration` et `manuelle` ne comptent pas dans les 7.
- **Alertes** (console) : aucune sauvegarde réussie depuis 26 h, échec, espace disque faible → pastille « À faire maintenant » + e-mail à `contact@`.
- Aucune donnée métier ne transite par la liste ; seules les métadonnées ci-dessus.

## Décisions du propriétaire (11/12)
1. **12 mois** de sauvegardes mensuelles (dernier jour du mois), en plus des 7 quotidiennes. 2. Téléchargement : **lien signé à usage unique et de courte durée** (choix de la console ; jamais de flux public). 3. **Restauration d'une base depuis la console pour le support : confirmée** ; Darsy+ (Apps Script) **hors règle** pour le moment. 4. Programmateur : **chaque nuit à minuit (00 h 00, heure d'Alger)**, modifiable dans la console. 5. **Toutes les applications multisites en même temps** (pas d'application pilote) : Sijil, Siraj, Mahd, Boutika, Pompa, Horeca.
Brique : à ajouter / mettre à jour dans `rayanem-dev/lib` (dossier `sauvegardes/`), comme règle commune ; le bandeau « Installer » (brique `boutoninstaller`, repli toujours visible) est la règle pour **tous** les sites.


**Portée `solo` (22/12, Sijil Solo)** : un espace de portée `solo` (code `SOLO`, comptes personnels, pas un client) est accepté et affiché « solo » ; restauration protégée (retaper le nom). Conservation mensuelle bornée à 12 mois civils (règle commune ; à reporter dans `lib/sauvegardes`).
