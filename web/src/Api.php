<?php
declare(strict_types=1);

/** Actions de l'interface. Le serveur vérifie session, rôle et licence à chaque appel ; l'écran ne fait que masquer. */
final class Api
{
    /** action => [droit, écrit des données] ; droit : public, connecte, membre (rôle vérifié ensuite), bureau (direction ou secrétariat), direction, editeur */
    const ACTIONS = [
        'moi' => ['public', false], 'connexion' => ['public', false], 'detecter' => ['public', false], 'oublie' => ['public', false], 'motdepasse' => ['public', false],
        'deconnexion' => ['connecte', false], 'changerMotDePasse' => ['connecte', false],
        'comptes' => ['direction', false], 'compteCreer' => ['direction', true], 'compteModifier' => ['direction', true], 'compteLien' => ['direction', true],
        'ecoleModifier' => ['direction', true], 'journal' => ['direction', false],
        'sauvegardes' => ['direction', false], 'sauvegarder' => ['direction', false], 'sauvegardeFichier' => ['direction', false], 'restaurer' => ['direction', true],
        'chiffres' => ['bureau', false], 'liste' => ['membre', false], 'enregistrer' => ['bureau', true], 'supprimer' => ['bureau', true], 'comptesLies' => ['bureau', false],
        'eleves' => ['membre', false], 'dossier' => ['membre', false], 'eleveEnregistrer' => ['bureau', true], 'eleveSupprimer' => ['direction', true],
        'responsableEnregistrer' => ['bureau', true], 'responsableRetirer' => ['bureau', true], 'importer' => ['bureau', true], 'exporter' => ['direction', false],
        'demoRole' => ['connecte', false],
        'grille' => ['membre', false], 'creneauEnregistrer' => ['bureau', true], 'creneauSupprimer' => ['bureau', true], 'tempsRegler' => ['direction', true],
        'seances' => ['membre', false], 'appel' => ['membre', false], 'appelEnregistrer' => ['membre', true],
        'notesContexte' => ['membre', false], 'notesClasse' => ['membre', false], 'evaluation' => ['membre', false], 'evaluationEnregistrer' => ['membre', true], 'evaluationSupprimer' => ['membre', true],
        'notesSaisir' => ['membre', true], 'appreciations' => ['membre', false], 'appreciationsEnregistrer' => ['membre', true], 'notesEtat' => ['direction', true], 'notesRegler' => ['direction', true],
        'bulletins' => ['membre', false], 'bulletin' => ['membre', false],
        'fraisContexte' => ['membre', false], 'fraisEnregistrer' => ['membre', true], 'fraisSupprimer' => ['membre', true], 'fraisRegler' => ['direction', true], 'echeancierGenerer' => ['membre', true],
        'compteEleve' => ['membre', false], 'remise' => ['direction', true], 'echeanceSupprimer' => ['membre', true], 'encaisser' => ['membre', true], 'recu' => ['membre', false], 'recuAnnuler' => ['membre', true], 'impayes' => ['membre', false],
        'annonces' => ['membre', false], 'annoncePublier' => ['membre', true], 'annonceRetirer' => ['membre', true],
        'suivi' => ['membre', false], 'statistiques' => ['membre', false], 'motifProposer' => ['membre', true],
        'absences' => ['bureau', false], 'justifier' => ['bureau', true], 'cartes' => ['bureau', true], 'carteRenouveler' => ['bureau', true],
        'ecoles' => ['editeur', false], 'ecoleCreer' => ['editeur', true], 'ecoleLicence' => ['editeur', true], 'ecoleLien' => ['editeur', true],
    ];

    public static function executer(string $action, array $b): array
    {
        if (!isset(self::ACTIONS[$action])) throw new Refus('action', 404);
        [$droit, $ecrit] = self::ACTIONS[$action];
        $u = self::utilisateur();
        if ($droit !== 'public') {
            if (!$u) throw new Refus('session', 401);
            if ($droit === 'editeur' && $u['ecole_id'] !== null) throw new Refus('interdit', 403);
            if ($droit === 'direction' && $u['ecole_id'] !== null && !in_array('direction', $u['roles'], true)) throw new Refus('interdit', 403);
            if ($droit === 'bureau' && !array_intersect($u['roles'], ['direction', 'secretariat'])) throw new Refus('interdit', 403);
            if ($droit === 'membre' && $u['ecole_id'] === null) throw new Refus('interdit', 403); // l'éditeur ne lit aucune donnée d'élève
            if ($u['ecole_id'] !== null && in_array($action, Demo::BLOQUEES, true) && Demo::est($u['ecole_id'])) throw new Refus('demo', 403);
            if ($u['ecole_id'] !== null && !in_array($action, ['deconnexion', 'changerMotDePasse'], true)) {
                $etat = Comptes::licence($u['ecole_id'])['state'];
                if ($etat === 'suspendu') throw new Refus('suspendu', 403);
                if ($etat === 'grace' && $ecrit) throw new Refus('lecture_seule', 403);
            }
        }
        return self::$action($b, $u);
    }

    private static function utilisateur(): ?array
    {
        if (empty($_SESSION['uid'])) return null;
        $u = q('SELECT id, ecole_id, identifiant, nom, mot_de_passe FROM utilisateurs WHERE id = ? AND actif = 1', [$_SESSION['uid']])->fetch();
        // Un mot de passe changé ailleurs ferme les autres sessions.
        if (!$u || !hash_equals((string)($_SESSION['empreinte'] ?? ''), hash('sha256', (string)$u['mot_de_passe']))) {
            $_SESSION = [];
            return null;
        }
        unset($u['mot_de_passe']);
        $u['id'] = (int)$u['id'];
        $u['ecole_id'] = $u['ecole_id'] === null ? null : (int)$u['ecole_id'];
        $u['roles'] = q('SELECT role FROM roles_utilisateur WHERE utilisateur_id = ?', [$u['id']])->fetchAll(PDO::FETCH_COLUMN);
        return $u;
    }

    private static function ouvrir(int $id): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = $id;
        $_SESSION['empreinte'] = hash('sha256', (string)q('SELECT mot_de_passe FROM utilisateurs WHERE id = ?', [$id])->fetchColumn());
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        q('UPDATE utilisateurs SET derniere_connexion = ? WHERE id = ?', [date('Y-m-d H:i:s'), $id]);
    }

    /** Refuse après $max essais en 15 minutes pour une même clé. */
    private static function limiter(string $cle, int $max): string
    {
        $c = hash('sha256', $cle);
        q('DELETE FROM tentatives WHERE le < ?', [date('Y-m-d H:i:s', time() - 900)]);
        if ((int)q('SELECT COUNT(*) FROM tentatives WHERE cle = ?', [$c])->fetchColumn() >= $max) throw new Refus('trop', 429);
        q('INSERT INTO tentatives (cle, le) VALUES (?, ?)', [$c, date('Y-m-d H:i:s')]);
        return $c;
    }

    private static function ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); }

    private static function chercher(string $code, string $identifiant): ?array
    {
        $identifiant = mb_strtolower(trim($identifiant));
        $code = strtoupper(trim($code));
        $u = $code === 'ADMIN'
            ? q('SELECT * FROM utilisateurs WHERE ecole_id IS NULL AND identifiant = ? AND actif = 1', [$identifiant])->fetch()
            : q('SELECT u.* FROM utilisateurs u JOIN ecoles e ON e.id = u.ecole_id WHERE e.code = ? AND u.identifiant = ? AND u.actif = 1', [$code, $identifiant])->fetch();
        return $u ?: null;
    }

    // ----- public -----
    private static function moi(array $b, ?array $u): array
    {
        $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
        $r = ['csrf' => $_SESSION['csrf'], 'version' => version_app(), 'utilisateur' => null];
        if ($u) {
            $ecole = $u['ecole_id'] === null ? null : q('SELECT code, nom FROM ecoles WHERE id = ?', [$u['ecole_id']])->fetch();
            $l = $u['ecole_id'] === null ? null : Comptes::licence($u['ecole_id']);
            $r['utilisateur'] = ['id' => $u['id'], 'nom' => $u['nom'], 'identifiant' => $u['identifiant'], 'roles' => $u['roles'], 'editeur' => $u['ecole_id'] === null,
                'espace' => $ecole['code'] ?? 'ADMIN', 'ecole' => $ecole['nom'] ?? null,
                'demo' => ($ecole['code'] ?? '') === Demo::CODE,
                'licence' => $l ? ['etat' => $l['state'], 'fin' => $l['end'], 'jours' => $l['days_left']] : null];
        }
        return $r;
    }

    private static function connexion(array $b): array
    {
        $code = strtoupper(trim((string)($b['code'] ?? '')));
        $ident = mb_strtolower(trim((string)($b['identifiant'] ?? '')));
        $c = self::limiter("cx|$code|$ident|" . self::ip(), 8);
        self::limiter('cxip|' . self::ip(), 60);
        if ($code === Demo::CODE) Demo::preparer(); // nouvelle journée : la démonstration repart de zéro
        $u = self::chercher($code, $ident);
        // Même durée de calcul que le compte existe ou non.
        $hash = $u['mot_de_passe'] ?? null;
        $ok = password_verify((string)($b['mot_de_passe'] ?? ''), $hash ?: '$2y$10$usesomesillystringforsalt0000000000000000000000000000');
        if (!$u || !$hash || !$ok) throw new Refus('identifiants', 401);
        q('DELETE FROM tentatives WHERE cle = ?', [$c]);
        self::ouvrir((int)$u['id']);
        journal($u['ecole_id'] === null ? null : (int)$u['ecole_id'], (int)$u['id'], 'connexion');
        return self::moi([], self::utilisateur());
    }

    private static function detecter(array $b): array
    {
        if (!Detection::limiter((new AdaptateurNibras())->dossierDonnees() . '/detection', self::ip())) throw new Refus('trop', 429);
        $liste = [];
        foreach (q('SELECT id, code, nom FROM ecoles') as $e) if ($e['code'] !== Demo::CODE) $liste[] = ['code' => $e['code'], 'nom' => $e['nom'], 'suspendu' => Comptes::licence((int)$e['id'])['state'] === 'suspendu'];
        return ['ecole' => Detection::detecter($liste, mb_substr((string)($b['texte'] ?? ''), 0, 80))];
    }

    private static function oublie(array $b): array
    {
        self::limiter('mdp|' . self::ip(), 5);
        $code = strtoupper(trim((string)($b['code'] ?? '')));
        $u = self::chercher($code, (string)($b['identifiant'] ?? ''));
        if ($u && $u['email']) Comptes::envoyer($u['email'], $code, Comptes::lien((int)$u['id'], 2));
        return []; // même réponse dans tous les cas : rien n'est révélé
    }

    private static function motdepasse(array $b): array
    {
        self::limiter('lien|' . self::ip(), 20);
        $id = Comptes::choisirMotDePasse((string)($b['jeton'] ?? ''), (string)($b['mot_de_passe'] ?? ''));
        $u = q('SELECT u.identifiant, u.ecole_id, e.code FROM utilisateurs u LEFT JOIN ecoles e ON e.id = u.ecole_id WHERE u.id = ?', [$id])->fetch();
        journal($u['ecole_id'] === null ? null : (int)$u['ecole_id'], $id, 'mot_de_passe');
        return ['code' => $u['code'] ?? 'ADMIN', 'identifiant' => $u['identifiant']];
    }

    // ----- connecté -----
    private static function deconnexion(): array
    {
        $_SESSION = [];
        session_regenerate_id(true);
        return [];
    }

    private static function changerMotDePasse(array $b, array $u): array
    {
        self::limiter('chg|' . $u['id'], 8);
        $hash = (string)q('SELECT mot_de_passe FROM utilisateurs WHERE id = ?', [$u['id']])->fetchColumn();
        if (!password_verify((string)($b['ancien'] ?? ''), $hash)) throw new Refus('ancien', 422);
        Comptes::verifierMdp((string)($b['nouveau'] ?? ''));
        q('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?', [password_hash((string)$b['nouveau'], PASSWORD_DEFAULT), $u['id']]);
        self::ouvrir($u['id']);
        journal($u['ecole_id'], $u['id'], 'mot_de_passe');
        return ['csrf' => $_SESSION['csrf']];
    }

    // ----- direction (l'école vient toujours de la session, jamais de la requête) -----
    private static function ecole(array $u): int
    {
        if ($u['ecole_id'] === null) throw new Refus('interdit', 403);
        return $u['ecole_id'];
    }

    private static function comptes(array $b, array $u): array
    {
        $e = self::ecole($u);
        $roles = [];
        foreach (q('SELECT utilisateur_id, role FROM roles_utilisateur WHERE ecole_id = ?', [$e]) as $r) $roles[$r['utilisateur_id']][] = $r['role'];
        $l = q('SELECT id, identifiant, nom, email, actif, mot_de_passe IS NOT NULL AS active_mdp, derniere_connexion FROM utilisateurs WHERE ecole_id = ? ORDER BY nom', [$e])->fetchAll();
        foreach ($l as &$c) $c['roles'] = $roles[$c['id']] ?? [];
        return ['comptes' => $l];
    }

    private static function compteCreer(array $b, array $u): array
    {
        $e = self::ecole($u);
        [$id, $jeton] = Comptes::creer($e, (string)($b['identifiant'] ?? ''), (string)($b['nom'] ?? ''), $b['email'] ?? null, (array)($b['roles'] ?? []));
        journal($e, $u['id'], 'compte_cree', 'u' . $id);
        $code = (string)q('SELECT code FROM ecoles WHERE id = ?', [$e])->fetchColumn();
        return ['lien' => Comptes::url($jeton), 'envoye' => Comptes::envoyer(Comptes::email($b['email'] ?? null), $code, $jeton)];
    }

    private static function compteModifier(array $b, array $u): array
    {
        $e = self::ecole($u);
        Comptes::modifier($e, (int)($b['id'] ?? 0), (array)($b['roles'] ?? []), !empty($b['actif']), $u['id']);
        journal($e, $u['id'], 'compte_modifie', 'u' . (int)$b['id']);
        return [];
    }

    private static function compteLien(array $b, array $u): array
    {
        $e = self::ecole($u);
        $c = q('SELECT id FROM utilisateurs WHERE id = ? AND ecole_id = ? AND actif = 1', [(int)($b['id'] ?? 0), $e])->fetch();
        if (!$c) throw new Refus('introuvable', 404);
        journal($e, $u['id'], 'lien_cree', 'u' . $c['id']);
        return ['lien' => Comptes::url(Comptes::lien((int)$c['id']))];
    }

    private static function ecoleModifier(array $b, array $u): array
    {
        $e = self::ecole($u);
        q('UPDATE ecoles SET nom = ?, contact_email = ? WHERE id = ?', [Comptes::texte((string)($b['nom'] ?? ''), 2, 150, 'nom'), Comptes::email($b['email'] ?? null), $e]);
        journal($e, $u['id'], 'ecole_modifiee');
        return [];
    }

    private static function journal(array $b, array $u): array
    {
        $e = self::ecole($u);
        return ['journal' => q('SELECT j.le, j.action, j.cible, u.nom FROM journal_acces j LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id AND u.ecole_id = j.ecole_id WHERE j.ecole_id = ? ORDER BY j.id DESC LIMIT 200', [$e])->fetchAll()];
    }

    /** Espace de l'utilisateur : « ADMIN » pour l'éditeur, sinon le code de son école. */
    private static function espace(array $u): string
    {
        return $u['ecole_id'] === null ? 'ADMIN' : (string)q('SELECT code FROM ecoles WHERE id = ?', [$u['ecole_id']])->fetchColumn();
    }

    private static function sauvegardes(array $b, array $u): array { return ['sauvegardes' => Sauvegardes::lister(self::espace($u))]; }

    private static function sauvegarder(array $b, array $u): array
    {
        self::limiter('sauv|' . self::espace($u), 6);
        $s = Sauvegardes::creer(self::espace($u), 'manuelle', $u['identifiant']);
        journal($u['ecole_id'], $u['id'], 'sauvegarde', $s['id']);
        return ['sauvegarde' => $s];
    }

    private static function sauvegardeFichier(array $b, array $u): array
    {
        $f = Sauvegardes::fichier((string)($b['id'] ?? ''), self::espace($u));
        journal($u['ecole_id'], $u['id'], 'telechargement', (string)$b['id']);
        return ['fichier' => $f];
    }

    private static function restaurer(array $b, array $u): array
    {
        $r = Sauvegardes::restaurer((string)($b['id'] ?? ''), self::espace($u), (string)($b['confirme'] ?? ''), $u['identifiant']);
        journal($u['ecole_id'], $u['id'], 'restauration', (string)$b['id']);
        return ['restauration' => $r];
    }

    // ----- école : structure, élèves (l'école vient de la session) -----
    private static function chiffres(array $b, array $u): array { return Ecole::chiffres(self::ecole($u)); }

    private static function liste(array $b, array $u): array
    {
        // Lecture de la structure : direction, secrétariat, enseignant. Les autres rôles n'en ont pas besoin.
        if (!array_intersect($u['roles'], ['direction', 'secretariat', 'enseignant'])) throw new Refus('interdit', 403);
        $nom = (string)($b['liste'] ?? '');
        if (in_array($nom, ['enseignants', 'disponibilites'], true) && !array_intersect($u['roles'], ['direction', 'secretariat'])) throw new Refus('interdit', 403); // coordonnées : bureau seulement
        return ['lignes' => Ecole::lister(self::ecole($u), $nom)];
    }

    /** Comptes qu'on peut relier à une fiche (nom et identifiant seulement). */
    private static function comptesLies(array $b, array $u): array
    {
        $role = in_array($b['role'] ?? '', ['enseignant', 'parent'], true) ? $b['role'] : 'enseignant';
        return ['comptes' => q('SELECT u.id, u.nom, u.identifiant FROM utilisateurs u JOIN roles_utilisateur r ON r.utilisateur_id = u.id AND r.role = ? WHERE u.ecole_id = ? AND u.actif = 1 ORDER BY u.nom', [$role, self::ecole($u)])->fetchAll()];
    }

    private static function enregistrer(array $b, array $u): array
    {
        $e = self::ecole($u);
        $nom = (string)($b['liste'] ?? '');
        self::reglageDirection($u, $nom);
        // Relier un compte à une fiche ouvre l'accès à des données d'élèves : réservé à la direction.
        if ($nom === 'enseignants' && !in_array('direction', $u['roles'], true)) {
            $b['utilisateur_id'] = (string)q('SELECT utilisateur_id FROM enseignants WHERE id = ? AND ecole_id = ?', [(int)($b['id'] ?? 0), $e])->fetchColumn();
        }
        $id = Ecole::enregistrer($e, $nom, $b);
        journal($e, $u['id'], 'structure', $nom . ':' . $id);
        return ['id' => $id];
    }

    private static function supprimer(array $b, array $u): array
    {
        $e = self::ecole($u);
        self::reglageDirection($u, (string)($b['liste'] ?? ''));
        Ecole::supprimer($e, (string)($b['liste'] ?? ''), (int)($b['id'] ?? 0));
        journal($e, $u['id'], 'structure', $b['liste'] . ':' . (int)$b['id']);
        return [];
    }

    private static function reglageDirection(array $u, string $liste): void
    {
        if (in_array($liste, ['periodes', 'types_eval'], true) && !in_array('direction', $u['roles'], true)) throw new Refus('interdit', 403);
    }

    private static function eleves(array $b, array $u): array { self::ecole($u); return ['eleves' => Ecole::eleves($u)]; }

    private static function dossier(array $b, array $u): array { self::ecole($u); return Ecole::dossier($u, (int)($b['id'] ?? 0)); }

    private static function eleveEnregistrer(array $b, array $u): array
    {
        $e = self::ecole($u);
        $id = Ecole::enregistrerEleve($e, $b);
        journal($e, $u['id'], 'eleve_enregistre', 'eleve:' . $id);
        return ['id' => $id];
    }

    private static function eleveSupprimer(array $b, array $u): array
    {
        $e = self::ecole($u);
        $code = self::espace($u);
        if ($code === Demo::CODE) throw new Refus('demo', 403);
        Ecole::supprimerEleve($e, (int)($b['id'] ?? 0), (string)($b['confirme'] ?? ''), $code, $u['identifiant']);
        journal($e, $u['id'], 'eleve_supprime', 'eleve:' . (int)$b['id']);
        return [];
    }

    private static function responsableEnregistrer(array $b, array $u): array
    {
        $e = self::ecole($u);
        Ecole::enregistrerResponsable($u, (int)($b['eleve_id'] ?? 0), $b);
        journal($e, $u['id'], 'responsable', 'eleve:' . (int)$b['eleve_id']);
        return [];
    }

    private static function responsableRetirer(array $b, array $u): array
    {
        $e = self::ecole($u);
        Ecole::retirerResponsable($e, (int)($b['eleve_id'] ?? 0), (int)($b['id'] ?? 0));
        journal($e, $u['id'], 'responsable', 'eleve:' . (int)$b['eleve_id']);
        return [];
    }

    private static function importer(array $b, array $u): array
    {
        $e = self::ecole($u);
        $r = Ecole::importer($u, (string)($b['csv'] ?? ''), !empty($b['appliquer']));
        if ($r['applique']) journal($e, $u['id'], 'import', (string)$r['total']);
        return $r;
    }

    private static function exporter(array $b, array $u): array
    {
        $e = self::ecole($u);
        $id = empty($b['id']) ? null : (int)$b['id'];
        $d = Ecole::exporter($e, $id);
        journal($e, $u['id'], 'export', $id ? 'eleve:' . $id : 'ecole');
        return ['donnees' => $d];
    }

    /** Démonstration : « Voir en tant que » sans se reconnecter. */
    private static function demoRole(array $b, array $u): array
    {
        if ($u['ecole_id'] === null || !Demo::est($u['ecole_id'])) throw new Refus('interdit', 403);
        $x = self::chercher(Demo::CODE, Demo::COMPTES[(string)($b['role'] ?? '')] ?? 'demo');
        if (!$x) throw new Refus('introuvable', 404);
        self::ouvrir((int)$x['id']);
        return self::moi([], self::utilisateur());
    }

    // ----- emploi du temps et présences -----
    private static function grille(array $b, array $u): array { self::ecole($u); return Temps::grille($u); }

    private static function creneauEnregistrer(array $b, array $u): array
    {
        $e = self::ecole($u);
        $r = Temps::enregistrerCreneau($e, $b);
        journal($e, $u['id'], 'emploi', 'creneau:' . $r['id']);
        return $r;
    }

    private static function creneauSupprimer(array $b, array $u): array
    {
        $e = self::ecole($u);
        Temps::supprimerCreneau($e, (int)($b['id'] ?? 0));
        journal($e, $u['id'], 'emploi', 'creneau:' . (int)$b['id']);
        return [];
    }

    private static function tempsRegler(array $b, array $u): array
    {
        $e = self::ecole($u);
        Temps::regler($e, $b);
        journal($e, $u['id'], 'emploi', 'reglages');
        return [];
    }

    private static function seances(array $b, array $u): array
    {
        self::ecole($u);
        $date = empty($b['date']) ? date('Y-m-d') : Comptes::date((string)$b['date']);
        return ['date' => $date, 'aujourdhui' => date('Y-m-d'), 'seances' => $date > date('Y-m-d') ? [] : Temps::seances($u, $date)];
    }

    private static function appel(array $b, array $u): array { self::ecole($u); return Temps::appel($u, $b); }

    private static function appelEnregistrer(array $b, array $u): array { self::ecole($u); Temps::enregistrerAppel($u, $b); return []; }

    private static function absences(array $b, array $u): array
    {
        $au = empty($b['au']) ? date('Y-m-d') : (string)$b['au'];
        $du = empty($b['du']) ? date('Y-m-d', strtotime('-30 days')) : (string)$b['du'];
        return ['du' => $du, 'au' => $au, 'absences' => Temps::absences(self::ecole($u), $du, $au)];
    }

    private static function justifier(array $b, array $u): array { self::ecole($u); Temps::justifier($u, $b); return []; }

    private static function cartes(array $b, array $u): array { return ['cartes' => Temps::cartes(self::ecole($u), (int)($b['classe_id'] ?? 0))]; }

    private static function carteRenouveler(array $b, array $u): array
    {
        $e = self::ecole($u);
        Temps::renouvelerCarte($e, (int)($b['eleve_id'] ?? 0));
        journal($e, $u['id'], 'carte', 'eleve:' . (int)$b['eleve_id']);
        return [];
    }

    // ----- notes et bulletins -----
    private static function notesContexte(array $b, array $u): array { self::ecole($u); return Notes::contexte($u); }
    private static function notesClasse(array $b, array $u): array { self::ecole($u); return Notes::vueClasse($u, $b); }
    private static function evaluation(array $b, array $u): array { self::ecole($u); return Notes::evaluation($u, (int)($b['id'] ?? 0)); }

    private static function evaluationEnregistrer(array $b, array $u): array
    {
        $e = self::ecole($u);
        $id = Notes::enregistrerEvaluation($u, $b);
        journal($e, $u['id'], 'evaluation', 'evaluation:' . $id);
        return ['id' => $id];
    }

    private static function evaluationSupprimer(array $b, array $u): array
    {
        $e = self::ecole($u);
        Notes::supprimerEvaluation($u, (int)($b['id'] ?? 0));
        journal($e, $u['id'], 'evaluation', 'evaluation:' . (int)$b['id']);
        return [];
    }

    private static function notesSaisir(array $b, array $u): array { self::ecole($u); Notes::saisir($u, $b); return []; }
    private static function appreciations(array $b, array $u): array { self::ecole($u); return Notes::appreciations($u, $b); }
    private static function appreciationsEnregistrer(array $b, array $u): array { self::ecole($u); Notes::enregistrerAppreciations($u, $b); return []; }
    private static function notesEtat(array $b, array $u): array { self::ecole($u); Notes::changerEtat($u, $b); return []; }

    private static function notesRegler(array $b, array $u): array
    {
        $e = self::ecole($u);
        Notes::regler($e, $b);
        journal($e, $u['id'], 'notes_reglages');
        return [];
    }

    private static function bulletins(array $b, array $u): array { self::ecole($u); return ['bulletins' => Notes::bulletinsPublies($u)]; }
    private static function bulletin(array $b, array $u): array { self::ecole($u); return Notes::bulletin($u, (int)($b['eleve_id'] ?? 0), (int)($b['periode_id'] ?? 0)); }

    // ----- frais (les rôles sont vérifiés dans Frais) -----
    private static function fraisContexte(array $b, array $u): array { self::ecole($u); return Frais::contexte($u); }
    private static function fraisRegler(array $b, array $u): array { self::ecole($u); Frais::regler($u, $b); return []; }

    private static function fraisEnregistrer(array $b, array $u): array
    {
        $e = self::ecole($u);
        $id = Frais::enregistrerFrais($u, $b);
        journal($e, $u['id'], 'tarif', 'frais:' . $id);
        return ['id' => $id];
    }

    private static function fraisSupprimer(array $b, array $u): array
    {
        $e = self::ecole($u);
        Frais::supprimerFrais($u, (int)($b['id'] ?? 0));
        journal($e, $u['id'], 'tarif', 'frais:' . (int)$b['id']);
        return [];
    }

    private static function echeancierGenerer(array $b, array $u): array
    {
        $e = self::ecole($u);
        $n = Frais::generer($u, $b);
        journal($e, $u['id'], 'echeancier', 'frais:' . (int)$b['frais_id'] . ' eleves:' . $n);
        return ['eleves' => $n];
    }

    private static function compteEleve(array $b, array $u): array { self::ecole($u); return Frais::compte($u, (int)($b['eleve_id'] ?? 0)); }

    private static function remise(array $b, array $u): array
    {
        $e = self::ecole($u);
        journal($e, $u['id'], 'remise', 'eleve:' . Frais::remise($u, $b));
        return [];
    }

    private static function echeanceSupprimer(array $b, array $u): array
    {
        $e = self::ecole($u);
        journal($e, $u['id'], 'echeance_supprimee', 'eleve:' . Frais::supprimerEcheance($u, (int)($b['id'] ?? 0)));
        return [];
    }

    private static function encaisser(array $b, array $u): array { self::ecole($u); return ['id' => Frais::encaisser($u, $b)]; }
    private static function recu(array $b, array $u): array { self::ecole($u); return Frais::recu($u, (int)($b['id'] ?? 0)); }
    private static function recuAnnuler(array $b, array $u): array { self::ecole($u); Frais::annulerRecu($u, $b); return []; }
    private static function impayes(array $b, array $u): array { self::ecole($u); return Frais::impayes($u); }

    // ----- annonces, suivi des parents, statistiques -----
    private static function annonces(array $b, array $u): array { self::ecole($u); return Annonces::lister($u); }

    private static function annoncePublier(array $b, array $u): array
    {
        $e = self::ecole($u);
        $id = Annonces::publier($u, $b);
        journal($e, $u['id'], 'annonce', 'annonce:' . $id);
        return ['id' => $id];
    }

    private static function annonceRetirer(array $b, array $u): array
    {
        $e = self::ecole($u);
        Annonces::retirer($u, (int)($b['id'] ?? 0));
        journal($e, $u['id'], 'annonce_retiree', 'annonce:' . (int)$b['id']);
        return [];
    }

    private static function suivi(array $b, array $u): array { self::ecole($u); return Suivi::enfants($u); }
    private static function statistiques(array $b, array $u): array { self::ecole($u); return Suivi::statistiques($u, (int)($b['periode_id'] ?? 0)); }
    private static function motifProposer(array $b, array $u): array { self::ecole($u); Temps::proposerMotif($u, $b); return []; }

    // ----- éditeur : clients et licences, aucune donnée d'élève -----
    private static function ecoles(): array
    {
        $l = q('SELECT e.id, e.code, e.nom, e.contact_email, (SELECT COUNT(*) FROM utilisateurs u WHERE u.ecole_id = e.id AND u.actif = 1) AS utilisateurs FROM ecoles e WHERE e.code <> \'DEMO\' ORDER BY e.nom')->fetchAll();
        foreach ($l as &$e) {
            $x = Comptes::licence((int)$e['id']);
            $e += ['etat' => $x['state'], 'type' => $x['type'], 'fin' => $x['end']];
        }
        return ['ecoles' => $l];
    }

    private static function ecoleCreer(array $b, array $u): array
    {
        [$id, $code, $jeton] = Comptes::creerEcole((string)($b['nom'] ?? ''), $b['email'] ?? null, (int)($b['jours'] ?? 0));
        journal(null, $u['id'], 'ecole_creee', $code);
        return ['code' => $code, 'lien' => Comptes::url($jeton), 'envoye' => Comptes::envoyer(Comptes::email($b['email'] ?? null), $code, $jeton)];
    }

    private static function ecoleLicence(array $b, array $u): array
    {
        // « operation » : le champ « action » désigne déjà l'appel.
        $operation = (string)($b['operation'] ?? '');
        Comptes::actionLicence((int)($b['id'] ?? 0), ['action' => $operation] + $b);
        journal(null, $u['id'], 'licence', (int)$b['id'] . ' ' . $operation);
        return [];
    }

    private static function ecoleLien(array $b, array $u): array
    {
        $c = q("SELECT u.id FROM utilisateurs u JOIN roles_utilisateur r ON r.utilisateur_id = u.id AND r.role = 'direction' WHERE u.ecole_id = ? AND u.actif = 1 ORDER BY u.id LIMIT 1", [(int)($b['id'] ?? 0)])->fetch();
        if (!$c) throw new Refus('introuvable', 404);
        journal((int)$b['id'], null, 'lien_editeur', 'u' . $c['id']); // visible dans le journal de l'école
        return ['lien' => Comptes::url(Comptes::lien((int)$c['id']))];
    }
}
