# Nibras pour Android (TWA) : plan

L'application Android habille le site `https://nibras.jawladev.com/` (Trusted Web Activity, Bubblewrap) : aucune réécriture, les mises à jour du site arrivent tout de suite. Modèle : `docs/reference/pompa-android/`.

## Réglages prévus
| Clé | Valeur |
|---|---|
| `packageId` | `com.jawladev.nibras` |
| `host` | `nibras.jawladev.com` |
| `name` / `launcherName` | « Nibras — gestion d'école » / « Nibras » |
| `display` / `startUrl` | `standalone` / `/` |
| `themeColor` | `#10273F` (bleu nuit du logo) |
| `backgroundColor` | `#FFFFFF` |
| `appVersion` | version du site `AAAA.MM.JJ.n` (clé `appVersion`) |
| `appVersionCode` | entier croissant calculé depuis la version, vérifié par un test |
| `minSdkVersion` | 24 |
| `splashScreenFadeOutDuration` | 300 |
| `enableNotifications` | `false` en v1 |
| `enableSiteSettingsShortcut` | `true` (contrôler que `ManageDataLauncherActivity` est bien présente dans le manifeste généré) |
| `minifyEnabled` (Gradle) | `false` |

## Étapes
1. **PWA d'abord** (lot 1) : `manifest.json`, `sw.js` avec `fetch` et sans cache des données, icônes 192 / 512 / maskable tirées de la lanterne du logo.
2. **Dépôt** : `android/twa-manifest.json`, `android/README.md`, `android/empreintes.txt`, `tests/android.test.js`, `.gitignore` (`*.keystore`).
3. **Compilation** : workflow manuel `.github/workflows/android.yml` repris du modèle : Bubblewrap 1.28.1, build-tools 36.1.0, `bubblewrap update` **avant** `build`, `jcenter` remplacé par `mavenCentral`, relance si Maven répond 429.
   Correctifs appris sur les autres applications, à appliquer après `update` et avant `build` : `minifyEnabled false` dans `app/build.gradle` ; après la compilation, le workflow échoue si `ManageDataLauncherActivity` manque dans le manifeste. `minSdk` 24 et `splashScreenFadeOutDuration` vérifiés par `tests/android.test.js`.
4. **Essai local** : APK signé avec une clé de test jetable, jamais commitée.
5. **Liens vérifiés** : `/.well-known/assetlinks.json` produit depuis `empreintes.txt` et publié par le déploiement.
6. **Recette sur un vrai téléphone** : connexion, appel et lecture du QR (autorisation caméra), impression d'un reçu et d'un bulletin (zone d'impression isolée, comme Pompa), choix de fichier, bouton retour, arabe, thème sombre.

## À faire par le propriétaire
1. Compte développeur Google Play.
2. Créer sa clé de signature chez lui et la sauvegarder.
3. Secrets GitHub : `ANDROID_KEYSTORE_B64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`.
4. Reporter l'empreinte SHA-256 de Play App Signing dans `empreintes.txt`.
5. Fiche Play : textes FR / EN / AR, captures sans donnée réelle, politique de confidentialité publique, formulaire « sécurité des données ». Une application qui traite des données de mineurs doit aussi déclarer son public cible : ici des adultes (personnel et parents), pas les enfants. La publication reste sa décision.

## Limites
Connexion Internet nécessaire ; aucune donnée d'élève mise en cache hors ligne ; pas de notifications en v1.
