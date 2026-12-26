# Nibras / نبراس : gestion des écoles privées

- `web/` : l'application (PHP / MySQL, interface FR / EN / AR). Seul ce dossier est publié.
- `docs/` : cahier des charges, maquette, plan Android, mise en ligne, références.
- `tests/` : `node --test tests/*.test.js` puis `node tests/parcours.js` (MariaDB locale, base finissant par `_test`, variables `NIBRAS_TEST_DSN` / `_USER` / `_PASS`).
- `dev/` : `node dev/generer.js` après toute modification de `dev/aide.json` ou de la version.

État : socle (lot 1). Élèves, emploi du temps, présences, notes, frais et espace parents : lots 2 à 6.
