<?php
declare(strict_types=1);

/** Frais, échéances, règlements et reçus. Tous les montants sont des centimes entiers ; aucun montant n'est proposé par Nibras. */
final class Frais
{
    const CATEGORIES = ['inscription', 'scolarite', 'transport', 'cantine', 'autre'];
    const MODES = ['especes', 'cheque', 'virement'];
    const PAYE = 'COALESCE((SELECT SUM(i.montant) FROM imputations i WHERE i.echeance_id = d.id), 0)';

    /** « 1500 » ou « 1500,50 » en centimes. */
    public static function centimes(string $v, bool $zero = false): int
    {
        $v = str_replace([' ', ','], ['', '.'], trim($v));
        if (!preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $v, $m)) throw new Refus('montant', 422);
        $c = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
        if (!$c && !$zero) throw new Refus('montant', 422);
        return $c;
    }

    private static function role(array $u, string ...$roles): void
    {
        if (!array_intersect($u['roles'], $roles)) throw new Refus('interdit', 403);
    }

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

    public static function monnaie(int $e): string
    {
        return (string)(q('SELECT monnaie FROM reglages_frais WHERE ecole_id = ?', [$e])->fetchColumn() ?: 'DA');
    }

    public static function regler(array $u, array $b): void
    {
        self::role($u, 'direction');
        q('REPLACE INTO reglages_frais (ecole_id, monnaie) VALUES (?, ?)', [$u['ecole_id'], Comptes::texte((string)($b['monnaie'] ?? ''), 1, 8, 'champ')]);
    }

    public static function contexte(array $u): array
    {
        self::role($u, 'direction', 'secretariat', 'comptable');
        $e = $u['ecole_id'];
        $a = Ecole::anneeActive($e) ?? 0;
        return ['monnaie' => self::monnaie($e),
            'frais' => q('SELECT id, libelle, categorie, montant, echeances, intervalle FROM frais WHERE ecole_id = ? AND annee_id = ? ORDER BY libelle', [$e, $a])->fetchAll(),
            'classes' => q('SELECT id, nom, niveau_id FROM classes WHERE ecole_id = ? AND annee_id = ? ORDER BY nom', [$e, $a])->fetchAll(),
            'niveaux' => q('SELECT id, nom FROM niveaux WHERE ecole_id = ? ORDER BY ordre, nom', [$e])->fetchAll()];
    }

    public static function enregistrerFrais(array $u, array $b): int
    {
        self::role($u, 'direction', 'comptable');
        $e = $u['ecole_id'];
        $annee = Ecole::anneeActive($e);
        if (!$annee) throw new Refus('classe_annee', 409);
        $categorie = (string)($b['categorie'] ?? '');
        if (!in_array($categorie, self::CATEGORIES, true)) throw new Refus('champ', 422);
        $nb = (int)($b['echeances'] ?? 1);
        $intervalle = (int)($b['intervalle'] ?? 1);
        if ($nb < 1 || $nb > 12 || $intervalle < 1 || $intervalle > 12) throw new Refus('nombre', 422);
        try {
            q('INSERT INTO frais (ecole_id, annee_id, libelle, categorie, montant, echeances, intervalle) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$e, $annee, Comptes::texte((string)($b['libelle'] ?? ''), 1, 80, 'champ'), $categorie, self::centimes((string)($b['montant'] ?? '')), $nb, $intervalle]);
        } catch (PDOException $x) {
            if (($x->errorInfo[1] ?? 0) === 1062) throw new Refus('doublon', 409);
            throw $x;
        }
        return (int)db()->lastInsertId();
    }

    /** Les échéances déjà créées restent : supprimer un tarif n'efface pas ce qui est dû. */
    public static function supprimerFrais(array $u, int $id): void
    {
        self::role($u, 'direction', 'comptable');
        if (!q('DELETE FROM frais WHERE id = ? AND ecole_id = ?', [$id, $u['ecole_id']])->rowCount()) throw new Refus('introuvable', 404);
    }

    /** Applique un tarif à un élève, une classe ou un niveau. Un élève qui l'a déjà n'est pas facturé deux fois. */
    public static function generer(array $u, array $b): int
    {
        self::role($u, 'direction', 'comptable');
        $e = $u['ecole_id'];
        $f = q('SELECT * FROM frais WHERE id = ? AND ecole_id = ?', [(int)($b['frais_id'] ?? 0), $e])->fetch();
        if (!$f) throw new Refus('introuvable', 404);
        $debut = new DateTimeImmutable(Comptes::date((string)($b['premiere'] ?? '')));
        $ou = ['eleve' => 'i.eleve_id', 'classe' => 'i.classe_id', 'niveau' => 'c.niveau_id'][(string)($b['cible'] ?? '')] ?? null;
        if (!$ou) throw new Refus('champ', 422);
        $eleves = q("SELECT i.eleve_id FROM inscriptions i JOIN classes c ON c.id = i.classe_id JOIN eleves x ON x.id = i.eleve_id AND x.etat = 'inscrit' WHERE i.ecole_id = ? AND i.annee_id = ? AND $ou = ?", [$e, $f['annee_id'], (int)($b['id'] ?? 0)])->fetchAll(PDO::FETCH_COLUMN);
        if (!$eleves) throw new Refus('introuvable', 404);
        return self::transaction(function () use ($e, $f, $debut, $eleves) {
            q('SELECT id FROM ecoles WHERE id = ? FOR UPDATE', [$e]);
            $n = 0;
            foreach ($eleves as $eleve) {
                if (q('SELECT 1 FROM echeances WHERE ecole_id = ? AND eleve_id = ? AND frais_id = ?', [$e, $eleve, $f['id']])->fetch()) continue;
                for ($i = 0; $i < $f['echeances']; $i++) {
                    // Même jour du mois, sans déborder sur le mois suivant (31 janvier + 1 mois = fin février).
                    $mois = $debut->modify('first day of this month')->modify('+' . ($i * $f['intervalle']) . ' month');
                    $date = $mois->setDate((int)$mois->format('Y'), (int)$mois->format('n'), min((int)$debut->format('j'), (int)$mois->format('t')));
                    q('INSERT INTO echeances (ecole_id, eleve_id, frais_id, libelle, date_due, montant) VALUES (?, ?, ?, ?, ?, ?)',
                        [$e, $eleve, $f['id'], $f['libelle'] . ($f['echeances'] > 1 ? ' ' . ($i + 1) . '/' . $f['echeances'] : ''), $date->format('Y-m-d'), $f['montant']]);
                }
                $n++;
            }
            return $n;
        });
    }

    private static function eleve(array $u, int $id): array
    {
        $x = q('SELECT id, matricule, nom, prenom, nom_ar, prenom_ar FROM eleves WHERE id = ? AND ecole_id = ?', [$id, $u['ecole_id']])->fetch();
        if (!$x) throw new Refus('introuvable', 404);
        return $x;
    }

    private static function sonEnfant(array $u, int $eleve): bool
    {
        return in_array('parent', $u['roles'], true)
            && (bool)q('SELECT 1 FROM eleve_responsable er JOIN responsables r ON r.id = er.responsable_id WHERE er.eleve_id = ? AND er.ecole_id = ? AND r.utilisateur_id = ?', [$eleve, $u['ecole_id'], $u['id']])->fetch();
    }

    private static function lecture(array $u, int $eleve): void
    {
        if (!array_intersect($u['roles'], ['direction', 'secretariat', 'comptable']) && !self::sonEnfant($u, $eleve)) throw new Refus('introuvable', 404);
    }

    private static function echeances(int $e, int $eleve): array
    {
        return q('SELECT d.id, d.libelle, d.date_due, d.montant, d.remise, d.motif, ' . self::PAYE . ' AS paye FROM echeances d WHERE d.ecole_id = ? AND d.eleve_id = ? ORDER BY d.date_due, d.id', [$e, $eleve])->fetchAll();
    }

    public static function compte(array $u, int $eleve): array
    {
        self::lecture($u, $eleve);
        $e = $u['ecole_id'];
        $x = self::eleve($u, $eleve);
        $l = self::echeances($e, $eleve);
        $solde = 0;
        foreach ($l as &$d) {
            foreach (['montant', 'remise', 'paye'] as $k) $d[$k] = (int)$d[$k];
            $solde += $d['montant'] - $d['remise'] - $d['paye'];
        }
        return ['eleve' => $x, 'monnaie' => self::monnaie($e), 'echeances' => $l, 'solde' => $solde,
            'recus' => q('SELECT id, exercice, numero, montant, mode, jour_date AS date, annule_le IS NOT NULL AS annule FROM reglements WHERE ecole_id = ? AND eleve_id = ? ORDER BY id DESC', [$e, $eleve])->fetchAll()];
    }

    /** Remise motivée, direction seulement. */
    public static function remise(array $u, array $b): int
    {
        self::role($u, 'direction');
        $e = $u['ecole_id'];
        $remise = self::centimes((string)($b['remise'] ?? ''), true);
        $motif = trim((string)($b['motif'] ?? ''));
        if ($remise && ($motif === '' || mb_strlen($motif) > 200)) throw new Refus('champ_requis', 422);
        return self::transaction(function () use ($e, $b, $remise, $motif) {
            $d = q('SELECT d.id, d.eleve_id, d.montant, ' . self::PAYE . ' AS paye FROM echeances d WHERE d.id = ? AND d.ecole_id = ? FOR UPDATE', [(int)($b['id'] ?? 0), $e])->fetch();
            if (!$d) throw new Refus('introuvable', 404);
            if ($remise > (int)$d['montant'] - (int)$d['paye']) throw new Refus('montant', 422);
            q('UPDATE echeances SET remise = ?, motif = ? WHERE id = ?', [$remise, $remise ? $motif : null, $d['id']]);
            return (int)$d['eleve_id'];
        });
    }

    public static function supprimerEcheance(array $u, int $id): int
    {
        self::role($u, 'direction', 'comptable');
        return self::transaction(function () use ($u, $id) {
            $d = q('SELECT d.eleve_id, ' . self::PAYE . ' AS paye FROM echeances d WHERE d.id = ? AND d.ecole_id = ? FOR UPDATE', [$id, $u['ecole_id']])->fetch();
            if (!$d) throw new Refus('introuvable', 404);
            if ((int)$d['paye']) throw new Refus('utilise', 409);
            q('DELETE FROM echeances WHERE id = ?', [$id]);
            return (int)$d['eleve_id'];
        });
    }

    /**
     * Enregistre un règlement, l'impute sur les échéances les plus anciennes et attribue le numéro de reçu, le tout dans une transaction :
     * la ligne du compteur est verrouillée, deux encaissements simultanés ne prennent jamais le même numéro et un échec n'en consomme pas.
     */
    public static function encaisser(array $u, array $b): int
    {
        self::role($u, 'direction', 'secretariat', 'comptable');
        $e = $u['ecole_id'];
        $x = self::eleve($u, (int)($b['eleve_id'] ?? 0));
        $montant = self::centimes((string)($b['montant'] ?? ''));
        $mode = (string)($b['mode'] ?? '');
        if (!in_array($mode, self::MODES, true)) throw new Refus('champ', 422);
        $date = Comptes::date((string)($b['date'] ?? ''));
        if ($date > date('Y-m-d')) throw new Refus('date', 422);
        $reference = trim((string)($b['reference'] ?? ''));
        if (mb_strlen($reference) > 60) throw new Refus('champ', 422);
        $exercice = (int)date('Y'); // l'année d'émission du reçu
        return self::transaction(function () use ($e, $u, $x, $montant, $mode, $date, $reference, $exercice) {
            q('INSERT INTO compteurs (ecole_id, exercice, dernier) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE dernier = dernier', [$e, $exercice]);
            $dernier = (int)q('SELECT dernier FROM compteurs WHERE ecole_id = ? AND exercice = ? FOR UPDATE', [$e, $exercice])->fetchColumn();
            // Après une reprise sur un serveur neuf, le compteur repart des reçus présents.
            $numero = 1 + max($dernier, (int)q('SELECT COALESCE(MAX(numero), 0) FROM reglements WHERE ecole_id = ? AND exercice = ? FOR UPDATE', [$e, $exercice])->fetchColumn());
            $reste = $montant;
            $parts = [];
            foreach (q('SELECT d.id, d.libelle, d.montant - d.remise AS du FROM echeances d WHERE d.ecole_id = ? AND d.eleve_id = ? ORDER BY d.date_due, d.id FOR UPDATE', [$e, $x['id']])->fetchAll() as $d) {
                $du = (int)$d['du'] - (int)q('SELECT COALESCE(SUM(montant), 0) FROM imputations WHERE echeance_id = ? FOR UPDATE', [$d['id']])->fetchColumn();
                $part = min($reste, $du);
                if ($part > 0) { $parts[] = ['id' => (int)$d['id'], 'libelle' => $d['libelle'], 'montant' => $part]; $reste -= $part; }
            }
            if ($reste) throw new Refus('trop_percu', 409);
            $donnees = ['ecole' => q('SELECT nom FROM ecoles WHERE id = ?', [$e])->fetchColumn(), 'eleve' => $x, 'monnaie' => self::monnaie($e),
                'lignes' => array_map(fn($p) => ['libelle' => $p['libelle'], 'montant' => $p['montant']], $parts)];
            q('INSERT INTO reglements (ecole_id, eleve_id, exercice, numero, montant, mode, reference, jour_date, saisi_par, saisi_le, donnees) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$e, $x['id'], $exercice, $numero, $montant, $mode, $reference ?: null, $date, $u['id'], date('Y-m-d H:i:s'), json_encode($donnees, JSON_UNESCAPED_UNICODE)]);
            $id = (int)db()->lastInsertId();
            foreach ($parts as $p) q('INSERT INTO imputations (ecole_id, reglement_id, echeance_id, montant) VALUES (?, ?, ?, ?)', [$e, $id, $p['id'], $p['montant']]);
            q('UPDATE compteurs SET dernier = ? WHERE ecole_id = ? AND exercice = ?', [$numero, $e, $exercice]);
            journal($e, $u['id'], 'encaissement', 'recu:' . $exercice . '-' . $numero);
            return $id;
        });
    }

    public static function recu(array $u, int $id): array
    {
        $r = q('SELECT id, eleve_id, exercice, numero, montant, mode, reference, jour_date AS date, annule_le, annule_motif, donnees FROM reglements WHERE id = ? AND ecole_id = ?', [$id, $u['ecole_id']])->fetch();
        if (!$r) throw new Refus('introuvable', 404);
        self::lecture($u, (int)$r['eleve_id']);
        $r['donnees'] = json_decode($r['donnees'], true);
        return ['recu' => $r];
    }

    public static function annulerRecu(array $u, array $b): void
    {
        self::role($u, 'direction', 'comptable');
        $e = $u['ecole_id'];
        $motif = trim((string)($b['motif'] ?? ''));
        if ($motif === '' || mb_strlen($motif) > 200) throw new Refus('champ_requis', 422);
        self::transaction(function () use ($e, $u, $b, $motif) {
            $r = q('SELECT id, exercice, numero, annule_le FROM reglements WHERE id = ? AND ecole_id = ? FOR UPDATE', [(int)($b['id'] ?? 0), $e])->fetch();
            if (!$r) throw new Refus('introuvable', 404);
            if ($r['annule_le']) throw new Refus('deja_annule', 409);
            q('UPDATE reglements SET annule_le = ?, annule_motif = ? WHERE id = ?', [date('Y-m-d H:i:s'), $motif, $r['id']]);
            q('DELETE FROM imputations WHERE reglement_id = ?', [$r['id']]); // les échéances redeviennent dues
            journal($e, $u['id'], 'recu_annule', 'recu:' . $r['exercice'] . '-' . $r['numero']);
        });
    }

    /** Élèves ayant au moins une échéance dépassée, du plus ancien au plus récent. */
    public static function impayes(array $u): array
    {
        self::role($u, 'direction', 'secretariat', 'comptable');
        $e = $u['ecole_id'];
        $l = [];
        foreach (q('SELECT d.eleve_id, d.date_due, d.montant - d.remise - ' . self::PAYE . ' AS reste, x.nom, x.prenom, x.nom_ar, x.prenom_ar, x.matricule FROM echeances d JOIN eleves x ON x.id = d.eleve_id WHERE d.ecole_id = ? AND d.date_due < ? ORDER BY d.date_due', [$e, date('Y-m-d')]) as $d) {
            if ($d['reste'] <= 0) continue;
            $id = (int)$d['eleve_id'];
            $l[$id] ??= ['eleve_id' => $id, 'nom' => $d['nom'], 'prenom' => $d['prenom'], 'nom_ar' => $d['nom_ar'], 'prenom_ar' => $d['prenom_ar'], 'matricule' => $d['matricule'], 'depuis' => $d['date_due'], 'du' => 0, 'responsable' => null];
            $l[$id]['du'] += (int)$d['reste'];
        }
        foreach (q('SELECT er.eleve_id, r.nom, r.telephone, r.email FROM eleve_responsable er JOIN responsables r ON r.id = er.responsable_id WHERE er.ecole_id = ? ORDER BY er.payeur DESC', [$e]) as $r) {
            $id = (int)$r['eleve_id'];
            if (isset($l[$id]) && !$l[$id]['responsable'] && ($r['telephone'] || $r['email'])) $l[$id]['responsable'] = ['nom' => $r['nom'], 'telephone' => $r['telephone'], 'email' => $r['email']];
        }
        return ['impayes' => array_values($l), 'monnaie' => self::monnaie($e)];
    }

    /** Avant la suppression d'un dossier : les reçus restent, le nom de l'enfant en sort. */
    public static function anonymiser(int $e, int $eleve): void
    {
        foreach (q('SELECT id, donnees FROM reglements WHERE ecole_id = ? AND eleve_id = ?', [$e, $eleve])->fetchAll() as $r) {
            $d = json_decode($r['donnees'], true);
            $d['eleve'] = ['matricule' => $d['eleve']['matricule'] ?? '', 'nom' => '—', 'prenom' => '', 'nom_ar' => null, 'prenom_ar' => null];
            q('UPDATE reglements SET eleve_id = NULL, donnees = ? WHERE id = ?', [json_encode($d, JSON_UNESCAPED_UNICODE), $r['id']]);
        }
    }
}
