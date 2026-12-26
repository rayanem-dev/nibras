<?php
declare(strict_types=1);

/**
 * Structure, élèves et responsables. Chaque requête filtre sur l'école de la session ($e) : aucune donnée d'une autre école n'est lisible ni reliable.
 */
final class Ecole
{
    /** Listes simples : champ => [type, obligatoire, argument]. « ref » = identifiant d'une ligne de la même école. */
    const LISTES = [
        'periodes' => ['annee_id' => ['ref', true, 'annees'], 'nom' => ['texte', true, 40], 'ordre' => ['entier', false, 20]],
        'types_eval' => ['nom' => ['texte', true, 40], 'poids' => ['entier', true, 10]],
        'disponibilites' => ['enseignant_id' => ['ref', true, 'enseignants'], 'jour' => ['choix', true, ['0', '1', '2', '3', '4', '5', '6']], 'debut' => ['heure', true], 'fin' => ['heure', true]],
        'annees' => ['libelle' => ['texte', true, 20], 'debut' => ['date', true], 'fin' => ['date', true], 'active' => ['oui', false]],
        'niveaux' => ['cycle' => ['choix', true, ['maternelle', 'primaire', 'moyen', 'secondaire']], 'nom' => ['texte', true, 40], 'ordre' => ['entier', false, 1000]],
        'salles' => ['nom' => ['texte', true, 40], 'capacite' => ['entier', false, 1000]],
        'matieres' => ['nom' => ['texte', true, 60], 'nom_ar' => ['texte', false, 60]],
        'enseignants' => ['nom' => ['texte', true, 120], 'telephone' => ['tel', false], 'email' => ['email', false], 'heures' => ['entier', false, 80], 'utilisateur_id' => ['compte', false, 'enseignant']],
        'classes' => ['annee_id' => ['ref', true, 'annees'], 'niveau_id' => ['ref', true, 'niveaux'], 'nom' => ['texte', true, 40], 'capacite' => ['entier', false, 100], 'salle_id' => ['ref', false, 'salles'], 'enseignant_id' => ['ref', false, 'enseignants']],
        'coefficients' => ['niveau_id' => ['ref', true, 'niveaux'], 'matiere_id' => ['ref', true, 'matieres'], 'coefficient' => ['entier', true, 20], 'heures' => ['entier', false, 40]],
        'affectations' => ['classe_id' => ['ref', true, 'classes'], 'matiere_id' => ['ref', true, 'matieres'], 'enseignant_id' => ['ref', true, 'enseignants']],
    ];
    const ELEVE = ['nom' => ['texte', true, 80], 'prenom' => ['texte', true, 80], 'nom_ar' => ['texte', false, 80], 'prenom_ar' => ['texte', false, 80], 'sexe' => ['choix', true, ['f', 'm']],
        'naissance' => ['date', true], 'regime' => ['choix', true, ['externe', 'demi_pensionnaire']], 'entree' => ['date', false], 'sortie' => ['date', false],
        'etat' => ['choix', true, ['preinscrit', 'inscrit', 'sorti', 'archive']], 'consigne' => ['texte', false, 500]];
    const IMPORT = ['nom', 'prenom', 'sexe', 'naissance', 'classe', 'nom_ar', 'prenom_ar', 'responsable', 'lien', 'telephone', 'email'];
    const IMPORT_MAX = 500;

    // ----- validation -----
    private static function valeur(int $e, string $champ, array $regle, $v)
    {
        [$type, $obligatoire] = $regle;
        $arg = $regle[2] ?? null;
        $v = trim((string)$v);
        if ($type === 'oui') return $v === '' || $v === '0' ? 0 : 1;
        if ($v === '') {
            if ($obligatoire) throw new Refus('champ_requis', 422);
            return null;
        }
        switch ($type) {
            case 'texte': return Comptes::texte($v, 1, $arg, 'champ');
            case 'date': return Comptes::date($v);
            case 'heure': return Temps::heure($v);
            case 'email': return Comptes::email($v);
            case 'tel':
                if (!preg_match('/^\+?[0-9 .-]{6,20}$/', $v)) throw new Refus('telephone', 422);
                return $v;
            case 'choix':
                if (!in_array($v, $arg, true)) throw new Refus('champ', 422);
                return $v;
            case 'entier':
                if (!ctype_digit($v) || (int)$v > $arg) throw new Refus('nombre', 422);
                return (int)$v;
            case 'ref':
                if (!ctype_digit($v) || !q("SELECT 1 FROM `$arg` WHERE id = ? AND ecole_id = ?", [$v, $e])->fetch()) throw new Refus('introuvable', 404);
                return (int)$v;
            case 'compte': // compte de la même école portant le bon rôle
                if (!ctype_digit($v) || !q('SELECT 1 FROM roles_utilisateur WHERE utilisateur_id = ? AND ecole_id = ? AND role = ?', [$v, $e, $arg])->fetch()) throw new Refus('introuvable', 404);
                return (int)$v;
        }
        throw new Refus('champ', 422);
    }

    private static function lire(int $e, array $regles, array $b): array
    {
        $d = [];
        foreach ($regles as $champ => $r) $d[$champ] = self::valeur($e, $champ, $r, $b[$champ] ?? '');
        return $d;
    }

    /** Insère ou modifie une ligne de l'école ; renvoie son identifiant. $table vient toujours d'une liste fixe. */
    private static function ecrire(string $table, int $e, int $id, array $d): int
    {
        try {
            if ($id) {
                if (!q("SELECT 1 FROM `$table` WHERE id = ? AND ecole_id = ?", [$id, $e])->fetch()) throw new Refus('introuvable', 404);
                q("UPDATE `$table` SET " . implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($d))) . ' WHERE id = ? AND ecole_id = ?', [...array_values($d), $id, $e]);
                return $id;
            }
            $d = ['ecole_id' => $e] + $d;
            q("INSERT INTO `$table` (`" . implode('`,`', array_keys($d)) . '`) VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
            return (int)db()->lastInsertId();
        } catch (PDOException $x) {
            if (($x->errorInfo[1] ?? 0) === 1062) throw new Refus('doublon', 409); // clé unique seulement
            throw $x;
        }
    }

    // ----- listes -----
    public static function lister(int $e, string $liste): array
    {
        if (!isset(self::LISTES[$liste])) throw new Refus('action', 404);
        $ordre = ['annees' => 'debut DESC', 'niveaux' => 'ordre, nom', 'coefficients' => 'niveau_id, matiere_id', 'affectations' => 'classe_id, matiere_id', 'disponibilites' => 'enseignant_id, jour, debut', 'periodes' => 'annee_id, ordre', 'types_eval' => 'id'][$liste] ?? 'nom';
        return q("SELECT * FROM `$liste` WHERE ecole_id = ? ORDER BY $ordre", [$e])->fetchAll();
    }

    public static function enregistrer(int $e, string $liste, array $b): int
    {
        if (!isset(self::LISTES[$liste])) throw new Refus('action', 404);
        $d = self::lire($e, self::LISTES[$liste], $b);
        if ($liste === 'annees' && $d['fin'] <= $d['debut']) throw new Refus('date', 422);
        if ($liste === 'niveaux' || $liste === 'periodes') $d['ordre'] ??= 0;
        if ($liste === 'types_eval' && !$d['poids']) throw new Refus('nombre', 422);
        if ($liste === 'disponibilites' && $d['fin'] <= $d['debut']) throw new Refus('heure', 422);
        $id = self::ecrire($liste, $e, (int)($b['id'] ?? 0), $d);
        if ($liste === 'annees' && $d['active']) q('UPDATE annees SET active = 0 WHERE ecole_id = ? AND id <> ?', [$e, $id]); // une seule année active
        return $id;
    }

    public static function supprimer(int $e, string $liste, int $id): void
    {
        if (!isset(self::LISTES[$liste])) throw new Refus('action', 404);
        try {
            if (!q("DELETE FROM `$liste` WHERE id = ? AND ecole_id = ?", [$id, $e])->rowCount()) throw new Refus('introuvable', 404);
        } catch (PDOException $x) {
            if ($x->getCode() === '23000') throw new Refus('utilise', 409);
            throw $x;
        }
    }

    public static function anneeActive(int $e): ?int
    {
        $id = q('SELECT id FROM annees WHERE ecole_id = ? AND active = 1', [$e])->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    // ----- qui voit quels élèves -----
    /** « tout » (direction, secrétariat), « gestion » (comptable), « classes » (enseignant), « enfants » (parent). */
    public static function portee(array $u): string
    {
        if (array_intersect($u['roles'], ['direction', 'secretariat'])) return 'tout';
        if (in_array('comptable', $u['roles'], true)) return 'gestion';
        return in_array('enseignant', $u['roles'], true) ? 'classes' : 'enfants';
    }

    /** Condition SQL limitant les élèves visibles par cet utilisateur (alias « x »). Un compte à deux rôles voit la réunion des deux. */
    private static function visibles(array $u): array
    {
        if (in_array(self::portee($u), ['tout', 'gestion'], true)) return ['1 = 1', []];
        $ou = [];
        $p = [];
        if (in_array('enseignant', $u['roles'], true)) {
            $ou[] = 'x.id IN (SELECT i.eleve_id FROM inscriptions i JOIN classes c ON c.id = i.classe_id JOIN annees a ON a.id = i.annee_id AND a.active = 1
                JOIN enseignants n ON n.ecole_id = i.ecole_id AND n.utilisateur_id = ? WHERE c.enseignant_id = n.id OR c.id IN (SELECT classe_id FROM affectations WHERE enseignant_id = n.id))';
            $p[] = $u['id'];
        }
        if (in_array('parent', $u['roles'], true)) {
            $ou[] = 'x.id IN (SELECT er.eleve_id FROM eleve_responsable er JOIN responsables r ON r.id = er.responsable_id WHERE r.utilisateur_id = ?)';
            $p[] = $u['id'];
        }
        return [$ou ? '(' . implode(' OR ', $ou) . ')' : '1 = 0', $p];
    }

    private static function estSonEnfant(array $u, int $eleve): bool
    {
        return in_array('parent', $u['roles'], true)
            && (bool)q('SELECT 1 FROM eleve_responsable er JOIN responsables r ON r.id = er.responsable_id WHERE er.eleve_id = ? AND er.ecole_id = ? AND r.utilisateur_id = ?', [$eleve, $u['ecole_id'], $u['id']])->fetch();
    }

    public static function eleves(array $u): array
    {
        [$ou, $p] = self::visibles($u);
        $annee = self::anneeActive($u['ecole_id']) ?? 0;
        $l = q("SELECT x.id, x.matricule, x.nom, x.prenom, x.nom_ar, x.prenom_ar, x.etat, c.id AS classe_id, c.nom AS classe
            FROM eleves x LEFT JOIN inscriptions i ON i.eleve_id = x.id AND i.annee_id = ? LEFT JOIN classes c ON c.id = i.classe_id
            WHERE x.ecole_id = ? AND $ou ORDER BY x.nom, x.prenom", [$annee, $u['ecole_id'], ...$p])->fetchAll();
        return $l;
    }

    /** Dossier d'un élève, réduit à ce que le rôle a le droit de voir. Toute consultation est inscrite au journal. */
    public static function dossier(array $u, int $id): array
    {
        $e = $u['ecole_id'];
        [$ou, $p] = self::visibles($u);
        $x = q("SELECT x.* FROM eleves x WHERE x.id = ? AND x.ecole_id = ? AND $ou", [$id, $e, ...$p])->fetch();
        if (!$x) throw new Refus('introuvable', 404);
        unset($x['ecole_id']);
        $portee = self::portee($u);
        $complet = $portee === 'tout' || self::estSonEnfant($u, $id);
        $i = q('SELECT i.classe_id, c.nom FROM inscriptions i JOIN classes c ON c.id = i.classe_id WHERE i.eleve_id = ? AND i.annee_id = ?', [$id, self::anneeActive($e) ?? 0])->fetch();
        $resp = q('SELECT r.id, r.nom, r.telephone, r.email, r.utilisateur_id, er.lien, er.recuperation, er.payeur FROM eleve_responsable er JOIN responsables r ON r.id = er.responsable_id WHERE er.eleve_id = ? AND er.ecole_id = ? ORDER BY r.nom', [$id, $e])->fetchAll();
        if (!$complet) {
            $garder = $portee === 'gestion' ? ['id', 'matricule', 'nom', 'prenom', 'nom_ar', 'prenom_ar', 'etat'] : ['id', 'matricule', 'nom', 'prenom', 'nom_ar', 'prenom_ar', 'etat', 'consigne'];
            $x = array_intersect_key($x, array_flip($garder));
            $resp = $portee === 'gestion' ? array_map(fn($r) => array_intersect_key($r, array_flip(['nom', 'telephone', 'email', 'lien', 'payeur'])), $resp) : [];
        }
        journal($e, $u['id'], 'dossier_vu', 'eleve:' . $id);
        return ['eleve' => $x + ['classe_id' => $i['classe_id'] ?? null, 'classe' => $i['nom'] ?? null], 'responsables' => $resp, 'absences' => $complet ? Temps::absencesEleve($e, $id) : []];
    }

    private static function matricule(int $e): string
    {
        $an = date('Y');
        $n = (int)q("SELECT MAX(CAST(SUBSTRING(matricule, 6) AS UNSIGNED)) FROM eleves WHERE ecole_id = ? AND matricule LIKE ? FOR UPDATE", [$e, "$an-%"])->fetchColumn();
        return sprintf('%s-%04d', $an, $n + 1);
    }

    private static function inscrire(int $e, int $eleve, ?int $classe): void
    {
        $annee = self::anneeActive($e);
        if ($classe === null) {
            if ($annee) q('DELETE FROM inscriptions WHERE eleve_id = ? AND annee_id = ? AND ecole_id = ?', [$eleve, $annee, $e]);
            return;
        }
        $c = q('SELECT annee_id, capacite FROM classes WHERE id = ? AND ecole_id = ? FOR UPDATE', [$classe, $e])->fetch();
        if (!$c || (int)$c['annee_id'] !== $annee) throw new Refus('classe_annee', 409);
        if ($c['capacite'] && (int)q('SELECT COUNT(*) FROM inscriptions WHERE classe_id = ? AND eleve_id <> ?', [$classe, $eleve])->fetchColumn() >= (int)$c['capacite']) throw new Refus('classe_pleine', 409);
        q('INSERT INTO inscriptions (ecole_id, eleve_id, annee_id, classe_id) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE classe_id = VALUES(classe_id)', [$e, $eleve, $annee, $classe]);
    }

    /** Exécute dans une transaction (ou dans celle déjà ouverte). */
    private static function transaction(callable $f)
    {
        if (db()->inTransaction()) return $f();
        db()->beginTransaction();
        try {
            $r = $f();
            db()->commit();
            return $r;
        } catch (Throwable $x) {
            db()->rollBack();
            throw $x;
        }
    }

    public static function enregistrerEleve(int $e, array $b): int
    {
        $d = self::lire($e, self::ELEVE, $b);
        if ($d['naissance'] > date('Y-m-d')) throw new Refus('date', 422);
        $classe = ($b['classe_id'] ?? '') === '' ? null : self::valeur($e, 'classe_id', ['ref', false, 'classes'], $b['classe_id']);
        return self::transaction(function () use ($e, $b, $d, $classe) {
            $id = (int)($b['id'] ?? 0);
            if (!$id) $d['matricule'] = self::matricule($e);
            $id = self::ecrire('eleves', $e, $id, $d);
            self::inscrire($e, $id, $classe);
            return $id;
        });
    }

    /** Ajoute ou modifie un responsable d'un élève (4 au plus). Le compte parent ne peut être relié que par la direction. */
    public static function enregistrerResponsable(array $u, int $eleve, array $b): void
    {
        $e = $u['ecole_id'];
        if (!q('SELECT 1 FROM eleves WHERE id = ? AND ecole_id = ?', [$eleve, $e])->fetch()) throw new Refus('introuvable', 404);
        $d = self::lire($e, ['nom' => ['texte', true, 120], 'telephone' => ['tel', false], 'email' => ['email', false]], $b);
        $lien = self::valeur($e, 'lien', ['choix', true, ['mere', 'pere', 'tuteur', 'autre']], $b['lien'] ?? '');
        if (in_array('direction', $u['roles'], true)) $d['utilisateur_id'] = self::valeur($e, 'utilisateur_id', ['compte', false, 'parent'], $b['utilisateur_id'] ?? '');
        self::transaction(function () use ($e, $eleve, $b, $d, $lien) {
            $rid = (int)($b['id'] ?? 0);
            // Un compte parent déjà relié désigne la même personne (fratrie) : on la réutilise.
            if (!$rid && !empty($d['utilisateur_id'])) $rid = (int)q('SELECT id FROM responsables WHERE ecole_id = ? AND utilisateur_id = ?', [$e, $d['utilisateur_id']])->fetchColumn();
            if ($rid && !(int)($b['id'] ?? 0)) $d = [];
            elseif ($rid && !q('SELECT 1 FROM eleve_responsable WHERE eleve_id = ? AND responsable_id = ? AND ecole_id = ?', [$eleve, $rid, $e])->fetch()) throw new Refus('introuvable', 404);
            if ($d) $rid = self::ecrire('responsables', $e, $rid, $d);
            if ((int)q('SELECT COUNT(*) FROM eleve_responsable WHERE eleve_id = ? AND responsable_id <> ?', [$eleve, $rid])->fetchColumn() >= 4) throw new Refus('trop_responsables', 409);
            q('INSERT INTO eleve_responsable (ecole_id, eleve_id, responsable_id, lien, recuperation, payeur) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE lien = VALUES(lien), recuperation = VALUES(recuperation), payeur = VALUES(payeur)',
                [$e, $eleve, $rid, $lien, (int)!empty($b['recuperation']), (int)!empty($b['payeur'])]);
        });
    }

    private static function retirerSiSansEnfant(int $e): void
    {
        q('DELETE FROM responsables WHERE ecole_id = ? AND id NOT IN (SELECT responsable_id FROM eleve_responsable WHERE ecole_id = ?)', [$e, $e]);
    }

    public static function retirerResponsable(int $e, int $eleve, int $rid): void
    {
        if (!q('DELETE FROM eleve_responsable WHERE eleve_id = ? AND responsable_id = ? AND ecole_id = ?', [$eleve, $rid, $e])->rowCount()) throw new Refus('introuvable', 404);
        self::retirerSiSansEnfant($e);
    }

    /** Suppression à la demande de l'établissement : matricule retapé, sauvegarde faite juste avant, trace conservée. */
    public static function supprimerEleve(int $e, int $id, string $confirme, string $code, string $par): void
    {
        $m = q('SELECT matricule FROM eleves WHERE id = ? AND ecole_id = ?', [$id, $e])->fetchColumn();
        if ($m === false) throw new Refus('introuvable', 404);
        if (trim($confirme) !== $m) throw new Refus('confirmation', 422);
        Sauvegardes::creer($code, 'manuelle', $par);
        Frais::anonymiser($e, $id);
        q('DELETE FROM eleves WHERE id = ? AND ecole_id = ?', [$id, $e]);
        self::retirerSiSansEnfant($e);
    }

    /** Export complet : un élève, ou toute l'école (sans mot de passe). */
    public static function exporter(int $e, ?int $eleve = null): array
    {
        $tables = array_values(array_diff(AdaptateurNibras::TABLES, ['utilisateurs', 'roles_utilisateur', 'cartes']));
        if ($eleve !== null) {
            $x = q('SELECT * FROM eleves WHERE id = ? AND ecole_id = ?', [$eleve, $e])->fetch();
            if (!$x) throw new Refus('introuvable', 404);
            return ['eleve' => $x,
                'inscriptions' => q('SELECT a.libelle AS annee, c.nom AS classe FROM inscriptions i JOIN annees a ON a.id = i.annee_id JOIN classes c ON c.id = i.classe_id WHERE i.eleve_id = ? AND i.ecole_id = ?', [$eleve, $e])->fetchAll(),
                'responsables' => q('SELECT r.nom, r.telephone, r.email, er.lien, er.recuperation, er.payeur FROM eleve_responsable er JOIN responsables r ON r.id = er.responsable_id WHERE er.eleve_id = ? AND er.ecole_id = ?', [$eleve, $e])->fetchAll(),
                'absences' => Temps::absencesEleve($e, $eleve),
                'echeances' => q('SELECT libelle, date_due, montant, remise, motif FROM echeances WHERE eleve_id = ? AND ecole_id = ?', [$eleve, $e])->fetchAll(),
                'recus' => q('SELECT exercice, numero, montant, mode, jour_date, annule_le FROM reglements WHERE eleve_id = ? AND ecole_id = ?', [$eleve, $e])->fetchAll(),
                'bulletins' => array_map(fn($x) => json_decode($x, true), q('SELECT donnees FROM bulletins WHERE eleve_id = ? AND ecole_id = ?', [$eleve, $e])->fetchAll(PDO::FETCH_COLUMN))];
        }
        $d = ['comptes' => q('SELECT id, identifiant, nom, email, actif FROM utilisateurs WHERE ecole_id = ?', [$e])->fetchAll()];
        foreach ($tables as $t) $d[$t] = q("SELECT * FROM `$t` WHERE ecole_id = ?", [$e])->fetchAll();
        return $d;
    }

    /**
     * Import CSV (séparateur ; ou ,). $appliquer = false : aperçu et rapport d'erreurs, rien n'est écrit.
     * Tout ou rien : une seule ligne en erreur et rien n'est enregistré.
     */
    public static function importer(array $u, string $csv, bool $appliquer): array
    {
        $e = $u['ecole_id'];
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (!mb_check_encoding($csv, 'UTF-8')) throw new Refus('encodage', 422);
        $lignes = array_values(array_filter(preg_split('/\r\n|\r|\n/', $csv), fn($l) => trim($l, " ;,\t") !== ''));
        if (count($lignes) < 2) throw new Refus('import_vide', 422);
        if (count($lignes) - 1 > self::IMPORT_MAX) throw new Refus('import_trop', 422);
        $sep = substr_count($lignes[0], ';') >= substr_count($lignes[0], ',') ? ';' : ',';
        $entetes = array_map(fn($x) => strtolower(trim($x)), str_getcsv($lignes[0], $sep, '"', ''));
        if (array_diff(['nom', 'prenom', 'sexe', 'naissance'], $entetes) || array_diff($entetes, self::IMPORT)) throw new Refus('import_colonnes', 422);
        $classes = [];
        foreach (q('SELECT id, nom FROM classes WHERE ecole_id = ? AND annee_id = ?', [$e, self::anneeActive($e) ?? 0]) as $c) $classes[mb_strtolower($c['nom'])] = $c['id'];
        $erreurs = [];
        $apercu = [];
        db()->beginTransaction();
        try {
            foreach (array_slice($lignes, 1) as $n => $ligne) {
                $v = str_getcsv($ligne, $sep, '"', '');
                $l = [];
                foreach ($entetes as $i => $k) $l[$k] = trim((string)($v[$i] ?? ''));
                $apercu[] = [$l['nom'] ?? '', $l['prenom'] ?? '', $l['classe'] ?? ''];
                db()->exec('SAVEPOINT ligne');
                try {
                    $l['sexe'] = strtolower($l['sexe'] ?? '');
                    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $l['naissance'] ?? '', $m)) $l['naissance'] = "$m[3]-$m[2]-$m[1]";
                    $classe = '';
                    if (($l['classe'] ?? '') !== '') {
                        $classe = $classes[mb_strtolower($l['classe'])] ?? null;
                        if ($classe === null) throw new Refus('classe_inconnue', 422);
                    }
                    if (q('SELECT 1 FROM eleves WHERE ecole_id = ? AND nom = ? AND prenom = ? AND naissance = ?', [$e, $l['nom'] ?? '', $l['prenom'] ?? '', Comptes::date($l['naissance'] ?? '')])->fetch()) throw new Refus('doublon', 409);
                    $id = self::enregistrerEleve($e, ['classe_id' => (string)$classe, 'regime' => 'externe', 'etat' => 'inscrit', 'entree' => date('Y-m-d')] + $l);
                    if (($l['responsable'] ?? '') !== '') {
                        self::enregistrerResponsable(['ecole_id' => $e, 'roles' => []], $id, ['nom' => $l['responsable'], 'lien' => ($l['lien'] ?? '') ?: 'tuteur', 'telephone' => $l['telephone'] ?? '', 'email' => $l['email'] ?? '', 'recuperation' => 1]);
                    }
                } catch (Refus $x) {
                    db()->exec('ROLLBACK TO SAVEPOINT ligne');
                    $erreurs[] = ['ligne' => $n + 2, 'err' => $x->errCode];
                }
            }
            if ($appliquer && !$erreurs) db()->commit();
            else db()->rollBack();
        } catch (Throwable $x) {
            db()->rollBack();
            throw $x;
        }
        return ['total' => count($apercu), 'apercu' => array_slice($apercu, 0, 20), 'erreurs' => array_slice($erreurs, 0, 50), 'applique' => $appliquer && !$erreurs];
    }

    public static function chiffres(int $e): array
    {
        $annee = self::anneeActive($e) ?? 0;
        return ['eleves' => (int)q("SELECT COUNT(*) FROM eleves WHERE ecole_id = ? AND etat = 'inscrit'", [$e])->fetchColumn(),
            'enseignants' => (int)q('SELECT COUNT(*) FROM enseignants WHERE ecole_id = ?', [$e])->fetchColumn(),
            'classes' => q('SELECT c.nom, c.capacite, COUNT(i.eleve_id) AS effectif FROM classes c LEFT JOIN inscriptions i ON i.classe_id = c.id WHERE c.ecole_id = ? AND c.annee_id = ? GROUP BY c.id, c.nom, c.capacite ORDER BY c.nom', [$e, $annee])->fetchAll()];
    }
}
