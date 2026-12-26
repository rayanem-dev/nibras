<?php
declare(strict_types=1);

/** Annonces de l'école, d'un niveau ou d'une classe, avec accusé de lecture. Aucun envoi automatique. */
final class Annonces
{
    private static function bureau(array $u): bool { return (bool)array_intersect($u['roles'], ['direction', 'secretariat']); }

    /** Classes (année active) qui concernent cet utilisateur : celles qu'il enseigne et celles de ses enfants. */
    private static function mesClasses(array $u): array
    {
        $e = $u['ecole_id'];
        $l = [];
        if (in_array('enseignant', $u['roles'], true)) $l = array_merge($l, self::enseignees($u));
        if (in_array('parent', $u['roles'], true)) {
            $l = array_merge($l, q('SELECT i.classe_id FROM inscriptions i JOIN annees a ON a.id = i.annee_id AND a.active = 1 JOIN eleve_responsable er ON er.eleve_id = i.eleve_id JOIN responsables r ON r.id = er.responsable_id WHERE i.ecole_id = ? AND r.utilisateur_id = ?', [$e, $u['id']])->fetchAll(PDO::FETCH_COLUMN));
        }
        return array_values(array_unique(array_map('intval', $l)));
    }

    private static function enseignees(array $u): array
    {
        return array_map('intval', q('SELECT c.id FROM classes c JOIN annees a ON a.id = c.annee_id AND a.active = 1 JOIN enseignants n ON n.ecole_id = c.ecole_id AND n.utilisateur_id = ?
            WHERE c.ecole_id = ? AND (c.enseignant_id = n.id OR c.id IN (SELECT classe_id FROM affectations WHERE enseignant_id = n.id))', [$u['id'], $u['ecole_id']])->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Destinataires possibles pour celui qui écrit. */
    private static function cibles(array $u): array
    {
        $e = $u['ecole_id'];
        $classes = q('SELECT c.id, c.nom FROM classes c JOIN annees a ON a.id = c.annee_id AND a.active = 1 WHERE c.ecole_id = ? ORDER BY c.nom', [$e])->fetchAll();
        if (self::bureau($u)) {
            return array_merge([['cible' => 'ecole', 'id' => 0, 'nom' => null]],
                array_map(fn($x) => ['cible' => 'niveau', 'id' => (int)$x['id'], 'nom' => $x['nom']], q('SELECT id, nom FROM niveaux WHERE ecole_id = ? ORDER BY ordre, nom', [$e])->fetchAll()),
                array_map(fn($x) => ['cible' => 'classe', 'id' => (int)$x['id'], 'nom' => $x['nom']], $classes));
        }
        if (!in_array('enseignant', $u['roles'], true)) return [];
        $miennes = self::enseignees($u);
        return array_values(array_map(fn($x) => ['cible' => 'classe', 'id' => (int)$x['id'], 'nom' => $x['nom']], array_filter($classes, fn($x) => in_array((int)$x['id'], $miennes, true))));
    }

    private static function visibles(array $u): array
    {
        $l = q('SELECT a.id, a.titre, a.texte, a.cible, a.cible_id, a.auteur_id, a.publie_le, x.nom AS auteur, c.nom AS classe, n.nom AS niveau, l.lu_le
            FROM annonces a LEFT JOIN utilisateurs x ON x.id = a.auteur_id AND x.ecole_id = a.ecole_id
            LEFT JOIN classes c ON a.cible = \'classe\' AND c.id = a.cible_id LEFT JOIN niveaux n ON a.cible = \'niveau\' AND n.id = a.cible_id
            LEFT JOIN lectures l ON l.annonce_id = a.id AND l.utilisateur_id = ? WHERE a.ecole_id = ? ORDER BY a.id DESC LIMIT 200', [$u['id'], $u['ecole_id']])->fetchAll();
        if (self::bureau($u)) return $l;
        $classes = self::mesClasses($u);
        $niveaux = $classes ? array_map('intval', q('SELECT niveau_id FROM classes WHERE ecole_id = ? AND id IN (' . implode(',', $classes) . ')', [$u['ecole_id']])->fetchAll(PDO::FETCH_COLUMN)) : [];
        return array_values(array_filter($l, fn($a) => $a['cible'] === 'ecole' || (int)$a['auteur_id'] === $u['id']
            || ($a['cible'] === 'classe' && in_array((int)$a['cible_id'], $classes, true)) || ($a['cible'] === 'niveau' && in_array((int)$a['cible_id'], $niveaux, true))));
    }

    /** Comptes parents visés par une annonce. */
    private static function parentsVises(int $e, string $cible, int $id): array
    {
        $sql = 'SELECT DISTINCT r.utilisateur_id FROM responsables r JOIN eleve_responsable er ON er.responsable_id = r.id JOIN inscriptions i ON i.eleve_id = er.eleve_id
            JOIN annees a ON a.id = i.annee_id AND a.active = 1 JOIN classes c ON c.id = i.classe_id WHERE r.ecole_id = ? AND r.utilisateur_id IS NOT NULL';
        $p = [$e];
        if ($cible === 'classe') { $sql .= ' AND c.id = ?'; $p[] = $id; }
        if ($cible === 'niveau') { $sql .= ' AND c.niveau_id = ?'; $p[] = $id; }
        return array_map('intval', q($sql, $p)->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Liste ; l'ouvrir vaut accusé de lecture. */
    public static function lister(array $u): array
    {
        $e = $u['ecole_id'];
        $l = self::visibles($u);
        foreach ($l as &$a) {
            $a['nouveau'] = $a['lu_le'] === null && (int)$a['auteur_id'] !== $u['id'];
            $a['retirable'] = in_array('direction', $u['roles'], true) || (int)$a['auteur_id'] === $u['id'];
            if ($a['retirable'] || self::bureau($u)) {
                $vises = self::parentsVises($e, $a['cible'], (int)$a['cible_id']);
                $lus = array_map('intval', q('SELECT utilisateur_id FROM lectures WHERE annonce_id = ? AND ecole_id = ?', [$a['id'], $e])->fetchAll(PDO::FETCH_COLUMN));
                $a['lectures'] = ['lus' => count(array_intersect($vises, $lus)), 'total' => count($vises)];
            }
            if ($a['nouveau']) q('INSERT IGNORE INTO lectures (ecole_id, annonce_id, utilisateur_id, lu_le) VALUES (?, ?, ?, ?)', [$e, $a['id'], $u['id'], date('Y-m-d H:i:s')]);
            unset($a['auteur_id'], $a['lu_le']);
        }
        return ['annonces' => $l, 'cibles' => self::cibles($u)];
    }

    public static function nonLues(array $u): int
    {
        return count(array_filter(self::visibles($u), fn($a) => $a['lu_le'] === null && (int)$a['auteur_id'] !== $u['id']));
    }

    public static function publier(array $u, array $b): int
    {
        $cible = (string)($b['cible'] ?? '');
        $id = (int)($b['cible_id'] ?? 0);
        if (!array_filter(self::cibles($u), fn($c) => $c['cible'] === $cible && $c['id'] === $id)) throw new Refus('interdit', 403);
        $titre = Comptes::texte((string)($b['titre'] ?? ''), 2, 120, 'champ');
        $texte = trim((string)($b['texte'] ?? ''));
        if ($texte === '' || mb_strlen($texte) > 2000) throw new Refus('champ', 422);
        q('INSERT INTO annonces (ecole_id, titre, texte, cible, cible_id, auteur_id, publie_le) VALUES (?, ?, ?, ?, ?, ?, ?)', [$u['ecole_id'], $titre, $texte, $cible, $id, $u['id'], date('Y-m-d H:i:s')]);
        return (int)db()->lastInsertId();
    }

    public static function retirer(array $u, int $id): void
    {
        $a = q('SELECT auteur_id FROM annonces WHERE id = ? AND ecole_id = ?', [$id, $u['ecole_id']])->fetch();
        if (!$a) throw new Refus('introuvable', 404);
        if (!in_array('direction', $u['roles'], true) && (int)$a['auteur_id'] !== $u['id']) throw new Refus('interdit', 403);
        q('DELETE FROM annonces WHERE id = ?', [$id]);
    }
}
