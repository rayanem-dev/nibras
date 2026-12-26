<?php
declare(strict_types=1);

/**
 * École de démonstration (règles de la brique lib/briquedemo) : code DEMO, comptes demo / demo-secretaire / demo-prof / demo-comptable / demo-parent,
 * mot de passe « demo », recréée au premier accès de la journée avec des dates relatives. Aucun accès public : l'adresse est remise après inscription
 * sur la vitrine. Aucune donnée réelle, aucun e-mail, exclue des statistiques, des sauvegardes et de la console.
 */
final class Demo
{
    const CODE = 'DEMO';
    const COMPTES = ['direction' => 'demo', 'secretariat' => 'demo-secretaire', 'enseignant' => 'demo-prof', 'comptable' => 'demo-comptable', 'parent' => 'demo-parent'];
    /** Actions refusées : elles fermeraient la porte aux visiteurs suivants ou sortiraient de la démonstration. */
    const BLOQUEES = ['changerMotDePasse', 'compteCreer', 'compteModifier', 'compteLien', 'ecoleModifier', 'sauvegardes', 'sauvegarder', 'sauvegardeFichier', 'restaurer'];

    public static function est(int $ecole): bool { return (bool)q('SELECT 1 FROM ecoles WHERE id = ? AND code = ?', [$ecole, self::CODE])->fetch(); }

    public static function aJour(): bool
    {
        return q("SELECT v FROM ms_config WHERE k = 'demo_date'")->fetchColumn() === date('Y-m-d');
    }

    public static function preparer(): void
    {
        if (self::aJour()) return;
        if ((int)q("SELECT GET_LOCK('nibras_demo', 30)")->fetchColumn() !== 1) return;
        try {
            if (!self::aJour()) self::recreer();
        } finally {
            q("SELECT RELEASE_LOCK('nibras_demo')")->fetchColumn();
        }
    }

    public static function recreer(): void
    {
        db()->beginTransaction();
        try {
            $e = (int)q('SELECT id FROM ecoles WHERE code = ?', [self::CODE])->fetchColumn();
            if ($e) foreach (array_reverse(AdaptateurNibras::TABLES) as $t) q("DELETE FROM `$t` WHERE ecole_id = ?", [$e]);
            else {
                q('INSERT INTO ecoles (code, nom) VALUES (?, ?)', [self::CODE, 'École Démo']);
                $e = (int)db()->lastInsertId();
            }
            self::semer($e);
            q("REPLACE INTO ms_config (k, v) VALUES ('demo_date', ?)", [date('Y-m-d')]);
            db()->commit();
        } catch (Throwable $x) {
            db()->rollBack();
            throw $x;
        }
    }

    /** Données entièrement fictives. */
    private static function semer(int $e): void
    {
        $comptes = [];
        $hash = password_hash('demo', PASSWORD_DEFAULT);
        $noms = ['direction' => 'Direction Démo', 'secretariat' => 'Secrétariat Démo', 'enseignant' => 'Enseignant Démo', 'comptable' => 'Comptable Démo', 'parent' => 'Parent Démo'];
        foreach (self::COMPTES as $role => $ident) {
            q('INSERT INTO utilisateurs (ecole_id, identifiant, nom, mot_de_passe) VALUES (?, ?, ?, ?)', [$e, $ident, $noms[$role], $hash]);
            $comptes[$role] = (int)db()->lastInsertId();
            q('INSERT INTO roles_utilisateur (ecole_id, utilisateur_id, role) VALUES (?, ?, ?)', [$e, $comptes[$role], $role]);
        }
        $debut = (int)date('Y') - ((int)date('n') < 8 ? 1 : 0); // l'année scolaire en cours
        $annee = Ecole::enregistrer($e, 'annees', ['libelle' => $debut . '-' . ($debut + 1), 'debut' => "$debut-09-01", 'fin' => ($debut + 1) . '-06-30', 'active' => 1]);
        $niv = [];
        foreach ([['5AP', 'primaire', 5], ['1AM', 'moyen', 6], ['3AS', 'secondaire', 12]] as [$n, $c, $o]) $niv[$n] = Ecole::enregistrer($e, 'niveaux', ['nom' => $n, 'cycle' => $c, 'ordre' => $o]);
        $salle = [];
        foreach ([1, 2, 3] as $i) $salle[] = Ecole::enregistrer($e, 'salles', ['nom' => "Salle $i", 'capacite' => 30]);
        $mat = [];
        foreach (['Mathématiques' => 'الرياضيات', 'Arabe' => 'اللغة العربية', 'Français' => 'اللغة الفرنسية', 'Sciences' => 'العلوم'] as $n => $ar) $mat[] = Ecole::enregistrer($e, 'matieres', ['nom' => $n, 'nom_ar' => $ar]);
        $prof = Ecole::enregistrer($e, 'enseignants', ['nom' => 'Enseignant Démo', 'heures' => 18, 'utilisateur_id' => $comptes['enseignant']]);
        $prof2 = Ecole::enregistrer($e, 'enseignants', ['nom' => 'Enseignante Exemple', 'heures' => 16]);
        $cl = [];
        foreach ([['5AP A', '5AP', $prof2], ['1AM A', '1AM', $prof], ['3AS A', '3AS', null]] as $i => [$n, $nv, $pp]) {
            $cl[] = Ecole::enregistrer($e, 'classes', ['annee_id' => $annee, 'niveau_id' => $niv[$nv], 'nom' => $n, 'capacite' => 30, 'salle_id' => $salle[$i], 'enseignant_id' => (string)$pp]);
        }
        foreach ($niv as $n) foreach ($mat as $i => $m) Ecole::enregistrer($e, 'coefficients', ['niveau_id' => $n, 'matiere_id' => $m, 'coefficient' => [4, 4, 3, 2][$i]]);
        Ecole::enregistrer($e, 'affectations', ['classe_id' => $cl[1], 'matiere_id' => $mat[0], 'enseignant_id' => $prof]);
        $eleves = [['Exemple', 'Lina', 'مثال', 'لينا', 'f', 11, 1], ['Démo', 'Amine', 'تجريبي', 'أمين', 'm', 11, 1], ['Modèle', 'Yanis', 'نموذج', 'يانيس', 'm', 10, 0],
            ['Fictive', 'Sara', 'خيالية', 'سارة', 'f', 17, 2], ['Essai', 'Adam', 'اختبار', 'آدم', 'm', 17, 2], ['Exemple', 'Rayan', 'مثال', 'ريان', 'm', 9, 0]];
        foreach ($eleves as $i => [$nom, $prenom, $nomAr, $prenomAr, $sexe, $age, $c]) {
            $id = Ecole::enregistrerEleve($e, ['nom' => $nom, 'prenom' => $prenom, 'nom_ar' => $nomAr, 'prenom_ar' => $prenomAr, 'sexe' => $sexe, 'naissance' => ($debut - $age) . '-03-12',
                'regime' => 'externe', 'etat' => 'inscrit', 'entree' => "$debut-09-05", 'consigne' => $i === 0 ? 'Allergie à l’arachide' : '', 'classe_id' => (string)$cl[$c]]);
            $u = ['ecole_id' => $e, 'roles' => ['direction']];
            // « Parent Démo » a deux enfants (la première et le dernier élève), les autres ont un responsable sans compte.
            Ecole::enregistrerResponsable($u, $id, in_array($i, [0, 5], true)
                ? ['nom' => 'Parent Démo', 'lien' => 'mere', 'utilisateur_id' => (string)$comptes['parent'], 'recuperation' => 1, 'payeur' => 1]
                : ['nom' => 'Responsable de ' . $prenom, 'lien' => 'pere', 'recuperation' => 1]);
        }
    }
}
