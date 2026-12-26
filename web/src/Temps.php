<?php
declare(strict_types=1);

/** Emploi du temps, appel et absences. Comme dans Ecole, l'école ($e) vient toujours de la session. */
final class Temps
{
    const CYCLES = ['maternelle' => 'demi', 'primaire' => 'demi', 'moyen' => 'seance', 'secondaire' => 'seance'];
    const MIDI = 720;

    public static function reglages(int $e): array
    {
        $l = q('SELECT * FROM reglages WHERE ecole_id = ?', [$e])->fetch();
        $appel = [];
        foreach (self::CYCLES as $c => $defaut) $appel[$c] = $l["appel_$c"] ?? $defaut;
        // Par défaut : du dimanche au jeudi.
        return ['jours' => array_map('intval', explode(',', $l['jours'] ?? '0,1,2,3,4')), 'appel' => $appel];
    }

    public static function regler(int $e, array $b): void
    {
        $jours = array_values(array_unique(array_map('intval', array_filter((array)($b['jours'] ?? []), fn($j) => is_scalar($j) && preg_match('/^[0-6]$/', (string)$j)))));
        sort($jours);
        if (!$jours) throw new Refus('champ_requis', 422);
        $v = [$e, implode(',', $jours)];
        foreach (self::CYCLES as $c => $defaut) $v[] = ($b["appel_$c"] ?? $defaut) === 'seance' ? 'seance' : 'demi';
        q('REPLACE INTO reglages (ecole_id, jours, appel_maternelle, appel_primaire, appel_moyen, appel_secondaire) VALUES (?, ?, ?, ?, ?, ?)', $v);
    }

    /** « HH:MM » en minutes. */
    public static function heure(string $v): int
    {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $v, $m)) throw new Refus('heure', 422);
        return (int)$m[1] * 60 + (int)$m[2];
    }

    private static function fiche(array $u): int
    {
        return (int)q('SELECT id FROM enseignants WHERE ecole_id = ? AND utilisateur_id = ?', [$u['ecole_id'], $u['id']])->fetchColumn();
    }

    private static function creneaux(int $e): array
    {
        return q('SELECT k.id, k.jour, k.debut, k.fin, k.classe_id, c.nom AS classe, k.matiere_id, m.nom AS matiere, m.nom_ar AS matiere_ar, k.enseignant_id, n.nom AS enseignant, k.salle_id, s.nom AS salle
            FROM creneaux k JOIN classes c ON c.id = k.classe_id JOIN annees a ON a.id = c.annee_id AND a.active = 1 JOIN matieres m ON m.id = k.matiere_id JOIN enseignants n ON n.id = k.enseignant_id
            LEFT JOIN salles s ON s.id = k.salle_id WHERE k.ecole_id = ? ORDER BY k.jour, k.debut, c.nom', [$e])->fetchAll();
    }

    /** Grille hebdomadaire : bureau et enseignants voient tout, un parent les classes de ses enfants. */
    public static function grille(array $u): array
    {
        $e = $u['ecole_id'];
        $l = self::creneaux($e);
        if (!array_intersect($u['roles'], ['direction', 'secretariat', 'enseignant'])) {
            if (!in_array('parent', $u['roles'], true)) throw new Refus('interdit', 403);
            $siennes = array_filter(array_column(Ecole::eleves($u), 'classe_id'));
            $l = array_values(array_filter($l, fn($k) => in_array($k['classe_id'], $siennes)));
        }
        return ['creneaux' => $l, 'fiche' => self::fiche($u)] + self::reglages($e);
    }

    /**
     * Ajoute ou déplace un créneau. Refusé si la classe, l'enseignant ou la salle est déjà pris (brique agenda).
     * Renvoie des alertes simples (hors disponibilité, volume dépassé) qui n'empêchent pas l'enregistrement.
     */
    public static function enregistrerCreneau(int $e, array $b): array
    {
        $ref = function (string $champ, string $table, bool $requis = true) use ($e, $b): ?int {
            $v = trim((string)($b[$champ] ?? ''));
            if ($v === '') { if ($requis) throw new Refus('champ_requis', 422); return null; }
            if (!ctype_digit($v) || !q("SELECT 1 FROM `$table` WHERE id = ? AND ecole_id = ?", [$v, $e])->fetch()) throw new Refus('introuvable', 404);
            return (int)$v;
        };
        $d = ['classe_id' => $ref('classe_id', 'classes'), 'matiere_id' => $ref('matiere_id', 'matieres'), 'enseignant_id' => $ref('enseignant_id', 'enseignants'), 'salle_id' => $ref('salle_id', 'salles', false),
            'jour' => (int)($b['jour'] ?? -1), 'debut' => self::heure((string)($b['debut'] ?? '')), 'fin' => self::heure((string)($b['fin'] ?? ''))];
        if (!in_array($d['jour'], self::reglages($e)['jours'], true)) throw new Refus('jour', 422);
        if ($d['fin'] <= $d['debut']) throw new Refus('heure', 422);
        $id = (int)($b['id'] ?? 0);
        $propre = !db()->inTransaction(); // la démonstration est semée dans une transaction déjà ouverte
        if ($propre) db()->beginTransaction();
        try {
            q('SELECT id FROM ecoles WHERE id = ? FOR UPDATE', [$e]); // deux saisies simultanées passent l'une après l'autre
            if ($id && !q('SELECT 1 FROM creneaux WHERE id = ? AND ecole_id = ?', [$id, $e])->fetch()) throw new Refus('introuvable', 404);
            $annee = (int)q('SELECT annee_id FROM classes WHERE id = ?', [$d['classe_id']])->fetchColumn();
            if ($annee !== Ecole::anneeActive($e)) throw new Refus('classe_annee', 409);
            $autres = q('SELECT k.* FROM creneaux k JOIN classes c ON c.id = k.classe_id WHERE k.ecole_id = ? AND k.jour = ? AND c.annee_id = ? AND k.id <> ? FOR UPDATE', [$e, $d['jour'], $annee, $id])->fetchAll();
            foreach ($autres as $a) {
                if (!Creneaux::chevauche([[$d['debut'], $d['fin']]], [[(int)$a['debut'], (int)$a['fin']]])) continue;
                if ((int)$a['classe_id'] === $d['classe_id']) throw new Refus('conflit_classe', 409);
                if ((int)$a['enseignant_id'] === $d['enseignant_id']) throw new Refus('conflit_enseignant', 409);
                if ($d['salle_id'] && (int)$a['salle_id'] === $d['salle_id']) throw new Refus('conflit_salle', 409);
            }
            if ($id) q('UPDATE creneaux SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($d))) . ' WHERE id = ? AND ecole_id = ?', [...array_values($d), $id, $e]);
            else {
                q('INSERT INTO creneaux (ecole_id, ' . implode(', ', array_keys($d)) . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$e, ...array_values($d)]);
                $id = (int)db()->lastInsertId();
            }
            if ($propre) db()->commit();
        } catch (Throwable $x) {
            if ($propre) db()->rollBack();
            throw $x;
        }
        return ['id' => $id, 'alertes' => self::alertes($e, $d)];
    }

    private static function alertes(int $e, array $d): array
    {
        $a = [];
        $dispos = q('SELECT jour, debut, fin FROM disponibilites WHERE ecole_id = ? AND enseignant_id = ?', [$e, $d['enseignant_id']])->fetchAll();
        if ($dispos && !array_filter($dispos, fn($x) => (int)$x['jour'] === $d['jour'] && $x['debut'] <= $d['debut'] && $x['fin'] >= $d['fin'])) $a[] = 'disponibilite';
        $prevu = q('SELECT x.heures FROM coefficients x JOIN classes c ON c.niveau_id = x.niveau_id WHERE c.id = ? AND x.matiere_id = ? AND x.ecole_id = ?', [$d['classe_id'], $d['matiere_id'], $e])->fetchColumn();
        if ($prevu && (int)q('SELECT COALESCE(SUM(fin - debut), 0) FROM creneaux WHERE ecole_id = ? AND classe_id = ? AND matiere_id = ?', [$e, $d['classe_id'], $d['matiere_id']])->fetchColumn() > $prevu * 60) $a[] = 'volume_matiere';
        $max = q('SELECT heures FROM enseignants WHERE id = ? AND ecole_id = ?', [$d['enseignant_id'], $e])->fetchColumn();
        $pris = (int)q('SELECT COALESCE(SUM(k.fin - k.debut), 0) FROM creneaux k JOIN classes c ON c.id = k.classe_id JOIN annees y ON y.id = c.annee_id AND y.active = 1 WHERE k.ecole_id = ? AND k.enseignant_id = ?', [$e, $d['enseignant_id']])->fetchColumn();
        if ($max && $pris > $max * 60) $a[] = 'volume_enseignant';
        return $a;
    }

    public static function supprimerCreneau(int $e, int $id): void
    {
        if (!q('DELETE FROM creneaux WHERE id = ? AND ecole_id = ?', [$id, $e])->rowCount()) throw new Refus('introuvable', 404);
    }

    private static function bureau(array $u): bool { return (bool)array_intersect($u['roles'], ['direction', 'secretariat']); }

    private static function date(string $d): string
    {
        $d = Comptes::date($d);
        if ($d > date('Y-m-d')) throw new Refus('date', 422);
        return $d;
    }

    /** Appels d'un jour que cet utilisateur peut voir : tous pour le bureau, les siens pour un enseignant. */
    public static function seances(array $u, string $date): array
    {
        $e = $u['ecole_id'];
        $bureau = self::bureau($u);
        if (!$bureau && !in_array('enseignant', $u['roles'], true)) throw new Refus('interdit', 403);
        $fiche = self::fiche($u);
        $reglages = self::reglages($e);
        $jour = (int)date('w', strtotime($date));
        $faites = [];
        foreach (q('SELECT id, classe_id, cle, libelle, debut FROM seances WHERE ecole_id = ? AND jour_date = ?', [$e, $date]) as $s) $faites[$s['classe_id'] . '_' . $s['cle']] = $s;
        $duJour = [];
        if (in_array($jour, $reglages['jours'], true)) foreach (self::creneaux($e) as $k) if ((int)$k['jour'] === $jour) $duJour[$k['classe_id']][] = $k;
        $l = [];
        $classes = q('SELECT c.id, c.nom, c.enseignant_id, v.cycle FROM classes c JOIN niveaux v ON v.id = c.niveau_id JOIN annees a ON a.id = c.annee_id AND a.active = 1 WHERE c.ecole_id = ? ORDER BY v.ordre, c.nom', [$e])->fetchAll();
        foreach ($classes as $c) {
            if (!in_array($jour, $reglages['jours'], true)) break;
            $ajouter = function (string $cle, ?string $libelle, ?int $debut, ?int $fin, bool $sien) use (&$l, $c, $bureau, &$faites) {
                $k = $c['id'] . '_' . $cle;
                if ($bureau || $sien) $l[] = ['classe_id' => (int)$c['id'], 'classe' => $c['nom'], 'cle' => $cle, 'libelle' => $libelle, 'debut' => $debut, 'fin' => $fin, 'fait' => isset($faites[$k])];
                unset($faites[$k]);
            };
            $k = $duJour[$c['id']] ?? [];
            if ($reglages['appel'][$c['cycle']] === 'seance') {
                foreach ($k as $x) $ajouter('c' . $x['id'], $x['matiere'], (int)$x['debut'], (int)$x['fin'], $fiche && (int)$x['enseignant_id'] === $fiche);
            } else {
                foreach (['am', 'pm'] as $demi) {
                    $ici = array_filter($k, fn($x) => ((int)$x['debut'] < self::MIDI) === ($demi === 'am'));
                    if ($demi === 'pm' && !$ici) continue;
                    $ajouter($demi, null, null, null, $fiche && ((int)$c['enseignant_id'] === $fiche || in_array($fiche, array_map(fn($x) => (int)$x['enseignant_id'], $ici), true)));
                }
            }
        }
        // Appels déjà faits dont le créneau n'existe plus : le bureau garde l'accès.
        if ($bureau) foreach ($faites as $s) {
            $nom = q('SELECT nom FROM classes WHERE id = ? AND ecole_id = ?', [$s['classe_id'], $e])->fetchColumn();
            $l[] = ['classe_id' => (int)$s['classe_id'], 'classe' => $nom, 'cle' => $s['cle'], 'libelle' => $s['libelle'], 'debut' => $s['debut'] === null ? null : (int)$s['debut'], 'fin' => null, 'fait' => true];
        }
        usort($l, fn($a, $b) => [$a['debut'] ?? ($a['cle'] === 'pm' ? self::MIDI : 0), $a['classe']] <=> [$b['debut'] ?? ($b['cle'] === 'pm' ? self::MIDI : 0), $b['classe']]);
        return $l;
    }

    /** L'appel demandé, seulement s'il figure dans les appels de cet utilisateur ce jour-là. */
    private static function seance(array $u, array $b): array
    {
        $date = self::date((string)($b['date'] ?? ''));
        foreach (self::seances($u, $date) as $s) {
            if ($s['classe_id'] === (int)($b['classe_id'] ?? 0) && $s['cle'] === (string)($b['cle'] ?? '')) {
                // Un enseignant corrige le jour même ; ensuite, direction ou secrétariat.
                return $s + ['date' => $date, 'modifiable' => self::bureau($u) || $date === date('Y-m-d')];
            }
        }
        throw new Refus('introuvable', 404);
    }

    private static function elevesDe(int $e, array $s): array
    {
        return q("SELECT x.id, x.nom, x.prenom, x.nom_ar, x.prenom_ar, COALESCE(p.etat, 'present') AS etat, p.minutes, p.motif, t.jeton
            FROM eleves x
            LEFT JOIN seances z ON z.ecole_id = x.ecole_id AND z.classe_id = ? AND z.jour_date = ? AND z.cle = ?
            LEFT JOIN presences p ON p.seance_id = z.id AND p.eleve_id = x.id
            LEFT JOIN cartes t ON t.eleve_id = x.id
            WHERE x.ecole_id = ? AND (p.eleve_id IS NOT NULL OR (x.etat = 'inscrit' AND x.id IN (SELECT i.eleve_id FROM inscriptions i JOIN annees a ON a.id = i.annee_id AND a.active = 1 WHERE i.classe_id = ?)))
            ORDER BY x.nom, x.prenom", [$s['classe_id'], $s['date'], $s['cle'], $e, $s['classe_id']])->fetchAll();
    }

    public static function appel(array $u, array $b): array
    {
        $s = self::seance($u, $b);
        $eleves = self::elevesDe($u['ecole_id'], $s);
        // Le motif d'une justification (parfois médical) reste au bureau.
        if (!self::bureau($u)) foreach ($eleves as &$x) $x['motif'] = null;
        return ['seance' => $s, 'eleves' => $eleves];
    }

    public static function enregistrerAppel(array $u, array $b): void
    {
        $e = $u['ecole_id'];
        $s = self::seance($u, $b);
        if (!$s['modifiable']) throw new Refus('appel_clos', 403);
        $permis = array_map('intval', array_column(self::elevesDe($e, $s), 'id'));
        $saisie = [];
        foreach ((array)($b['presences'] ?? []) as $p) {
            $id = (int)($p['id'] ?? 0);
            $etat = (string)($p['etat'] ?? '');
            if (!in_array($id, $permis, true)) throw new Refus('introuvable', 404);
            if (!in_array($etat, ['present', 'absent', 'retard', 'sorti'], true)) throw new Refus('champ', 422);
            $min = trim((string)($p['minutes'] ?? ''));
            if ($min !== '' && (!ctype_digit($min) || (int)$min > 600)) throw new Refus('nombre', 422);
            $saisie[$id] = [$etat, $etat === 'retard' && $min !== '' ? (int)$min : null];
        }
        if (!$saisie) throw new Refus('champ_requis', 422);
        db()->beginTransaction();
        try {
            q('INSERT INTO seances (ecole_id, classe_id, jour_date, cle, libelle, debut, saisi_par, saisi_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE saisi_par = VALUES(saisi_par), saisi_le = VALUES(saisi_le)',
                [$e, $s['classe_id'], $s['date'], $s['cle'], $s['libelle'], $s['debut'], $u['id'], date('Y-m-d H:i:s')]);
            $z = (int)q('SELECT id FROM seances WHERE ecole_id = ? AND classe_id = ? AND jour_date = ? AND cle = ?', [$e, $s['classe_id'], $s['date'], $s['cle']])->fetchColumn();
            // Une justification reste tant que l'état ne change pas.
            foreach ($saisie as $id => [$etat, $min]) {
                q('INSERT INTO presences (ecole_id, seance_id, eleve_id, etat, minutes) VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE motif = IF(etat = VALUES(etat), motif, NULL), justifie_le = IF(etat = VALUES(etat), justifie_le, NULL), etat = VALUES(etat), minutes = VALUES(minutes)', [$e, $z, $id, $etat, $min]);
            }
            journal($e, $u['id'], $s['fait'] ? 'appel_modifie' : 'appel', 'classe:' . $s['classe_id'] . ' ' . $s['date'] . ' ' . $s['cle']);
            db()->commit();
        } catch (Throwable $x) {
            db()->rollBack();
            throw $x;
        }
    }

    const ABSENCE = "SELECT p.seance_id, p.eleve_id, p.etat, p.minutes, p.motif, p.motif_parent, p.justifie_le IS NOT NULL AS justifie, z.jour_date AS date, z.cle, z.libelle, z.debut, c.nom AS classe, x.nom, x.prenom, x.nom_ar, x.prenom_ar
        FROM presences p JOIN seances z ON z.id = p.seance_id JOIN classes c ON c.id = z.classe_id JOIN eleves x ON x.id = p.eleve_id WHERE p.etat <> 'present' AND p.ecole_id = ?";

    /** Absences, retards et sorties d'une période, avec le responsable à prévenir (bureau). */
    public static function absences(int $e, string $du, string $au): array
    {
        $l = q(self::ABSENCE . ' AND z.jour_date BETWEEN ? AND ? ORDER BY z.jour_date DESC, c.nom, x.nom, x.prenom, z.debut LIMIT 500', [$e, Comptes::date($du), Comptes::date($au)])->fetchAll();
        $resp = [];
        foreach (q("SELECT er.eleve_id, r.nom, r.telephone, r.email FROM eleve_responsable er JOIN responsables r ON r.id = er.responsable_id WHERE er.ecole_id = ? ORDER BY FIELD(er.lien, 'mere', 'pere', 'tuteur', 'autre')", [$e]) as $r) {
            if (($r['telephone'] || $r['email']) && !isset($resp[$r['eleve_id']])) $resp[$r['eleve_id']] = ['nom' => $r['nom'], 'telephone' => $r['telephone'], 'email' => $r['email']];
        }
        foreach ($l as &$a) $a['responsable'] = $resp[$a['eleve_id']] ?? null;
        return $l;
    }

    /** Pour un dossier déjà autorisé par Ecole::dossier. */
    public static function absencesEleve(int $e, int $eleve): array
    {
        return q(self::ABSENCE . ' AND p.eleve_id = ? ORDER BY z.jour_date DESC, z.debut LIMIT 100', [$e, $eleve])->fetchAll();
    }

    public static function justifier(array $u, array $b): void
    {
        $e = $u['ecole_id'];
        $motif = trim((string)($b['motif'] ?? ''));
        if (mb_strlen($motif) > 200) throw new Refus('champ', 422);
        $k = [(int)($b['seance_id'] ?? 0), (int)($b['eleve_id'] ?? 0), $e];
        if (!q("SELECT 1 FROM presences WHERE seance_id = ? AND eleve_id = ? AND ecole_id = ? AND etat <> 'present'", $k)->fetch()) throw new Refus('introuvable', 404);
        q('UPDATE presences SET motif = ?, justifie_le = ? WHERE seance_id = ? AND eleve_id = ? AND ecole_id = ?', [$motif === '' ? null : $motif, $motif === '' ? null : date('Y-m-d H:i:s'), ...$k]);
        journal($e, $u['id'], 'justification', 'eleve:' . $k[1]);
    }

    /** Le parent propose un motif ; seul le bureau justifie. */
    public static function proposerMotif(array $u, array $b): void
    {
        $e = $u['ecole_id'];
        $motif = trim((string)($b['motif'] ?? ''));
        if ($motif === '' || mb_strlen($motif) > 200) throw new Refus('champ_requis', 422);
        $n = q("UPDATE presences SET motif_parent = ? WHERE seance_id = ? AND eleve_id = ? AND ecole_id = ? AND etat <> 'present' AND justifie_le IS NULL
                AND eleve_id IN (SELECT er.eleve_id FROM eleve_responsable er JOIN responsables r ON r.id = er.responsable_id WHERE r.utilisateur_id = ?)",
            [$motif, (int)($b['seance_id'] ?? 0), (int)($b['eleve_id'] ?? 0), $e, $u['id']]);
        if (!in_array('parent', $u['roles'], true) || !$n->rowCount()) throw new Refus('introuvable', 404);
        journal($e, $u['id'], 'motif_propose', 'eleve:' . (int)$b['eleve_id']);
    }

    private static function jeton(): string { return bin2hex(random_bytes(12)); }

    /** Cartes d'appel d'une classe ; les manquantes sont créées. */
    public static function cartes(int $e, int $classe): array
    {
        if (!q('SELECT 1 FROM classes WHERE id = ? AND ecole_id = ?', [$classe, $e])->fetch()) throw new Refus('introuvable', 404);
        $l = q("SELECT x.id, x.matricule, x.nom, x.prenom, x.nom_ar, x.prenom_ar, t.jeton FROM inscriptions i JOIN eleves x ON x.id = i.eleve_id AND x.etat = 'inscrit' LEFT JOIN cartes t ON t.eleve_id = x.id WHERE i.classe_id = ? AND i.ecole_id = ? ORDER BY x.nom, x.prenom", [$classe, $e])->fetchAll();
        foreach ($l as &$x) if (!$x['jeton']) { $x['jeton'] = self::jeton(); q('INSERT INTO cartes (ecole_id, eleve_id, jeton) VALUES (?, ?, ?)', [$e, $x['id'], $x['jeton']]); }
        return $l;
    }

    /** Carte perdue : l'ancien identifiant ne vaut plus rien. */
    public static function renouvelerCarte(int $e, int $eleve): void
    {
        if (!q('UPDATE cartes SET jeton = ? WHERE eleve_id = ? AND ecole_id = ?', [self::jeton(), $eleve, $e])->rowCount()) throw new Refus('introuvable', 404);
    }
}
