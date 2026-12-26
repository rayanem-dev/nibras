# Nibras pour Android (TWA)

L'application habille `https://nibras.jawladev.com/`. Compilation : GitHub → Actions → « Android » → *Run workflow*. Le paquet est dans l'artefact `nibras-android` du run.

## APK d'essai
Sans secrets, le workflow signe avec une **clé jetable** créée pendant la compilation : l'APK s'installe pour essayer l'interface, mais il ne peut pas être publié, et la barre du navigateur reste visible tant que son empreinte n'est pas publiée.

## Version définitive (propriétaire)
1. Créer une clé de signature chez soi et la sauvegarder.
2. Secrets GitHub : `ANDROID_KEYSTORE_B64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`.
3. Reporter l'empreinte SHA-256 (et celle de Play App Signing) dans `android/empreintes.txt` ; le déploiement publie alors `/.well-known/assetlinks.json`.

## À vérifier sur un vrai téléphone
Connexion, appel et lecture d'une carte QR (autorisation de la caméra), impression d'un reçu et d'un bulletin, import d'un fichier CSV, bouton retour, arabe, thème sombre.
