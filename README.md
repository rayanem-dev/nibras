# Nibras / نبراس : gestion des écoles privées

- `web/` : l'application (PHP / MySQL, interface FR / EN / AR). Seul ce dossier est publié.
- `docs/` : cahier des charges, maquette, plan Android, mise en ligne, références.
- `tests/` : `node --test tests/*.test.js` puis `node tests/parcours.js` (MariaDB locale, base finissant par `_test`, variables `NIBRAS_TEST_DSN` / `_USER` / `_PASS`).
- `dev/` : `node dev/generer.js` après toute modification de `dev/aide.json` ou de la version.

État : socle (lot 1), dossiers (lot 2), emploi du temps et présences (lot 3). Notes, frais et annonces : lots 4 à 6.
