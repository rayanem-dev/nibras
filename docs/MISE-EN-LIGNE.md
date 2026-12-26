# Mettre Nibras en ligne

Rien n'est publié automatiquement. À faire dans cet ordre.

## 1. Avant tout
- Repasser le dépôt en **privé**.
- Lire la réserve sur les données d'enfants (cahier des charges § 6) : ne saisir aucune vraie donnée d'élève avant la vérification juridique et le choix de l'hébergement.

## 2. Hébergement
1. Créer le sous-domaine `nibras.jawladev.com` (certificat HTTPS actif, PHP 8.1 ou plus avec `pdo_mysql`, `mbstring`, `openssl`), un compte FTP limité à son dossier, une base MySQL et son utilisateur, la boîte `nibras@jawladev.com`.

## 3. GitHub → Settings → Secrets and variables → Actions
| Type | Nom | Contenu |
|---|---|---|
| Secret | `FTP_USERNAME`, `FTP_PASSWORD` | compte FTP du sous-domaine |
| Variable | `FTP_DIR` | dossier web du sous-domaine, terminé par `/` (obligatoire) |
| Secret | `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_HOST` | base (`DB_HOST` facultatif : `localhost`) |
| Secret | `INSTALL_KEY` | 32 caractères aléatoires au moins |
| Secret | `BACKUP_KEY` | 32 caractères au moins, **à conserver ailleurs** : sans elle, les sauvegardes sont illisibles |
| Secret | `JAWLA_ADMIN_KEY` | 32 caractères au moins, la même dans la console JawlaDev |

## 4. Publier et installer
1. Actions → « Publier sur nibras.jawladev.com » → Run workflow.
2. Ouvrir `https://nibras.jawladev.com/install.php`, saisir `INSTALL_KEY`, choisir l'identifiant et le mot de passe du compte éditeur. À relancer après une livraison qui ajoute une migration.
3. Se connecter avec le code `ADMIN`, créer une école d'évaluation, vérifier le lien de la direction.

## 5. Vérifier
- `https://nibras.jawladev.com/src/bootstrap.php` et `/data/` répondent « interdit » (403).
- `version.json`, `icon-512.png`, `nouveautes.json`, `naim-kb.json` répondent.
- L'e-mail d'invitation arrive (sinon copier le lien affiché à l'écran).
- Console JawlaDev : connecter Nibras avec `JAWLA_ADMIN_KEY`, puis lancer une sauvegarde.

## Interrupteur des décors de fête
Facultatif : poser `themedynamique.json` à la racine (`{"actif":false}` pour couper). La publication ne le crée ni ne l'écrase.

## Après la mise en ligne
- Réglages que Nibras propose par défaut et que la direction peut changer : jours de classe (dimanche à jeudi), appel par demi-journée en maternelle et au primaire, 3 trimestres, barèmes /10 et /20, poids 1 / 1 / 2, monnaie DA.
- Application Android : voir `android/README.md` (clé de signature du propriétaire, empreinte dans `android/empreintes.txt`).
- Kit commercial : `kit/sortie/`.
