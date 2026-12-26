<?php
declare(strict_types=1);

/** Accueil des parents et statistiques : des résumés, jamais plus que ce que le rôle voit déjà. */
final class Suivi
{
    public static function enfants(array $u): array
    {
        $e = $u['ecole_id'];
        if (!in_array('parent', $u['roles'], true)) throw new Refus('interdit', 403);
        $l = q('SELECT DISTINCT x.id, x.nom, x.prenom, x.nom_ar, x.prenom_ar FROM eleves x JOIN eleve_responsable er ON er.eleve_id = x.id JOIN responsables r ON r.id = er.responsable_id WHERE x.ecole_id = ? AND r.utilisateur_id = ? ORDER BY x.nom, x.prenom', [$e, $u['id']])->fetchAll();
        foreach ($l as &$x) {
            $x['classe'] = q('SELECT c.nom FROM inscriptions i JOIN classes c ON c.id = i.classe_id JOIN annees a ON a.id = i.annee_id AND a.active = 1 WHERE i.eleve_id = ?', [$x['id']])->fetchColumn() ?: null;
            $x['absences'] = (int)q("SELECT COUNT(*) FROM presences WHERE eleve_id = ? AND ecole_id = ? AND etat = 'absent' AND justifie_le IS NULL", [$x['id'], $e])->fetchColumn();
            $x['du'] = (int)q('SELECT COALESCE(SUM(d.montant - d.remise - ' . Frais::PAYE . '), 0) FROM echeances d WHERE d.eleve_id = ? AND d.ecole_id = ? AND d.date_due <= ?', [$x['id'], $e, date('Y-m-d')])->fetchColumn();
            $x['bulletins'] = (int)q('SELECT COUNT(*) FROM bulletins WHERE eleve_id = ? AND ecole_id = ?', [$x['id'], $e])->fetchColumn();
        }
        return ['enfants' => $l, 'monnaie' => Frais::monnaie($e), 'non_lues' => Annonces::nonLues($u)];
    }

    /** Agrégats seulement. Direction : tout ; secrétariat : effectifs et présences ; comptable : finances ; enseignant : ses classes. */
    public static function statistiques(array $u, int $periode): array
    {
        $e = $u['ecole_id'];
        $direction = in_array('direction', $u['roles'], true);
        $bureau = $direction || in_array('secretariat', $u['roles'], true);
        $finances = $direction || in_array('comptable', $u['roles'], true);
        $prof = in_array('enseignant', $u['roles'], true);
        if (!$bureau && !$finances && !$prof) throw new Refus('interdit', 403);
        $r = [];
        if ($bureau || $prof) {
            $ids = $bureau ? null : array_map(fn($c) => $c['id'], Notes::contexte($u)['classes']);
            $garder = fn($id) => $ids === null || in_array((int)$id, $ids, true);
            $classes = q('SELECT c.id, c.nom, c.capacite, COUNT(i.eleve_id) AS effectif FROM classes c JOIN annees a ON a.id = c.annee_id AND a.active = 1 LEFT JOIN inscriptions i ON i.classe_id = c.id WHERE c.ecole_id = ? GROUP BY c.id, c.nom, c.capacite ORDER BY c.nom', [$e])->fetchAll();
            $abs = [];
            foreach (q("SELECT z.classe_id, SUM(p.etat = 'absent') AS absents, SUM(p.etat = 'retard') AS retards, COUNT(*) AS total FROM presences p JOIN seances z ON z.id = p.seance_id WHERE p.ecole_id = ? GROUP BY z.classe_id", [$e]) as $a) $abs[$a['classe_id']] = $a;
            $r['classes'] = [];
            foreach ($classes as $c) {
                if (!$garder($c['id'])) continue;
                $a = $abs[$c['id']] ?? null;
                $r['classes'][] = ['nom' => $c['nom'], 'effectif' => (int)$c['effectif'], 'capacite' => $c['capacite'] === null ? null : (int)$c['capacite'],
                    'absences' => $a ? round(100 * $a['absents'] / $a['total'], 1) : null, 'retards' => $a ? round(100 * $a['retards'] / $a['total'], 1) : null];
            }
            $r['periodes'] = q('SELECT p.id, p.nom FROM periodes p JOIN annees a ON a.id = p.annee_id AND a.active = 1 WHERE p.ecole_id = ? ORDER BY p.ordre, p.id', [$e])->fetchAll();
            $periode = $periode ?: (int)($r['periodes'][0]['id'] ?? 0);
            $r['periode'] = $periode;
            $r['moyennes'] = $periode ? array_values(array_filter(Notes::moyennes($e, $periode), fn($m) => $garder($m['classe_id']))) : [];
        }
        if ($finances) {
            $r['monnaie'] = Frais::monnaie($e);
            $r['encaissements'] = q('SELECT DATE_FORMAT(jour_date, \'%Y-%m\') AS mois, CAST(SUM(montant) AS SIGNED) AS total, COUNT(*) AS recus FROM reglements WHERE ecole_id = ? AND annule_le IS NULL GROUP BY mois ORDER BY mois DESC LIMIT 12', [$e])->fetchAll();
            $imp = Frais::impayes(['roles' => ['direction']] + $u)['impayes'];
            $r['impayes'] = ['eleves' => count($imp), 'total' => array_sum(array_column($imp, 'du'))];
        }
        return $r;
    }
}
