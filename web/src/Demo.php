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
            if ($e) foreach (['compteurs', ...array_reverse(AdaptateurNibras::TABLES)] as $t) q("DELETE FROM `$t` WHERE ecole_id = ?", [$e]);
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
                ? ['nom' => 'Parent Démo', 'lien' => 'mere', 'telephone' => '0000 000 000', 'utilisateur_id' => (string)$comptes['parent'], 'recuperation' => 1, 'payeur' => 1]
                : ['nom' => 'Responsable de ' . $prenom, 'lien' => 'pere', 'recuperation' => 1]);
        }
        // Emploi du temps et un appel fictifs. La démonstration se visite n'importe quel jour : classe tous les jours.
        Temps::regler($e, ['jours' => [0, 1, 2, 3, 4, 5, 6]]);
        foreach (range(0, 6) as $jour) {
            foreach ([[$cl[1], $mat[0], $prof, $salle[1], '08:00', '09:00'], [$cl[2], $mat[3], $prof2, $salle[2], '08:00', '10:00'], [$cl[1], $mat[2], $prof2, $salle[1], '10:00', '11:00']] as [$c, $m, $n, $s, $d, $f]) {
                Temps::enregistrerCreneau($e, ['classe_id' => (string)$c, 'matiere_id' => (string)$m, 'enseignant_id' => (string)$n, 'salle_id' => (string)$s, 'jour' => $jour, 'debut' => $d, 'fin' => $f]);
            }
        }
        $hier = date('Y-m-d', strtotime('-1 day'));
        q('INSERT INTO seances (ecole_id, classe_id, jour_date, cle, libelle, debut, saisi_le) VALUES (?, ?, ?, ?, ?, ?, ?)', [$e, $cl[0], $hier, 'am', null, null, date('Y-m-d H:i:s')]);
        $z = (int)db()->lastInsertId();
        foreach (q('SELECT eleve_id FROM inscriptions WHERE ecole_id = ? AND classe_id = ? ORDER BY eleve_id', [$e, $cl[0]])->fetchAll(PDO::FETCH_COLUMN) as $i => $x) {
            q('INSERT INTO presences (ecole_id, seance_id, eleve_id, etat) VALUES (?, ?, ?, ?)', [$e, $z, $x, $i ? 'retard' : 'absent']);
        }
        // Notes fictives de la première période pour 1AM A, publiées : la démonstration parent montre un bulletin.
        foreach ([[$cl[1], $mat[2], $prof2], [$cl[1], $mat[1], $prof2]] as [$c, $m, $n]) Ecole::enregistrer($e, 'affectations', ['classe_id' => $c, 'matiere_id' => $m, 'enseignant_id' => $n]);
        $dir = ['id' => $comptes['direction'], 'ecole_id' => $e, 'roles' => ['direction']];
        $ctx = Notes::contexte($dir);
        $periode = $ctx['periodes'][0]['id'];
        $inscrits = q('SELECT eleve_id FROM inscriptions WHERE ecole_id = ? AND classe_id = ? ORDER BY eleve_id', [$e, $cl[1]])->fetchAll(PDO::FETCH_COLUMN);
        foreach ([$mat[0], $mat[1], $mat[2]] as $i => $m) foreach ([0, 2] as $k) {
            $ev = Notes::enregistrerEvaluation($dir, ['classe_id' => $cl[1], 'matiere_id' => $m, 'periode_id' => $periode, 'type_id' => $ctx['types'][$k]['id'], 'date' => "$debut-10-1$k"]);
            foreach ($inscrits as $j => $x) q('INSERT INTO notes (ecole_id, evaluation_id, eleve_id, note) VALUES (?, ?, ?, ?)', [$e, $ev, $x, [15.5, 12, 13.25, 17][($i + $k + $j) % 4]]);
        }
        q('INSERT INTO appreciations (ecole_id, eleve_id, periode_id, matiere_id, texte) VALUES (?, ?, ?, 0, ?)', [$e, $inscrits[0], $periode, 'Bon trimestre, continuez ainsi.']);
        Notes::changerEtat($dir, ['classe_id' => $cl[1], 'periode_id' => $periode, 'etat' => 'publie']);
        // Frais fictifs, échus à la rentrée : un règlement partiel montre un reçu et un impayé.
        $tarif = Frais::enregistrerFrais($dir, ['libelle' => 'Frais de démonstration', 'categorie' => 'scolarite', 'montant' => '1000', 'echeances' => 3, 'intervalle' => 3]);
        Frais::generer($dir, ['frais_id' => $tarif, 'cible' => 'classe', 'id' => $cl[1], 'premiere' => "$debut-09-05"]);
        Frais::encaisser($dir, ['eleve_id' => $inscrits[0], 'montant' => '500', 'mode' => 'especes', 'date' => date('Y-m-d')]);
        Annonces::publier($dir, ['cible' => 'ecole', 'cible_id' => 0, 'titre' => 'Réunion des parents (démonstration)', 'texte' => 'Ceci est une annonce fictive : réunion jeudi à 16 h en salle 1.']);
        Annonces::publier($dir, ['cible' => 'classe', 'cible_id' => $cl[1], 'titre' => 'Sortie de la 1AM A (démonstration)', 'texte' => 'Annonce fictive réservée à une classe.']);
    }
}
