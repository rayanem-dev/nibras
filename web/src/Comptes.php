<?php
declare(strict_types=1);

/** Écoles, licences, comptes et liens à usage unique. Toute fonction « d'école » reçoit l'identifiant de l'école et filtre dessus. */
final class Comptes
{
    const MDP_MIN = 10;

    // ----- écoles et licences -----
    public static function licence(int $ecole): array
    {
        $s = q('SELECT * FROM ms_sites WHERE ecole_id = ?', [$ecole])->fetch() ?: null;
        return ms_compute($s, date('Y-m-d'), DELAI_GRACE) + ['type' => $s['licence_type'] ?? 'autre', 'debut' => $s['debut'] ?? null, 'limite' => $s['limite_utilisateurs'] ?? null];
    }

    public static function code(string $nom): string
    {
        $base = strtoupper(substr(Detection::simplifier($nom), 0, 12));
        if (strlen($base) < 3) $base = 'ECOLE';
        $code = $base;
        for ($i = 2; in_array($code, ['ADMIN', 'DEMO'], true) || q('SELECT 1 FROM ecoles WHERE code = ?', [$code])->fetch(); $i++) $code = $base . $i;
        return $code;
    }

    /** Crée une école en évaluation avec son compte « direction ». Renvoie [id, code, jeton d'invitation]. */
    public static function creerEcole(string $nom, ?string $email, int $jours): array
    {
        $nom = self::texte($nom, 2, 150, 'nom');
        $email = self::email($email);
        if ($jours < 1 || $jours > 60) throw new Refus('jours', 422);
        db()->beginTransaction();
        try {
            $code = self::code($nom);
            q('INSERT INTO ecoles (code, nom, contact_email) VALUES (?, ?, ?)', [$code, $nom, $email]);
            $id = (int)db()->lastInsertId();
            q('INSERT INTO ms_sites (ecole_id, statut, licence_type, debut, essai_fin) VALUES (?, ?, ?, ?, ?)',
                [$id, 'essai', 'essai', date('Y-m-d'), ms_add_days(date('Y-m-d'), $jours)]);
            $u = self::inserer($id, 'direction', 'Direction', $email, ['direction']);
            $jeton = self::lien($u);
            db()->commit();
            return [$id, $code, $jeton];
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
    }

    public static function actionLicence(int $ecole, array $b): void
    {
        $s = q('SELECT * FROM ms_sites WHERE ecole_id = ?', [$ecole])->fetch();
        if (!$s) throw new Refus('introuvable', 404);
        $champ = $s['licence_type'] === 'essai' ? 'essai_fin' : 'licence_fin';
        switch ((string)($b['action'] ?? '')) {
            case 'prolonger':
                $j = (int)($b['jours'] ?? 0);
                if ($j < 1 || $j > 1100) throw new Refus('jours', 422);
                q("UPDATE ms_sites SET $champ = ? WHERE ecole_id = ?", [ms_trial_after_extension($s[$champ], date('Y-m-d'), $j), $ecole]);
                break;
            case 'fin':
                q("UPDATE ms_sites SET $champ = ? WHERE ecole_id = ?", [self::date((string)($b['date'] ?? '')), $ecole]);
                break;
            case 'suspendre':
                q('UPDATE ms_sites SET statut = ? WHERE ecole_id = ?', ['suspendu', $ecole]);
                break;
            case 'reactiver':
                q('UPDATE ms_sites SET statut = ? WHERE ecole_id = ?', [$s['licence_type'] === 'essai' ? 'essai' : 'actif', $ecole]);
                break;
            case 'convertir':
                if ($s['licence_type'] !== 'essai') throw new Refus('deja_payant', 409);
                $type = (string)($b['type'] ?? '');
                $limite = isset($b['limite_utilisateurs']) ? (int)$b['limite_utilisateurs'] : null;
                if (!in_array($type, ['mensuel', 'annuel'], true) || ($limite !== null && $limite < 1)) throw new Refus('valeur', 422);
                q('UPDATE ms_sites SET statut = ?, licence_type = ?, licence_fin = ?, essai_fin = NULL, limite_utilisateurs = ? WHERE ecole_id = ?',
                    ['actif', $type, self::date((string)($b['fin'] ?? '')), $limite, $ecole]);
                break;
            default:
                throw new Refus('action', 400);
        }
    }

    // ----- comptes -----
    public static function creer(int $ecole, string $identifiant, string $nom, ?string $email, array $roles): array
    {
        $identifiant = mb_strtolower(trim($identifiant));
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/', $identifiant)) throw new Refus('identifiant', 422);
        $roles = self::roles($roles);
        $nom = self::texte($nom, 2, 120, 'nom');
        $email = self::email($email);
        $limite = self::licence($ecole)['limite'];
        if ($limite && (int)q('SELECT COUNT(*) FROM utilisateurs WHERE ecole_id = ? AND actif = 1', [$ecole])->fetchColumn() >= (int)$limite) throw new Refus('limite', 409);
        if (q('SELECT 1 FROM utilisateurs WHERE ecole_id = ? AND identifiant = ?', [$ecole, $identifiant])->fetch()) throw new Refus('existe', 409);
        $id = self::inserer($ecole, $identifiant, $nom, $email, $roles);
        return [$id, self::lien($id)];
    }

    private static function inserer(int $ecole, string $identifiant, string $nom, ?string $email, array $roles): int
    {
        q('INSERT INTO utilisateurs (ecole_id, identifiant, nom, email) VALUES (?, ?, ?, ?)', [$ecole, $identifiant, $nom, $email]);
        $id = (int)db()->lastInsertId();
        foreach ($roles as $r) q('INSERT INTO roles_utilisateur (ecole_id, utilisateur_id, role) VALUES (?, ?, ?)', [$ecole, $id, $r]);
        return $id;
    }

    private static function roles(array $roles): array
    {
        $r = array_values(array_unique(array_intersect(ROLES, $roles)));
        if (!$r) throw new Refus('roles', 422);
        return $r;
    }

    /** Modifie un compte de SON école ; il doit toujours rester une direction active. */
    public static function modifier(int $ecole, int $id, array $roles, bool $actif, int $auteur): void
    {
        $roles = self::roles($roles);
        db()->beginTransaction();
        try {
            if (!q('SELECT id FROM utilisateurs WHERE id = ? AND ecole_id = ? FOR UPDATE', [$id, $ecole])->fetch()) throw new Refus('introuvable', 404);
            if ($id === $auteur && (!$actif || !in_array('direction', $roles, true))) throw new Refus('soi_meme', 409);
            q('UPDATE utilisateurs SET actif = ? WHERE id = ? AND ecole_id = ?', [(int)$actif, $id, $ecole]);
            q('DELETE FROM roles_utilisateur WHERE utilisateur_id = ? AND ecole_id = ?', [$id, $ecole]);
            foreach ($roles as $r) q('INSERT INTO roles_utilisateur (ecole_id, utilisateur_id, role) VALUES (?, ?, ?)', [$ecole, $id, $r]);
            $n = (int)q("SELECT COUNT(*) FROM utilisateurs u JOIN roles_utilisateur r ON r.utilisateur_id = u.id AND r.role = 'direction' WHERE u.ecole_id = ? AND u.actif = 1", [$ecole])->fetchColumn();
            if ($n < 1) throw new Refus('derniere_direction', 409);
            if (!$actif) q('DELETE FROM liens WHERE utilisateur_id = ?', [$id]);
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
    }

    // ----- liens à usage unique (invitation, mot de passe oublié) : seule l'empreinte du jeton est stockée -----
    public static function lien(int $utilisateur, int $heures = 72): string
    {
        $jeton = bin2hex(random_bytes(24));
        q('DELETE FROM liens WHERE utilisateur_id = ?', [$utilisateur]);
        q('INSERT INTO liens (jeton, utilisateur_id, expire) VALUES (?, ?, ?)', [hash('sha256', $jeton), $utilisateur, date('Y-m-d H:i:s', time() + $heures * 3600)]);
        return $jeton;
    }

    public static function url(string $jeton): string
    {
        return rtrim((string)conf('app_url'), '/') . '/#/motdepasse/' . $jeton;
    }

    public static function choisirMotDePasse(string $jeton, string $mdp): int
    {
        self::verifierMdp($mdp);
        db()->beginTransaction();
        $l = q('SELECT utilisateur_id FROM liens WHERE jeton = ? AND expire > ? FOR UPDATE', [hash('sha256', $jeton), date('Y-m-d H:i:s')])->fetch();
        if (!$l) {
            db()->rollBack();
            throw new Refus('lien', 410);
        }
        q('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?', [password_hash($mdp, PASSWORD_DEFAULT), $l['utilisateur_id']]);
        q('DELETE FROM liens WHERE utilisateur_id = ?', [$l['utilisateur_id']]);
        db()->commit();
        return (int)$l['utilisateur_id'];
    }

    public static function envoyer(?string $email, string $code, string $jeton): bool
    {
        if (!$email || conf('mail_off')) return false;
        $url = self::url($jeton);
        $corps = "Nibras — code école : $code\nChoisissez votre mot de passe (lien valable une seule fois) :\n$url\n\n"
            . "Nibras — school code: $code\nChoose your password (single-use link):\n$url\n\n"
            . "نبراس — رمز المدرسة: $code\nاختر كلمة السر (رابط يُستعمل مرة واحدة):\n$url\n";
        return @mail($email, '=?UTF-8?B?' . base64_encode('Nibras : votre accès') . '?=', $corps,
            'From: ' . conf('mail_from', 'nibras@jawladev.com') . "\r\nContent-Type: text/plain; charset=utf-8\r\n");
    }

    // ----- contrôles -----
    public static function verifierMdp(string $mdp): void
    {
        if (mb_strlen($mdp) < self::MDP_MIN || strlen($mdp) > 72) throw new Refus('mdp_court', 422);
    }

    public static function texte(string $t, int $min, int $max, string $champ): string
    {
        $t = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $t) ?? '');
        if (mb_strlen($t) < $min || mb_strlen($t) > $max) throw new Refus($champ, 422);
        return $t;
    }

    public static function email(?string $e): ?string
    {
        $e = trim((string)$e);
        if ($e === '') return null;
        if (mb_strlen($e) > 150 || !filter_var($e, FILTER_VALIDATE_EMAIL)) throw new Refus('email', 422);
        return $e;
    }

    public static function date(string $d): string
    {
        $x = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        if (!$x || $x->format('Y-m-d') !== $d) throw new Refus('date', 422);
        return $d;
    }
}
