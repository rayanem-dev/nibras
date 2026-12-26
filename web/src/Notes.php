<?php
declare(strict_types=1);

/** Notes et bulletins. Les calculs sont dans « calculer », sans base, et testés à part. */
final class Notes
{
    const REGLAGES = ['bareme_maternelle' => 0, 'bareme_primaire' => 10, 'bareme_moyen' => 20, 'bareme_secondaire' => 20,
        'non_justifiee' => 'exclue', 'rang' => 0, 'felicitations' => 80, 'tableau' => 70, 'encouragements' => 60];
    const PERIODES = ['Trimestre 1', 'Trimestre 2', 'Trimestre 3'];
    const TYPES = ['Contrôle continu' => 1, 'Devoir' => 1, 'Composition' => 2];

    /**
     * Moyenne de matière = Σ(note × poids) / Σ poids des évaluations notées ; moyenne générale = Σ(moyenne × coefficient) / Σ coefficients des matières notées.
     * Absent justifié : évaluation exclue. Absent non justifié : exclue, ou zéro selon le réglage. Note vide : ignorée. Aucun arrondi ici.
     *
     * @param array $coefficients matière => coefficient
     * @param array $evaluations  [['id'=>, 'matiere_id'=>, 'poids'=>], …]
     * @param array $notes        évaluation => ['note'=>?, 'absent'=>]
     */
    public static function calculer(array $coefficients, array $evaluations, array $notes, string $nonJustifiee): array
    {
        $somme = $poids = [];
        foreach ($evaluations as $ev) {
            $n = $notes[$ev['id']] ?? null;
            if (!$n) continue;
            if ($n['absent'] === 'justifie') continue;
            if ($n['absent'] === 'non_justifie') {
                if ($nonJustifiee !== 'zero') continue;
                $v = 0.0;
            } elseif ($n['note'] === null) continue;
            else $v = (float)$n['note'];
            $m = (int)$ev['matiere_id'];
            $somme[$m] = ($somme[$m] ?? 0) + $v * $ev['poids'];
            $poids[$m] = ($poids[$m] ?? 0) + $ev['poids'];
        }
        $moyennes = [];
        $total = $coefs = 0;
        foreach ($coefficients as $m => $c) {
            $moyennes[$m] = empty($poids[$m]) ? null : $somme[$m] / $poids[$m];
            if ($moyennes[$m] !== null) { $total += $moyennes[$m] * $c; $coefs += $c; }
        }
        return ['matieres' => $moyennes, 'generale' => $coefs ? $total / $coefs : null];
    }

    public static function reglages(int $e): array
    {
        $l = q('SELECT * FROM reglages_notes WHERE ecole_id = ?', [$e])->fetch();
        $r = [];
        foreach (self::REGLAGES as $k => $v) $r[$k] = is_int($v) ? (int)($l[$k] ?? $v) : (string)($l[$k] ?? $v);
        return $r;
    }

    public static function regler(int $e, array $b): void
    {
        $v = [$e];
        foreach (self::REGLAGES as $k => $defaut) {
            if ($k === 'non_justifiee') { $v[] = ($b[$k] ?? '') === 'zero' ? 'zero' : 'exclue'; continue; }
            if ($k === 'rang') { $v[] = (int)!empty($b[$k]); continue; }
            $x = trim((string)($b[$k] ?? $defaut));
            if (!ctype_digit($x) || (int)$x > 100) throw new Refus('nombre', 422);
            $v[] = (int)$x;
        }
        q('REPLACE INTO reglages_notes (ecole_id, ' . implode(', ', array_keys(self::REGLAGES)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')', $v);
    }

    /** Périodes et types proposés, créés la première fois ; l'école les change ensuite. */
    private static function amorcer(int $e, int $annee): void
    {
        if (!q('SELECT 1 FROM periodes WHERE ecole_id = ? AND annee_id = ?', [$e, $annee])->fetch()) {
            foreach (self::PERIODES as $i => $n) q('INSERT IGNORE INTO periodes (ecole_id, annee_id, nom, ordre) VALUES (?, ?, ?, ?)', [$e, $annee, $n, $i + 1]);
        }
        if (!q('SELECT 1 FROM types_eval WHERE ecole_id = ?', [$e])->fetch()) {
            foreach (self::TYPES as $n => $p) q('INSERT IGNORE INTO types_eval (ecole_id, nom, poids) VALUES (?, ?, ?)', [$e, $n, $p]);
        }
    }

    private static function fiche(array $u): int
    {
        return (int)q('SELECT id FROM enseignants WHERE ecole_id = ? AND utilisateur_id = ?', [$u['ecole_id'], $u['id']])->fetchColumn();
    }

    private static function direction(array $u): bool { return in_array('direction', $u['roles'], true); }
    private static function lecteur(array $u): bool { return (bool)array_intersect($u['roles'], ['direction', 'secretariat']); }

    private static function classe(int $e, int $id): array
    {
        $c = q('SELECT c.id, c.nom, c.niveau_id, c.annee_id, c.enseignant_id, v.cycle, a.libelle AS annee FROM classes c JOIN niveaux v ON v.id = c.niveau_id JOIN annees a ON a.id = c.annee_id WHERE c.id = ? AND c.ecole_id = ?', [$id, $e])->fetch();
        if (!$c) throw new Refus('introuvable', 404);
        return $c;
    }

    private static function periode(int $e, int $id, int $annee): array
    {
        $p = q('SELECT id, nom FROM periodes WHERE id = ? AND ecole_id = ? AND annee_id = ?', [$id, $e, $annee])->fetch();
        if (!$p) throw new Refus('introuvable', 404);
        return $p;
    }

    /** Matières d'une classe : celles du niveau (coefficients) et celles qui y sont enseignées. */
    private static function matieres(int $e, array $c): array
    {
        return q('SELECT m.id, m.nom, m.nom_ar, COALESCE(k.coefficient, 1) AS coefficient, f.enseignant_id
            FROM matieres m LEFT JOIN coefficients k ON k.matiere_id = m.id AND k.niveau_id = ? LEFT JOIN affectations f ON f.matiere_id = m.id AND f.classe_id = ?
            WHERE m.ecole_id = ? AND (k.id IS NOT NULL OR f.id IS NOT NULL) ORDER BY m.nom', [$c['niveau_id'], $c['id'], $e])->fetchAll();
    }

    private static function etat(int $e, int $classe, int $periode): array
    {
        $x = q('SELECT etat, publie_le FROM etats_notes WHERE ecole_id = ? AND classe_id = ? AND periode_id = ?', [$e, $classe, $periode])->fetch();
        return $x ?: ['etat' => 'saisie', 'publie_le' => null];
    }

    /** Peut-il saisir dans cette matière ? Enseignant : ses matières, tant que la saisie est ouverte. Direction : toujours (tracé). */
    private static function peutSaisir(array $u, array $c, int $matiere, int $periode): bool
    {
        if (self::direction($u)) return true;
        $f = self::fiche($u);
        return in_array('enseignant', $u['roles'], true) && $f
            && self::etat($u['ecole_id'], (int)$c['id'], $periode)['etat'] === 'saisie'
            && (bool)q('SELECT 1 FROM affectations WHERE ecole_id = ? AND classe_id = ? AND matiere_id = ? AND enseignant_id = ?', [$u['ecole_id'], $c['id'], $matiere, $f])->fetch();
    }

    /** Classes et matières que cet utilisateur consulte (bureau : tout ; enseignant : les siennes). */
    public static function contexte(array $u): array
    {
        $e = $u['ecole_id'];
        if (!self::lecteur($u) && !in_array('enseignant', $u['roles'], true)) throw new Refus('interdit', 403);
        $annee = Ecole::anneeActive($e);
        if ($annee) self::amorcer($e, $annee);
        $fiche = self::fiche($u);
        $classes = [];
        foreach (q('SELECT id FROM classes WHERE ecole_id = ? AND annee_id = ? ORDER BY nom', [$e, $annee ?? 0])->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $c = self::classe($e, (int)$id);
            $principal = $fiche && (int)$c['enseignant_id'] === $fiche;
            $m = self::matieres($e, $c);
            if (!self::lecteur($u)) $m = array_values(array_filter($m, fn($x) => $fiche && (int)$x['enseignant_id'] === $fiche));
            if (!self::lecteur($u) && !$m && !$principal) continue;
            $classes[] = ['id' => (int)$c['id'], 'nom' => $c['nom'], 'principal' => $principal, 'bareme' => self::reglages($e)['bareme_' . $c['cycle']], 'matieres' => $m];
        }
        return ['classes' => $classes, 'periodes' => q('SELECT id, nom, ordre, annee_id FROM periodes WHERE ecole_id = ? AND annee_id = ? ORDER BY ordre, id', [$e, $annee ?? 0])->fetchAll(),
            'types' => q('SELECT id, nom, poids FROM types_eval WHERE ecole_id = ? ORDER BY id', [$e])->fetchAll(), 'reglages' => self::reglages($e)];
    }

    /** La classe demandée, seulement si elle est dans le contexte de l'utilisateur. */
    private static function acces(array $u, int $classe): array
    {
        foreach (self::contexte($u)['classes'] as $x) if ($x['id'] === $classe) return [self::classe($u['ecole_id'], $classe), $x];
        throw new Refus('introuvable', 404);
    }

    public static function vueClasse(array $u, array $b): array
    {
        $e = $u['ecole_id'];
        [$c, $x] = self::acces($u, (int)($b['classe_id'] ?? 0));
        $p = self::periode($e, (int)($b['periode_id'] ?? 0), (int)$c['annee_id']);
        $ids = array_map(fn($m) => (int)$m['id'], $x['matieres']);
        $evals = array_values(array_filter(q('SELECT v.id, v.matiere_id, v.type_id, v.titre, v.jour_date AS date, t.nom AS type, t.poids,
                (SELECT COUNT(*) FROM notes n WHERE n.evaluation_id = v.id AND (n.note IS NOT NULL OR n.absent <> \'non\')) AS saisies
            FROM evaluations v JOIN types_eval t ON t.id = v.type_id WHERE v.ecole_id = ? AND v.classe_id = ? AND v.periode_id = ? ORDER BY v.jour_date, v.id', [$e, $c['id'], $p['id']])->fetchAll(),
            fn($v) => in_array((int)$v['matiere_id'], $ids, true)));
        $r = self::etat($e, (int)$c['id'], (int)$p['id']) + ['evaluations' => $evals, 'moyennes' => []];
        if (self::lecteur($u)) {
            foreach (self::resultats($e, $c, $p) as $eleve => $res) $r['moyennes'][] = ['eleve_id' => $eleve, 'nom' => $res['eleve']['nom'], 'prenom' => $res['eleve']['prenom'], 'nom_ar' => $res['eleve']['nom_ar'], 'prenom_ar' => $res['eleve']['prenom_ar'], 'generale' => $res['generale']];
        }
        return $r;
    }

    public static function enregistrerEvaluation(array $u, array $b): int
    {
        $e = $u['ecole_id'];
        $id = (int)($b['id'] ?? 0);
        $avant = $id ? self::evaluationLue($u, $id) : null;
        [$c, $x] = self::acces($u, (int)($avant['classe_id'] ?? $b['classe_id'] ?? 0));
        if (!$x['bareme']) throw new Refus('sans_note', 409);
        $p = self::periode($e, (int)($avant['periode_id'] ?? $b['periode_id'] ?? 0), (int)$c['annee_id']);
        $m = (int)($avant['matiere_id'] ?? $b['matiere_id'] ?? 0);
        if (!in_array($m, array_map(fn($y) => (int)$y['id'], $x['matieres']), true)) throw new Refus('introuvable', 404);
        if (!self::peutSaisir($u, $c, $m, (int)$p['id'])) throw new Refus('notes_closes', 403);
        $type = (int)($b['type_id'] ?? 0);
        if (!q('SELECT 1 FROM types_eval WHERE id = ? AND ecole_id = ?', [$type, $e])->fetch()) throw new Refus('introuvable', 404);
        $titre = trim((string)($b['titre'] ?? ''));
        if (mb_strlen($titre) > 80) throw new Refus('champ', 422);
        $date = Comptes::date((string)($b['date'] ?? ''));
        if ($id) q('UPDATE evaluations SET type_id = ?, titre = ?, jour_date = ? WHERE id = ? AND ecole_id = ?', [$type, $titre ?: null, $date, $id, $e]);
        else {
            q('INSERT INTO evaluations (ecole_id, classe_id, matiere_id, periode_id, type_id, titre, jour_date) VALUES (?, ?, ?, ?, ?, ?, ?)', [$e, $c['id'], $m, $p['id'], $type, $titre ?: null, $date]);
            $id = (int)db()->lastInsertId();
        }
        return $id;
    }

    private static function evaluationLue(array $u, int $id): array
    {
        $v = q('SELECT v.id, v.classe_id, v.matiere_id, v.periode_id, v.type_id, v.titre, v.jour_date AS date, t.nom AS type, m.nom AS matiere, m.nom_ar AS matiere_ar FROM evaluations v JOIN types_eval t ON t.id = v.type_id JOIN matieres m ON m.id = v.matiere_id WHERE v.id = ? AND v.ecole_id = ?', [$id, $u['ecole_id']])->fetch();
        if (!$v) throw new Refus('introuvable', 404);
        [, $x] = self::acces($u, (int)$v['classe_id']);
        if (!in_array((int)$v['matiere_id'], array_map(fn($y) => (int)$y['id'], $x['matieres']), true)) throw new Refus('introuvable', 404);
        return $v;
    }

    private static function elevesClasse(int $e, int $classe): array
    {
        return q("SELECT x.id, x.matricule, x.nom, x.prenom, x.nom_ar, x.prenom_ar FROM inscriptions i JOIN eleves x ON x.id = i.eleve_id AND x.etat = 'inscrit' WHERE i.classe_id = ? AND i.ecole_id = ? ORDER BY x.nom, x.prenom", [$classe, $e])->fetchAll();
    }

    public static function evaluation(array $u, int $id): array
    {
        $v = self::evaluationLue($u, $id);
        [$c, $x] = self::acces($u, (int)$v['classe_id']);
        $notes = [];
        foreach (q('SELECT eleve_id, note, absent FROM notes WHERE evaluation_id = ? AND ecole_id = ?', [$id, $u['ecole_id']]) as $n) $notes[$n['eleve_id']] = $n;
        $eleves = self::elevesClasse($u['ecole_id'], (int)$c['id']);
        foreach ($eleves as &$el) $el += ['note' => isset($notes[$el['id']]['note']) ? (float)$notes[$el['id']]['note'] : null, 'absent' => $notes[$el['id']]['absent'] ?? 'non'];
        return ['evaluation' => $v, 'classe' => $c['nom'], 'bareme' => $x['bareme'], 'eleves' => $eleves, 'modifiable' => self::peutSaisir($u, $c, (int)$v['matiere_id'], (int)$v['periode_id'])];
    }

    public static function saisir(array $u, array $b): void
    {
        $e = $u['ecole_id'];
        $id = (int)($b['id'] ?? 0);
        $f = self::evaluation($u, $id);
        if (!$f['modifiable']) throw new Refus('notes_closes', 403);
        $permis = array_map(fn($x) => (int)$x['id'], $f['eleves']);
        $lignes = [];
        foreach ((array)($b['notes'] ?? []) as $n) {
            $eleve = (int)($n['id'] ?? 0);
            if (!in_array($eleve, $permis, true)) throw new Refus('introuvable', 404);
            $absent = (string)($n['absent'] ?? 'non');
            if (!in_array($absent, ['non', 'justifie', 'non_justifie'], true)) throw new Refus('champ', 422);
            $v = str_replace(',', '.', trim((string)($n['note'] ?? '')));
            if ($v !== '' && (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $v) || (float)$v > $f['bareme'])) throw new Refus('note', 422);
            $lignes[$eleve] = [$absent === 'non' && $v !== '' ? $v : null, $absent];
        }
        db()->beginTransaction();
        try {
            foreach ($lignes as $eleve => [$v, $absent]) q('INSERT INTO notes (ecole_id, evaluation_id, eleve_id, note, absent) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE note = VALUES(note), absent = VALUES(absent)', [$e, $id, $eleve, $v, $absent]);
            db()->commit();
        } catch (Throwable $x) {
            db()->rollBack();
            throw $x;
        }
        $publie = self::etat($e, (int)$f['evaluation']['classe_id'], (int)$f['evaluation']['periode_id'])['etat'] === 'publie';
        journal($e, $u['id'], $publie ? 'note_corrigee' : 'notes', 'evaluation:' . $id);
    }

    public static function supprimerEvaluation(array $u, int $id): void
    {
        $v = self::evaluationLue($u, $id);
        [$c] = self::acces($u, (int)$v['classe_id']);
        if (!self::peutSaisir($u, $c, (int)$v['matiere_id'], (int)$v['periode_id']) || self::etat($u['ecole_id'], (int)$c['id'], (int)$v['periode_id'])['etat'] === 'publie') throw new Refus('notes_closes', 403);
        q('DELETE FROM evaluations WHERE id = ? AND ecole_id = ?', [$id, $u['ecole_id']]);
    }

    /** Appréciations d'une matière (0 : générale, réservée au professeur principal et à la direction). */
    public static function appreciations(array $u, array $b): array
    {
        $e = $u['ecole_id'];
        [$c, $x] = self::acces($u, (int)($b['classe_id'] ?? 0));
        $p = self::periode($e, (int)($b['periode_id'] ?? 0), (int)$c['annee_id']);
        $m = (int)($b['matiere_id'] ?? 0);
        if ($m && !in_array($m, array_map(fn($y) => (int)$y['id'], $x['matieres']), true)) throw new Refus('introuvable', 404);
        $modifiable = $m ? self::peutSaisir($u, $c, $m, (int)$p['id']) : self::direction($u) || ($x['principal'] && self::etat($e, (int)$c['id'], (int)$p['id'])['etat'] === 'saisie');
        if (!$m && !self::lecteur($u) && !$x['principal']) throw new Refus('interdit', 403);
        $textes = [];
        foreach (q('SELECT eleve_id, texte FROM appreciations WHERE ecole_id = ? AND periode_id = ? AND matiere_id = ?', [$e, $p['id'], $m]) as $a) $textes[$a['eleve_id']] = $a['texte'];
        $eleves = self::elevesClasse($e, (int)$c['id']);
        foreach ($eleves as &$el) $el['texte'] = $textes[$el['id']] ?? '';
        return ['classe' => $c['nom'], 'periode' => $p['nom'], 'eleves' => $eleves, 'modifiable' => $modifiable];
    }

    public static function enregistrerAppreciations(array $u, array $b): void
    {
        $e = $u['ecole_id'];
        $f = self::appreciations($u, $b);
        if (!$f['modifiable']) throw new Refus('notes_closes', 403);
        $permis = array_map(fn($x) => (int)$x['id'], $f['eleves']);
        $p = (int)$b['periode_id'];
        $m = (int)($b['matiere_id'] ?? 0);
        foreach ((array)($b['textes'] ?? []) as $t) {
            $eleve = (int)($t['id'] ?? 0);
            if (!in_array($eleve, $permis, true)) throw new Refus('introuvable', 404);
            $texte = trim((string)($t['texte'] ?? ''));
            if (mb_strlen($texte) > 300) throw new Refus('champ', 422);
            if ($texte === '') q('DELETE FROM appreciations WHERE ecole_id = ? AND eleve_id = ? AND periode_id = ? AND matiere_id = ?', [$e, $eleve, $p, $m]);
            else q('INSERT INTO appreciations (ecole_id, eleve_id, periode_id, matiere_id, texte) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE texte = VALUES(texte)', [$e, $eleve, $p, $m, $texte]);
        }
    }

    /** Résultats de toute une classe pour une période : de quoi faire les bulletins. */
    private static function resultats(int $e, array $c, array $p): array
    {
        $regle = self::reglages($e);
        $bareme = $regle['bareme_' . $c['cycle']];
        $matieres = self::matieres($e, $c);
        $coefs = [];
        foreach ($matieres as $m) $coefs[(int)$m['id']] = (int)$m['coefficient'];
        $evals = q('SELECT v.id, v.matiere_id, t.poids FROM evaluations v JOIN types_eval t ON t.id = v.type_id WHERE v.ecole_id = ? AND v.classe_id = ? AND v.periode_id = ?', [$e, $c['id'], $p['id']])->fetchAll();
        $notes = [];
        foreach (q('SELECT n.eleve_id, n.evaluation_id, n.note, n.absent FROM notes n JOIN evaluations v ON v.id = n.evaluation_id WHERE v.ecole_id = ? AND v.classe_id = ? AND v.periode_id = ?', [$e, $c['id'], $p['id']]) as $n) $notes[$n['eleve_id']][$n['evaluation_id']] = $n;
        $app = [];
        foreach (q('SELECT eleve_id, matiere_id, texte FROM appreciations WHERE ecole_id = ? AND periode_id = ?', [$e, $p['id']]) as $a) $app[$a['eleve_id']][$a['matiere_id']] = $a['texte'];
        $r = [];
        foreach (self::elevesClasse($e, (int)$c['id']) as $el) {
            $calc = self::calculer($coefs, $evals, $notes[$el['id']] ?? [], $regle['non_justifiee']);
            $lignes = [];
            foreach ($matieres as $m) {
                $moy = $bareme ? $calc['matieres'][(int)$m['id']] : null;
                $lignes[] = ['nom' => $m['nom'], 'nom_ar' => $m['nom_ar'], 'coefficient' => (int)$m['coefficient'], 'moyenne' => $moy === null ? null : round($moy, 2), 'appreciation' => $app[$el['id']][$m['id']] ?? ''];
            }
            $g = $bareme ? $calc['generale'] : null;
            $mention = null;
            if ($g !== null) foreach (['felicitations', 'tableau', 'encouragements'] as $k) if ($regle[$k] && round($g, 2) >= $bareme * $regle[$k] / 100) { $mention = $k; break; }
            $abs = q("SELECT COALESCE(SUM(p.etat = 'absent' AND p.justifie_le IS NOT NULL), 0) AS justifiees, COALESCE(SUM(p.etat = 'absent' AND p.justifie_le IS NULL), 0) AS non_justifiees, COALESCE(SUM(p.etat = 'retard'), 0) AS retards
                FROM presences p JOIN seances z ON z.id = p.seance_id WHERE p.ecole_id = ? AND p.eleve_id = ? AND z.classe_id = ?", [$e, $el['id'], $c['id']])->fetch();
            $r[(int)$el['id']] = ['eleve' => $el, 'classe' => $c['nom'], 'annee' => $c['annee'], 'periode' => $p['nom'], 'bareme' => $bareme, 'matieres' => $lignes, 'generale' => $g === null ? null : round($g, 2),
                'mention' => $mention, 'rang' => null, 'effectif' => null, 'appreciation' => $app[$el['id']][0] ?? '', 'absences' => array_map('intval', $abs)];
        }
        if ($regle['rang'] && $bareme) {
            $notes_ = array_filter(array_map(fn($x) => $x['generale'], $r), fn($x) => $x !== null);
            foreach ($notes_ as $id => $g) { $r[$id]['rang'] = 1 + count(array_filter($notes_, fn($x) => $x > $g)); $r[$id]['effectif'] = count($notes_); }
        }
        return $r;
    }

    /** Moyenne par classe et par matière d'une période, sans aucun nom d'élève. */
    public static function moyennes(int $e, int $periode): array
    {
        $annee = (int)q('SELECT annee_id FROM periodes WHERE id = ? AND ecole_id = ?', [$periode, $e])->fetchColumn();
        $l = [];
        foreach (q('SELECT id FROM classes WHERE ecole_id = ? AND annee_id = ? ORDER BY nom', [$e, $annee])->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $c = self::classe($e, (int)$id);
            $res = self::resultats($e, $c, self::periode($e, $periode, $annee));
            $moy = fn(array $v) => $v ? round(array_sum($v) / count($v), 2) : null;
            $matieres = [];
            foreach ($res as $r) foreach ($r['matieres'] as $m) if ($m['moyenne'] !== null) $matieres[$m['nom']][] = $m['moyenne'];
            if (!$matieres) continue;
            $l[] = ['classe_id' => (int)$c['id'], 'classe' => $c['nom'], 'bareme' => reset($res)['bareme'], 'generale' => $moy(array_filter(array_column($res, 'generale'), fn($x) => $x !== null)),
                'matieres' => array_map(fn($n, $v) => ['nom' => $n, 'moyenne' => $moy($v)], array_keys($matieres), array_values($matieres))];
        }
        return $l;
    }

    /** Direction : saisie (ouverte aux enseignants), validé (fermé), publié (visible des parents, bulletins figés). */
    public static function changerEtat(array $u, array $b): void
    {
        $e = $u['ecole_id'];
        $c = self::classe($e, (int)($b['classe_id'] ?? 0));
        $p = self::periode($e, (int)($b['periode_id'] ?? 0), (int)$c['annee_id']);
        $etat = (string)($b['etat'] ?? '');
        if (!in_array($etat, ['saisie', 'valide', 'publie'], true)) throw new Refus('champ', 422);
        $le = $etat === 'publie' ? date('Y-m-d H:i:s') : null;
        $propre = !db()->inTransaction();
        if ($propre) db()->beginTransaction();
        try {
            q('REPLACE INTO etats_notes (ecole_id, classe_id, periode_id, etat, publie_le) VALUES (?, ?, ?, ?, ?)', [$e, $c['id'], $p['id'], $etat, $le]);
            // Retirer la publication retire les bulletins de la vue des familles.
            q('DELETE FROM bulletins WHERE ecole_id = ? AND classe_id = ? AND periode_id = ?', [$e, $c['id'], $p['id']]);
            if ($le) {
                $ecole = q('SELECT nom FROM ecoles WHERE id = ?', [$e])->fetchColumn();
                foreach (self::resultats($e, $c, $p) as $eleve => $res) {
                    q('INSERT INTO bulletins (ecole_id, classe_id, periode_id, eleve_id, donnees, publie_le) VALUES (?, ?, ?, ?, ?, ?)',
                        [$e, $c['id'], $p['id'], $eleve, json_encode($res + ['ecole' => $ecole, 'date' => substr($le, 0, 10)], JSON_UNESCAPED_UNICODE), $le]);
                }
            }
            journal($e, $u['id'], 'notes_' . $etat, 'classe:' . $c['id'] . ' periode:' . $p['id']);
            if ($propre) db()->commit();
        } catch (Throwable $x) {
            if ($propre) db()->rollBack();
            throw $x;
        }
    }

    /** Bulletins publiés des élèves que cet utilisateur peut voir en tant que parent. */
    public static function bulletinsPublies(array $u): array
    {
        return q('SELECT b.eleve_id, b.periode_id, p.nom AS periode, b.publie_le, x.nom, x.prenom, x.nom_ar, x.prenom_ar FROM bulletins b JOIN periodes p ON p.id = b.periode_id JOIN eleves x ON x.id = b.eleve_id
            JOIN eleve_responsable er ON er.eleve_id = b.eleve_id JOIN responsables r ON r.id = er.responsable_id WHERE b.ecole_id = ? AND r.utilisateur_id = ? ORDER BY x.nom, x.prenom, p.ordre', [$u['ecole_id'], $u['id']])->fetchAll();
    }

    /** Bulletin d'un élève : direction et secrétariat (provisoire tant qu'il n'est pas publié), parent après publication. */
    public static function bulletin(array $u, int $eleve, int $periode): array
    {
        $e = $u['ecole_id'];
        $fige = q('SELECT donnees FROM bulletins WHERE ecole_id = ? AND eleve_id = ? AND periode_id = ?', [$e, $eleve, $periode])->fetchColumn();
        if (!self::lecteur($u)) {
            if (!in_array($eleve, array_map(fn($x) => (int)$x['eleve_id'], self::bulletinsPublies($u)), true) || $fige === false) throw new Refus('introuvable', 404);
        }
        journal($e, $u['id'], 'bulletin_vu', 'eleve:' . $eleve);
        if ($fige !== false) return ['bulletin' => json_decode($fige, true), 'publie' => true];
        $annee = q('SELECT annee_id FROM periodes WHERE id = ? AND ecole_id = ?', [$periode, $e])->fetchColumn();
        $classe = q('SELECT classe_id FROM inscriptions WHERE eleve_id = ? AND annee_id = ? AND ecole_id = ?', [$eleve, $annee ?: 0, $e])->fetchColumn();
        if (!$classe) throw new Refus('introuvable', 404);
        $c = self::classe($e, (int)$classe);
        $res = self::resultats($e, $c, self::periode($e, $periode, (int)$annee))[$eleve] ?? null;
        if (!$res) throw new Refus('introuvable', 404);
        return ['bulletin' => $res + ['ecole' => q('SELECT nom FROM ecoles WHERE id = ?', [$e])->fetchColumn(), 'date' => date('Y-m-d')], 'publie' => false];
    }
}
