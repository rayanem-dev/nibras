# Pompa pour Android (TWA)

L'application Android n'est que l'**habillage** du site https://pompa.jawladev.com/ (Trusted Web Activity, générée par Bubblewrap) : aucune réécriture, les mises à jour du site arrivent tout de suite. Identifiant du paquet : `com.jawladev.pompa`. Une connexion Internet est nécessaire (comme pour le site).

## Ce qui est dans le dépôt
- `twa-manifest.json` : configuration Bubblewrap (version alignée sur le site, vérifiée par `tests/android.test.js`).
- `empreintes.txt` : empreintes SHA-256 **publiques** du certificat de signature ; `dev/build.js` en tire `/.well-known/assetlinks.json` (publié par le déploiement du site). Vide = rien n'est publié.
- `.github/workflows/android.yml` : compilation manuelle (`workflow_dispatch`) avec **les secrets du propriétaire**. Ne publie rien sur le Play Store.
- **Jamais** de clé (`*.keystore`), de mot de passe ni de jeton dans le dépôt ni dans une conversation (`.gitignore` les exclut, un test le vérifie).

## À faire par le propriétaire
1. Créer le compte développeur Google Play (frais d'inscription uniques).
2. Générer sa clé de signature **chez lui** : `keytool -genkeypair -v -keystore pompa-android.keystore -alias pompa -keyalg RSA -keysize 2048 -validity 10000`. La conserver (sauvegarde) : sa perte empêche les mises à jour.
3. Créer les 4 secrets GitHub : `ANDROID_KEYSTORE_B64` (`base64 -w0 pompa-android.keystore`), `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`, puis lancer le workflow « Android (paquet signé) » : il fournit un APK (test sur téléphone) et un AAB (Play).
4. Dans la console Play (Play App Signing), relever l'empreinte SHA-256 du certificat de signature de l'appli, la mettre avec celle de sa clé de téléversement dans `empreintes.txt` (une par ligne), puis déployer le site : sans `assetlinks.json`, l'appli affiche la barre d'adresse du navigateur au lieu du plein écran.
5. Fiche Play : descriptions FR / EN / AR, captures (`kit/`), politique de confidentialité à une adresse publique, formulaire « sécurité des données ». Publication : sa décision seulement.

## Impression du bordereau
Dans une appli Android, `window.print()` imprime la page principale (pas un cadre) : `printHtml` (`web/core.js`) utilise donc `printPage` sur Android (zone à style isolé, reste de la page masqué, retirée après l'impression). L'utilisateur choisit « Enregistrer au format PDF » ou une imprimante Android. À valider sur un vrai téléphone.

## Limites connues
- Compilation validée le 24/12 depuis l'environnement de développement (Bubblewrap 1.28.1, JDK 21, build-tools 36.1.0, clé de test jetable) : APK signé v2/v3, `com.jawladev.pompa` 1.5.11, cible Android 16 (API 36), min API 24. Le workflow reprend les mêmes commandes mais n'a pas encore tourné sur GitHub (premier essai par le propriétaire avec ses secrets).
- Maven Central renvoie parfois « 429 » : relancer suffit (le workflow le fait seul).
- Pas de notifications (Pompa n'en envoie pas) ni de mode hors ligne.
