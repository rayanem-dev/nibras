<?php
declare(strict_types=1);
/**
 * multisite — couche base de données et session (nécessite q/row/rows/val/db/user/cid/flash/redirect/url de l'application hôte).
 * Statuts d'un client (crèche) : essai (durée paramétrable) -> actif (forfait mensuel) -> grâce 7 j (lecture seule) -> suspendu.
 * Accès support : le super admin se connecte « à la place » d'un utilisateur ; journalisé ; bandeau de retour ; expire seul.
 */
require_once __DIR__ . '/multisite_core.php';

const MS_DEFAULTS = ['backup_jours' => '30', 'essai_jours' => '14', 'grace_jours' => '7', 'prix_defaut' => '5000', 'doc_kind' => 'recu', 'support_minutes' => '30',
    'editeur_nom' => 'JawlaDev', 'editeur_mentions' => '', 'contact_email' => 'mahd@jawladev.com', 'contact_whatsapp' => ''];

/* ---------- Réglages de l'éditeur (globaux, table ms_config) ---------- */
function ms_cfg(string $k): string
{
    $all = &$GLOBALS['ms_cfg_all'];
    if ($all === null) {
        try { $all = array_column(rows('SELECT k,v FROM ms_config'), 'v', 'k'); } catch (Throwable $e) { $all = []; }   // table pas encore migrée (déploiement avant migration)
    }
    return (string)($all[$k] ?? MS_DEFAULTS[$k] ?? '');
}
function ms_cfg_set(string $k, string $v): void
{
    if (!array_key_exists($k, MS_DEFAULTS)) return;
    q('INSERT INTO ms_config (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', [$k, $v]);
    $GLOBALS['ms_cfg_all'] = null;   // relire au prochain appel (la valeur change aussi dans la même requête)
}

/* ---------- État d'un client ---------- */
function ms_today(): string { return date('Y-m-d'); }
function ms_site(int $cid): ?array
{
    try { return row('SELECT * FROM ms_sites WHERE creche_id=?', [$cid]); } catch (Throwable $e) { return null; }   // table pas encore migrée : client actif sans limite
}
function ms_state(int $cid): array
{
    $c = row('SELECT active FROM creches WHERE id=?', [$cid]);
    return ms_compute(ms_site($cid), ms_today(), (int)ms_cfg('grace_jours'), (bool)($c['active'] ?? true));
}
/** Crée la ligne de suivi d'un nouveau client : en essai pour $days jours (défaut : réglage), ou actif. */
function ms_site_create(int $cid, string $statut = 'essai', ?int $days = null): void
{
    $days ??= (int)ms_cfg('essai_jours');
    q('INSERT INTO ms_sites (creche_id,statut,essai_fin) VALUES (?,?,?) ON DUPLICATE KEY UPDATE statut=VALUES(statut), essai_fin=VALUES(essai_fin)',
        [$cid, $statut, $statut === 'essai' ? ms_add_days(ms_today(), max(1, $days)) : null]);
}
function ms_price(int $cid): int
{
    $s = ms_site($cid);
    return (int)(($s['prix'] ?? null) ?: ms_cfg('prix_defaut'));
}

/* ---------- Journal d'accès ---------- */
function ms_in_support(): bool { return !empty($_SESSION['ms_real_uid']); }
function ms_audit(string $event, string $detail = '', ?int $cid = null, ?int $targetUser = null): void
{
    try {
        q('INSERT INTO ms_audit (real_user_id,target_user_id,creche_id,event,detail) VALUES (?,?,?,?,?)',
            [$_SESSION['ms_real_uid'] ?? ($_SESSION['uid'] ?? null), $targetUser, $cid, $event, $detail !== '' ? mb_substr($detail, 0, 255) : null]);
    } catch (Throwable $e) { /* le journal ne doit jamais bloquer l'application */ }
}

/* ---------- Accès support ---------- */
/** Début : réservé au super admin ; le compte cible garde SES droits (jamais ceux d'éditeur). */
function ms_support_start(int $targetUserId): bool
{
    if (!is_super() || ms_in_support()) return false;
    $t = row("SELECT * FROM users WHERE id=? AND active=1 AND role<>'super' AND creche_id IS NOT NULL", [$targetUserId]);
    if (!$t) return false;
    $_SESSION['ms_real_uid'] = (int)user()['id'];
    $_SESSION['ms_until'] = time() + max(5, (int)ms_cfg('support_minutes')) * 60;
    $_SESSION['ms_creche'] = (int)$t['creche_id'];
    $_SESSION['uid'] = (int)$t['id'];
    ms_audit('support_start', $t['name'] . ' <' . $t['email'] . '>', (int)$t['creche_id'], (int)$t['id']);
    return true;
}
/** Fin (retour à l'administration) ; $why = support_stop | support_expire. */
function ms_support_stop(string $why = 'support_stop'): void
{
    if (!ms_in_support()) return;
    $cid = (int)($_SESSION['ms_creche'] ?? 0);
    ms_audit($why, '', $cid, (int)($_SESSION['uid'] ?? 0));
    $_SESSION['uid'] = (int)$_SESSION['ms_real_uid'];
    $_SESSION['creche_id'] = $cid;   // le super revient sur la crèche qu'il dépannait
    unset($_SESSION['ms_real_uid'], $_SESSION['ms_until'], $_SESSION['ms_creche']);
}
/** À appeler tout en haut de chaque requête : coupe l'accès support expiré. */
function ms_support_tick(): void
{
    if (ms_in_support() && time() > (int)($_SESSION['ms_until'] ?? 0)) ms_support_stop('support_expire');
}

/* ---------- Verrou de licence (clients non super, hors accès support) ---------- */
/** Retourne l'état si l'accès doit être limité, sinon null. */
function ms_gate_state(): ?array
{
    if (!user() || is_super() || ms_in_support() || !cid()) return null;
    $s = ms_state(cid());
    return in_array($s['state'], ['grace', 'suspendu'], true) ? $s : null;
}

/* ---------- Paiements du forfait ---------- */
function ms_next_doc_no(string $kind): int
{
    return (int)val('SELECT COALESCE(MAX(doc_no),0)+1 FROM ms_payments WHERE doc_kind=?', [$kind]);
}
/** Enregistre un paiement : prolonge la licence, passe le client en actif, numérote le document (reçu ou facture, selon le réglage). */
function ms_payment_add(int $cid, int $amount, int $months, string $method, string $note = ''): ?int
{
    $c = row('SELECT * FROM creches WHERE id=?', [$cid]);
    if (!$c || $amount <= 0 || $months < 1 || $months > 36) return null;
    $site = ms_site($cid);
    $cur = $site && $site['statut'] === 'actif' ? ($site['licence_fin'] ?? null) : null;
    $lic = ms_license_after_payment($cur, ms_today(), $months);
    $kind = ms_cfg('doc_kind') === 'facture' ? 'facture' : 'recu';
    $method = in_array($method, ['cash', 'transfer', 'cheque'], true) ? $method : 'cash';
    q('INSERT INTO ms_payments (creche_id,creche_name,amount,months,paid_at,method,doc_kind,doc_no,period_from,period_to,note,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$cid, $c['name'], $amount, $months, ms_today(), $method, $kind, ms_next_doc_no($kind), $lic['from'], $lic['to'], $note !== '' ? $note : null, user()['id'] ?? null]);
    $id = (int)db()->lastInsertId();
    q("INSERT INTO ms_sites (creche_id,statut,licence_fin) VALUES (?, 'actif', ?) ON DUPLICATE KEY UPDATE statut='actif', licence_fin=VALUES(licence_fin), essai_fin=NULL", [$cid, $lic['to']]);
    q('UPDATE creches SET active=1 WHERE id=?', [$cid]);
    ms_audit('licence_paiement', $amount . ' DA / ' . $months . ' m -> ' . $lic['to'], $cid);
    return $id;
}
function ms_trial_extend(int $cid, int $days): bool
{
    if (!val('SELECT id FROM creches WHERE id=?', [$cid]) || $days < 1 || $days > 365) return false;
    $site = ms_site($cid);
    $cur = $site && $site['statut'] === 'essai' ? ($site['essai_fin'] ?? null) : null;
    $end = ms_trial_after_extension($cur, ms_today(), $days);
    q("INSERT INTO ms_sites (creche_id,statut,essai_fin) VALUES (?, 'essai', ?) ON DUPLICATE KEY UPDATE statut='essai', essai_fin=VALUES(essai_fin), licence_fin=NULL", [$cid, $end]);
    q('UPDATE creches SET active=1 WHERE id=?', [$cid]);
    ms_audit('essai_prolonge', '+' . $days . ' j -> ' . $end, $cid);
    return true;
}
function ms_suspend(int $cid, bool $on): void
{
    $site = ms_site($cid);
    if ($on) {
        q("INSERT INTO ms_sites (creche_id,statut) VALUES (?, 'suspendu') ON DUPLICATE KEY UPDATE statut='suspendu'", [$cid]);
        q('UPDATE creches SET active=0 WHERE id=?', [$cid]);
    } else {
        // réactivation : on revient à essai/actif selon ce qui est suivi ; sans date suivie -> actif sans limite
        $to = $site && $site['essai_fin'] && !$site['licence_fin'] ? 'essai' : 'actif';
        q('UPDATE ms_sites SET statut=? WHERE creche_id=?', [$to, $cid]);
        q('UPDATE creches SET active=1 WHERE id=?', [$cid]);
    }
    ms_audit($on ? 'suspendu' : 'reactive', '', $cid);
}

/* ---------- Demandes d'évaluation ---------- */
function ms_ip_hash(): string { return hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . ($GLOBALS['cfg']['deploy_token'] ?? '')); }
/** Enregistre une demande publique. Retourne '' si OK, sinon une clé d'erreur : invalid | duplicate | throttle. */
function ms_prospect_add(array $in): string
{
    $name = trim((string)($in['creche_name'] ?? '')); $contact = trim((string)($in['contact_name'] ?? ''));
    $email = trim((string)($in['email'] ?? '')); $phone = preg_replace('/[^\d+ ]/', '', (string)($in['phone'] ?? ''));
    if (($in['website'] ?? '') !== '') return '';   // champ piège (robots) : on fait semblant d'accepter
    if ($name === '' || $contact === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen(preg_replace('/\D/', '', $phone)) < 8) return 'invalid';
    if (val('SELECT COUNT(*) FROM ms_prospects WHERE ip_hash=? AND created_at > (NOW() - INTERVAL 1 HOUR)', [ms_ip_hash()]) >= 3) return 'throttle';
    $digits = preg_replace('/\D/', '', $phone);
    if (val("SELECT id FROM ms_prospects WHERE statut<>'refuse' AND (email=? OR REPLACE(REPLACE(phone,' ',''),'+','')=?) LIMIT 1", [$email, $digits])
        || val('SELECT id FROM users WHERE email=?', [$email])) return 'duplicate';
    q('INSERT INTO ms_prospects (creche_name,contact_name,email,phone,city,message,ip_hash) VALUES (?,?,?,?,?,?,?)',
        [mb_substr($name, 0, 150), mb_substr($contact, 0, 120), mb_substr($email, 0, 150), mb_substr($phone, 0, 30), mb_substr(trim((string)($in['city'] ?? '')), 0, 80) ?: null, mb_substr(trim((string)($in['message'] ?? '')), 0, 500) ?: null, ms_ip_hash()]);
    return '';
}
/** Valide une demande : crée la crèche en essai ($days jours) et son directeur ; retourne [creche_id, mot_de_passe_provisoire] (affiché une seule fois). */
function ms_prospect_convert(int $id, int $days): ?array
{
    $p = row("SELECT * FROM ms_prospects WHERE id=? AND statut='nouveau'", [$id]);
    if (!$p || val('SELECT id FROM users WHERE email=?', [$p['email']])) return null;
    $pw = '';
    foreach (str_split(bin2hex(random_bytes(10)), 2) as $i => $h) $pw .= 'abcdefghjkmnpqrstuvwxyz23456789'[hexdec($h) % 31];
    q('INSERT INTO creches (name, phone, address) VALUES (?,?,?)', [$p['creche_name'], $p['phone'], $p['city']]);
    $cid = (int)db()->lastInsertId(); cr_assign_slug($cid, (string)$p['creche_name']);
    q("INSERT INTO users (creche_id,name,email,password_hash,role) VALUES (?,?,?,?, 'director')", [$cid, $p['contact_name'], $p['email'], password_hash($pw, PASSWORD_DEFAULT)]);
    q('INSERT INTO settings (creche_id,k,v) VALUES (?,?,?)', [$cid, 'sections', 'Bébés, Petits, Moyens, Grands']);
    ms_site_create($cid, 'essai', $days);
    q("UPDATE ms_prospects SET statut='converti', creche_id=? WHERE id=?", [$cid, $id]);
    ms_audit('prospect_converti', $p['creche_name'], $cid);
    return [$cid, $pw];
}
