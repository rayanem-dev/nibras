<?php
declare(strict_types=1);

/** Adaptateur de la brique « sauvegardes » : ce qui est propre à Nibras. Espace éditeur « ADMIN » ou une école. */
final class AdaptateurNibras implements SauvegardesHote
{
    /** Tables d'une école, dans l'ordre d'insertion (les parents d'abord). Toute nouvelle table métier s'ajoute ici : un test le vérifie. */
    const TABLES = ['utilisateurs', 'roles_utilisateur', 'annees', 'niveaux', 'salles', 'matieres', 'enseignants', 'classes', 'coefficients', 'affectations', 'eleves', 'inscriptions', 'responsables', 'eleve_responsable', 'reglages', 'disponibilites', 'creneaux', 'seances', 'presences', 'cartes', 'reglages_notes', 'periodes', 'types_eval', 'evaluations', 'notes', 'appreciations', 'etats_notes', 'bulletins', 'reglages_frais', 'frais', 'echeances', 'reglements', 'imputations', 'annonces', 'lectures'];
    /** Tables jamais sauvegardées : annuaire, licences, jetons, limites et journal des accès (non modifiable, même par une restauration). */
    const EXCLUES = ['ecoles', 'ms_sites', 'liens', 'tentatives', 'journal_acces', 'migrations', 'ms_config', 'compteurs'];

    public function application(): string { return 'nibras'; }
    public function version(): string { return version_app(); }
    public function schema(): int { return count(glob(__DIR__ . '/sql/*.sql')); }

    public function espaces(): array
    {
        $o = ['ADMIN' => ['code' => 'ADMIN', 'nom' => 'Éditeur', 'prefixe' => '', 'portee' => 'editeur', 'id' => null]];
        foreach (q("SELECT id, code, nom FROM ecoles WHERE code <> 'DEMO' ORDER BY code") as $e) {
            $o[$e['code']] = ['code' => $e['code'], 'nom' => $e['nom'], 'prefixe' => '', 'portee' => 'espace', 'id' => (int)$e['id']];
        }
        return $o;
    }

    private static function filtre(array $espace): array
    {
        return $espace['id'] === null ? ['ecole_id IS NULL', []] : ['ecole_id = ?', [(int)$espace['id']]];
    }

    public function exporter(array $espace): array
    {
        [$ou, $p] = self::filtre($espace);
        $t = [];
        foreach (self::TABLES as $table) $t[$table] = q("SELECT * FROM `$table` WHERE $ou", $p)->fetchAll();
        return ['tables' => $t];
    }

    public function importer(array $espace, array $contenu): array
    {
        [$ou, $p] = self::filtre($espace);
        $lignes = 0;
        db()->beginTransaction();
        try {
            foreach (array_reverse(self::TABLES) as $table) q("DELETE FROM `$table` WHERE $ou", $p);
            foreach (self::TABLES as $table) {
                $colonnes = q("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($contenu['tables'][$table] ?? [] as $l) {
                    // La ligne doit appartenir à l'espace restauré et ne porter que des colonnes connues.
                    if (($l['ecole_id'] === null ? null : (int)$l['ecole_id']) !== $espace['id'] || array_diff(array_keys($l), $colonnes)) {
                        throw new SauvegardesErreur('Contenu étranger à cet espace : restauration refusée', 'ESPACE');
                    }
                    q("INSERT INTO `$table` (`" . implode('`,`', array_keys($l)) . '`) VALUES (' . implode(',', array_fill(0, count($l), '?')) . ')', array_values($l));
                    $lignes++;
                }
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
        return ['tables' => count(self::TABLES), 'lignes' => $lignes];
    }

    public function exclusif(callable $f)
    {
        if ((int)q("SELECT GET_LOCK('nibras_restauration', 20)")->fetchColumn() !== 1) throw new SauvegardesErreur('Une restauration est déjà en cours');
        try {
            return $f();
        } finally {
            q("SELECT RELEASE_LOCK('nibras_restauration')")->fetchColumn();
        }
    }

    public function nomsConfirmation(array $espace): array { return [$espace['nom']]; }
    public function dossierDonnees(): string
    {
        $d = rtrim((string)conf('data_dir', __DIR__ . '/../data'), '/');
        if (!is_dir($d)) @mkdir($d, 0750, true);
        if (!is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", "Require all denied\n");
        return $d;
    }
    public function urlBase(): string { return rtrim((string)conf('app_url'), '/'); }
    public function cleConfiguree(): string { return (string)conf('backup_key', ''); }
}
