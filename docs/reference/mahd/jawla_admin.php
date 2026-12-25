<?php
declare(strict_types=1);
/* API d'administration JawlaDev — LECTURE SEULE, version 1.
   Routes : GET /jawla-admin/v1/ping et /clients (lecture) ; POST /evaluation et /licence (actions, contrat v2, X-JD-Idem) — voir public/jawla-admin.php.
   Indépendante de l'authentification et du compte suprême de l'application : pas de session ; la lecture n'écrit rien en base, les actions passent par les fonctions de licence de l'application.
   Clé : variable d'environnement JAWLA_ADMIN_KEY (≥ 32 caractères), ou à défaut la clé 'jawla_admin_key' du config.php du SERVEUR (jamais dans le dépôt).
   Le suivi (nonces, limite d'appels, journal) est écrit dans storage/jawla/ (fichiers, jamais dans la base). */

const JD_TIME_TOLERANCE = 120;     // secondes
const JD_NONCE_KEEP = 300;         // 5 minutes
const JD_RATE_PER_MIN = 30;
const JD_MAX_CLIENTS = 2000;

function jd_key(array $cfg): string
{
    $k = getenv('JAWLA_ADMIN_KEY');
    if (!is_string($k) || $k === '') $k = (string)($_SERVER['JAWLA_ADMIN_KEY'] ?? $_ENV['JAWLA_ADMIN_KEY'] ?? '');
    if ($k === '') $k = (string)($cfg['jawla_admin_key'] ?? '');
    return strlen($k) >= 32 ? $k : '';
}
function jd_dir(): string { $d = dirname(__DIR__) . '/storage/jawla'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
function jd_log(string $result, string $path, string $extra = ''): void
{
    $f = jd_dir() . '/calls.log';
    if (is_file($f) && filesize($f) > 524288) { $t = (string)file_get_contents($f); file_put_contents($f, substr($t, (int)(strlen($t) / 2)), LOCK_EX); }   // garde la seconde moitié
    @file_put_contents($f, gmdate('c') . ' ' . $result . ' ' . preg_replace('/[^A-Za-z0-9_\/.-]/', '', $path) . ($extra !== '' ? ' ' . preg_replace('/[^A-Za-z0-9_=. -]/', '', $extra) : '') . "\n", FILE_APPEND | LOCK_EX);
}
function jd_out(int $code, ?array $body = null): never
{
    http_response_code($code);
    header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Content-Type: application/json; charset=utf-8');
    echo $body === null ? '{}' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
/** 30 appels par minute et par adresse (les appels refusés comptent aussi : freine les essais de clé). */
function jd_rate_ok(): bool
{
    $f = jd_dir() . '/rate.json'; $fh = @fopen($f, 'c+'); if (!$fh) return true;
    flock($fh, LOCK_EX); $d = json_decode((string)stream_get_contents($fh), true); $min = (int)floor(time() / 60);
    if (!is_array($d) || ($d['m'] ?? 0) !== $min) $d = ['m' => $min, 'c' => []];
    $ip = substr(hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '')), 0, 16); $d['c'][$ip] = (int)($d['c'][$ip] ?? 0) + 1;
    if (count($d['c']) > 5000) $d['c'] = [$ip => $d['c'][$ip]];
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($d)); flock($fh, LOCK_UN); fclose($fh);
    return $d['c'][$ip] <= JD_RATE_PER_MIN;
}
/** Vérifie la signature HMAC puis consomme le nonce (usage unique, 5 minutes). true = requête authentifiée. */
function jd_verify(string $key, string $method, string $path, string $body): bool
{
    $t = (int)($_SERVER['HTTP_X_JD_TIME'] ?? 0); $n = (string)($_SERVER['HTTP_X_JD_NONCE'] ?? ''); $s = (string)($_SERVER['HTTP_X_JD_SIG'] ?? '');
    if ($t <= 0 || abs(time() - $t) > JD_TIME_TOLERANCE || !preg_match('/^[a-f0-9]{16,64}$/', $n) || !preg_match('/^[a-f0-9]{64}$/', $s)) return false;
    $expected = hash_hmac('sha256', $method . "\n" . $path . "\n" . $t . "\n" . $n . "\n" . hash('sha256', $body), $key);
    if (!hash_equals($expected, $s)) return false;
    $fh = @fopen(jd_dir() . '/nonces.json', 'c+'); if (!$fh) return false;
    flock($fh, LOCK_EX); $d = json_decode((string)stream_get_contents($fh), true); $now = time(); $d = is_array($d) ? $d : [];
    foreach ($d as $k => $at) if ($now - (int)$at > JD_NONCE_KEEP) unset($d[$k]);
    $fresh = !isset($d[$n]); if ($fresh) $d[$n] = $now;
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($d)); flock($fh, LOCK_UN); fclose($fh);
    return $fresh;
}
function jd_version(): string { $j = json_decode((string)@file_get_contents(__DIR__ . '/../public/version.json'), true); return (string)($j['version'] ?? ''); }

/** États de l'application → contrat : actif | essai | grace | lecture_seule | suspendu | expire | archive. */
function jd_status(array $st): string
{
    return match ($st['state']) { 'essai' => 'essai', 'grace' => 'grace', 'suspendu' => (($st['reason'] ?? '') === 'expire' ? 'expire' : 'suspendu'), default => 'actif' };
}
/** Liste des clients (lecture seule). Seuls les champs du contrat sont construits ici : rien d'autre ne peut sortir. */
function jd_clients(PDO $pdo, string $today, ?int $only = null): array
{
    require_once __DIR__ . '/multisite_core.php';
    $all = fn(string $sql) => $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    $grace = 7; try { $g = $all("SELECT v FROM ms_config WHERE k='grace_jours'"); if ($g) $grace = max(0, (int)$g[0]['v']); } catch (Throwable $e) {}
    $sites = []; try { foreach ($all('SELECT * FROM ms_sites') as $r) $sites[(int)$r['creche_id']] = $r; } catch (Throwable $e) {}
    $pay = []; try { foreach ($all('SELECT p.creche_id, p.months, p.period_from FROM ms_payments p JOIN (SELECT creche_id, MAX(id) mid FROM ms_payments GROUP BY creche_id) m ON m.mid=p.id') as $r) $pay[(int)$r['creche_id']] = $r; } catch (Throwable $e) {}
    $nUsers = []; try { foreach ($all("SELECT creche_id, COUNT(*) n FROM users WHERE creche_id IS NOT NULL AND role<>'super' AND active=1 GROUP BY creche_id") as $r) $nUsers[(int)$r['creche_id']] = (int)$r['n']; } catch (Throwable $e) {}
    $demo = []; try { foreach ($all("SELECT creche_id FROM users WHERE email='demo' AND creche_id IS NOT NULL") as $r) $demo[(int)$r['creche_id']] = true; } catch (Throwable $e) {}
    $mail = [];
    try { $rowsD = $all("SELECT creche_id, email, contact_email FROM users WHERE role='director' AND active=1 AND creche_id IS NOT NULL ORDER BY id"); }
    catch (Throwable $e) { try { $rowsD = $all("SELECT creche_id, email, NULL contact_email FROM users WHERE role='director' AND active=1 AND creche_id IS NOT NULL ORDER BY id"); } catch (Throwable $e2) { $rowsD = []; } }
    foreach ($rowsD as $r) { $c = (int)$r['creche_id']; if (isset($mail[$c])) continue; foreach ([$r['contact_email'] ?? '', $r['email'] ?? ''] as $m) if (filter_var((string)$m, FILTER_VALIDATE_EMAIL)) { $mail[$c] = (string)$m; break; } }
    $last = []; try { foreach ($all("SELECT creche_id, MAX(created_at) at FROM activity_log WHERE action='login' GROUP BY creche_id") as $r) $last[(int)$r['creche_id']] = (string)$r['at']; } catch (Throwable $e) {}
    $out = [];
    foreach ($all('SELECT id, name, active, created_at FROM creches' . ($only !== null ? ' WHERE id=' . (int)$only : '') . ' ORDER BY id LIMIT ' . JD_MAX_CLIENTS) as $c) {
        $id = (int)$c['id']; if (isset($demo[$id])) continue;   // la démonstration publique n'est pas un client
        $site = $sites[$id] ?? null; $st = ms_compute($site, $today, $grace, (bool)$c['active']);
        $type = 'autre'; $debut = null; $fin = null;
        if ($site) {
            if (($site['statut'] ?? '') === 'essai' || (!$site['licence_fin'] && $site['essai_fin'])) { $type = 'essai'; $debut = $site['created_at'] ? substr((string)$site['created_at'], 0, 10) : null; $fin = $site['essai_fin'] ?: null; }
            elseif ($site['licence_fin']) { $type = isset($pay[$id]) ? (((int)$pay[$id]['months'] >= 12) ? 'annuel' : 'mensuel') : (in_array($site['licence_type'] ?? '', ['mensuel', 'annuel'], true) ? $site['licence_type'] : 'mensuel'); $debut = !empty($pay[$id]['period_from']) ? (string)$pay[$id]['period_from'] : null; $fin = (string)$site['licence_fin']; }
        }
        $out[] = ['id' => (string)$id, 'nom' => (string)$c['name'], 'contact_email' => $mail[$id] ?? null,
            'licence' => ['type' => $type, 'debut' => $debut, 'fin' => $fin, 'statut' => jd_status($st)],
            'utilisateurs' => $nUsers[$id] ?? 0, 'limite_utilisateurs' => null, 'modules' => null,
            'cree' => $c['created_at'] ? substr((string)$c['created_at'], 0, 10) : null,
            'derniere_connexion' => !empty($last[$id]) ? date('c', strtotime($last[$id])) : null];
    }
    return $out;
}
/* ---------- Actions (contrat v2) : POST /evaluation et POST /licence ----------
   Elles chargent le noyau de l'application (bootstrap : base, e-mails, fonctions de licence) mais jamais l'authentification :
   la seule porte d'entrée est la signature. Une action = un client ; aucune suppression. */

function jd_date_ok(mixed $d): bool { return is_string($d) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); }
function jd_int(mixed $v, int $min, int $max): ?int
{
    if (is_string($v) && preg_match('/^\d{1,6}$/', $v)) $v = (int)$v;
    return is_int($v) && $v >= $min && $v <= $max ? $v : null;
}
function jd_err(int $code, string $err): array { return [$code, ['ok' => false, 'err' => $err]]; }
function jd_one(int $cid): ?array { $l = jd_clients(db(), ms_today(), $cid); return $l[0] ?? null; }
/** Jeux de textes de l'invitation (langue par défaut de l'application). */
function jd_invite_text(string $lang, string $name, string $url, int $days): array
{
    return match ($lang) {
        'ar' => ['مهد : دعوة لبدء الفترة التجريبية', "مرحبا،\n\nتم إنشاء فضاء «{$name}» لفترة تجريبية مدتها {$days} يوما.\nلاختيار كلمة المرور وفتح حسابكم افتحوا هذا الرابط (صالح لمدة 7 أيام، يُستعمل مرة واحدة):\n{$url}\n\nإذا لم تطلبوا هذا، تجاهلوا الرسالة."],
        'en' => ['Mahd: invitation to start your trial', "Hello,\n\nThe space “{$name}” has been created for a {$days}-day trial.\nTo choose your password and open your account, use this link (valid 7 days, single use):\n{$url}\n\nIf you did not ask for this, ignore this message."],
        default => ['Mahd : invitation pour commencer votre essai', "Bonjour,\n\nL'espace « {$name} » a été créé pour un essai de {$days} jours.\nPour choisir votre mot de passe et ouvrir votre compte, utilisez ce lien (valable 7 jours, à usage unique) :\n{$url}\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message."],
    };
}
function jd_do_evaluation(array $b): array
{
    $nom = isset($b['nom']) && is_string($b['nom']) ? trim(preg_replace('/\s+/u', ' ', $b['nom'])) : '';
    $mail = isset($b['contact_email']) && is_string($b['contact_email']) ? trim($b['contact_email']) : '';
    $jours = jd_int($b['jours'] ?? null, 1, 60);
    if ($nom === '' || mb_strlen($nom) > 120 || preg_match('/[\x00-\x1f<>]/', $nom) || !filter_var($mail, FILTER_VALIDATE_EMAIL) || strlen($mail) > 150 || strtolower($mail) === 'demo' || $jours === null) return jd_err(422, 'valeurs');
    if (val('SELECT id FROM users WHERE email=?', [$mail])) return jd_err(409, 'email_existant');
    $pdo = db(); $pdo->beginTransaction();
    try {
        q('INSERT INTO creches (name) VALUES (?)', [$nom]); $cid = (int)$pdo->lastInsertId(); cr_assign_slug($cid, $nom);
        q("INSERT INTO users (creche_id,name,email,password_hash,role) VALUES (?,?,?,?, 'director')", [$cid, $nom, $mail, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);   // mot de passe inconnu de tous : l'accès passe par le lien
        $uid = (int)$pdo->lastInsertId();
        q('INSERT INTO settings (creche_id,k,v) VALUES (?,?,?)', [$cid, 'sections', 'Bébés, Petits, Moyens, Grands']);
        ms_site_create($cid, 'essai', $jours);
        $raw = bin2hex(random_bytes(24));
        q('INSERT INTO password_resets (user_id,token_hash,expires_at,ip_hash) VALUES (?,?,DATE_ADD(NOW(), INTERVAL 168 HOUR),?)', [$uid, hash('sha256', $raw), ms_ip_hash()]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('Mahd jawla-admin evaluation: ' . $e->getMessage()); return jd_err(500, 'erreur'); }
    ms_audit('jawla_evaluation', $jours . ' j', $cid, $uid);
    $url = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('reset', ['t' => $raw]);
    [$subj, $text] = jd_invite_text((string)($GLOBALS['cfg']['default_lang'] ?? 'fr'), $nom, $url, $jours);
    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:14px;color:#1D2B3A;max-width:520px;margin:auto;padding:14px" dir="' . (($GLOBALS['cfg']['default_lang'] ?? 'fr') === 'ar' ? 'rtl' : 'ltr') . '">' . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</div>';
    $err = mail_send($mail, $subj, $html, $text);
    if ($err !== null) error_log('Mahd jawla-admin invitation: ' . $err);
    return [200, ['ok' => true, 'client' => jd_one($cid), 'invitation' => $err === null ? 'envoyee' : 'echec']];
}
function jd_do_licence(array $b): array
{
    $id = $b['id'] ?? null; $act = $b['action'] ?? null;
    if (!is_string($id) && !is_int($id)) return jd_err(422, 'id');
    if (!is_string($act)) return jd_err(422, 'action');
    $cid = (int)$id; $c = (string)$cid === (string)$id ? row('SELECT id, active FROM creches WHERE id=?', [$cid]) : null;
    if (!$c || val("SELECT id FROM users WHERE creche_id=? AND email='demo' LIMIT 1", [$cid])) return jd_err(404, 'client');
    $site = ms_site($cid); $today = ms_today();
    $st = ms_compute($site, $today, (int)ms_cfg('grace_jours'), (bool)$c['active']);
    $manual = $st['state'] === 'suspendu' && ($st['reason'] ?? '') === 'manual';
    $kind = !$site ? 'aucun' : ((($site['statut'] ?? '') === 'essai' || (!$site['licence_fin'] && $site['essai_fin'])) ? 'essai' : ($site['licence_fin'] ? 'paye' : 'aucun'));
    $col = $kind === 'essai' ? 'essai_fin' : 'licence_fin';
    $max = ms_add_days($today, 5 * 366);
    switch ($act) {
        case 'prolonger':
            $n = jd_int($b['jours'] ?? null, 1, 365); if ($n === null) return jd_err(422, 'jours');
            if ($manual) return jd_err(409, 'suspendu'); if ($kind === 'aucun') return jd_err(409, 'sans_licence');
            $new = ms_trial_after_extension($site[$col] ?? null, $today, $n);
            q("UPDATE ms_sites SET $col=? WHERE creche_id=?", [$new, $cid]); ms_audit('jawla_prolonger', '+' . $n . ' j -> ' . $new, $cid);
            break;
        case 'fin':
            $d = $b['date'] ?? null; if (!jd_date_ok($d) || $d < $today || $d > $max) return jd_err(422, 'date');
            if ($manual) return jd_err(409, 'suspendu'); if ($kind === 'aucun') return jd_err(409, 'sans_licence');
            q("UPDATE ms_sites SET $col=? WHERE creche_id=?", [$d, $cid]); ms_audit('jawla_fin', $d, $cid);
            break;
        case 'suspendre':
            if ($st['state'] === 'suspendu') return jd_err(409, $manual ? 'deja_suspendu' : 'expire');
            ms_suspend($cid, true); ms_audit('jawla_suspendre', '', $cid);
            break;
        case 'reactiver':
            if (!$manual) return jd_err(409, $st['state'] === 'suspendu' ? 'expire' : 'non_suspendu');
            ms_suspend($cid, false); ms_audit('jawla_reactiver', '', $cid);
            break;
        case 'convertir':
            $type = $b['type'] ?? null; $fin = $b['fin'] ?? null; $lim = $b['limite_utilisateurs'] ?? null;
            if (!in_array($type, ['mensuel', 'annuel'], true) || !jd_date_ok($fin) || $fin <= $today || $fin > $max) return jd_err(422, 'valeurs');
            if ($lim !== null && jd_int($lim, 1, 100000) === null) return jd_err(422, 'limite_utilisateurs');   // Mahd n'a pas de limite d'utilisateurs : valeur contrôlée puis ignorée
            if ($manual) return jd_err(409, 'suspendu'); if ($kind !== 'essai') return jd_err(409, 'deja_payant');
            q("UPDATE ms_sites SET statut='actif', licence_fin=?, essai_fin=NULL WHERE creche_id=?", [$fin, $cid]);
            try { q('UPDATE ms_sites SET licence_type=? WHERE creche_id=?', [$type, $cid]); } catch (Throwable $e) { /* colonne pas encore migrée : le type restera « mensuel » */ }
            q('UPDATE creches SET active=1 WHERE id=?', [$cid]); ms_audit('jawla_convertir', $type . ' -> ' . $fin, $cid);
            break;
        default: return jd_err(422, 'action');
    }
    return [200, ['ok' => true, 'client' => jd_one($cid)]];
}
/** POST /sauvegarde {espace|"tous", type?} : lance une sauvegarde (règle commune JawlaDev, cœur src/sauvegardes.php). */
function jd_do_sauvegarde(array $b): array
{
    $esp = trim((string)($b['espace'] ?? '')); $type = (string)($b['type'] ?? 'auto');
    if ($esp === '' || !in_array($type, ['auto', 'manuelle'], true)) return jd_err(400, 'corps');
    $tous = strtolower($esp) === 'tous'; $cibles = $tous ? array_keys(Sauvegardes::espaces()) : [strtoupper($esp)];
    if (!$tous && !isset(Sauvegardes::espaces()[$cibles[0]])) return jd_err(404, 'espace');
    $faites = []; $echecs = [];
    foreach ($cibles as $c) { try { $faites[] = Sauvegardes::creer((string)$c, $type, 'console'); } catch (Throwable $e) { error_log('Mahd jawla-admin sauvegarde ' . $c . ' : ' . $e->getMessage()); $echecs[] = ['espace' => (string)$c, 'err' => 'echec']; } }
    if (!$faites) return [500, ['ok' => false, 'err' => 'echec', 'echecs' => $echecs]];
    return [200, ['ok' => true, 'sauvegardes' => $faites, 'echecs' => $echecs]];
}
/** POST /restauration {id, espace, confirme} : un seul espace ; refus si le fichier n'appartient pas à l'espace cible. */
function jd_do_restauration(array $b): array
{
    $id = (string)($b['id'] ?? ''); $esp = strtoupper(trim((string)($b['espace'] ?? ''))); $conf = (string)($b['confirme'] ?? '');
    if ($id === '' || $esp === '' || $esp === 'TOUS' || $conf === '') return jd_err(400, 'corps');
    try { $r = Sauvegardes::restaurer($id, $esp, $conf, 'console'); }
    catch (SauvegardesErreur $e) { return jd_err(['INTROUVABLE' => 404, 'ESPACE' => 409, 'ALTEREE' => 409, 'CONFIRMATION' => 400, 'SCHEMA' => 422][$e->errCode] ?? 400, strtolower($e->errCode)); }
    return [200, ['ok' => true, 'restauration' => ['espace' => $esp, 'id' => $id] + $r]];
}
/** Charge l'application sans session pour les routes qui touchent à la base. */
function jd_boot(): void { require_once __DIR__ . '/bootstrap.php'; if (session_status() === PHP_SESSION_ACTIVE) session_destroy(); header_remove('Set-Cookie'); @set_time_limit(0); }
/** Exécute une action une seule fois par X-JD-Idem : un rejeu (même corps) renvoie le résultat déjà obtenu sans rien refaire. */
function jd_idem_run(string $idem, string $sig, callable $fn): array
{
    $fh = @fopen(jd_dir() . '/idem.json', 'c+'); if (!$fh) return jd_err(500, 'erreur');
    flock($fh, LOCK_EX); $d = json_decode((string)stream_get_contents($fh), true); $d = is_array($d) ? $d : []; $now = time();
    foreach ($d as $k => $e) if ($now - (int)($e['t'] ?? 0) > 30 * 86400) unset($d[$k]);
    if (isset($d[$idem])) { $e = $d[$idem]; flock($fh, LOCK_UN); fclose($fh); return ($e['h'] ?? '') === $sig ? [(int)$e['code'], (array)$e['body']] : jd_err(409, 'idem_reutilise'); }
    [$code, $body] = $fn();
    if ($code >= 200 && $code < 300) { $d[$idem] = ['t' => $now, 'h' => $sig, 'code' => $code, 'body' => $body]; ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($d)); }
    flock($fh, LOCK_UN); fclose($fh);
    return [$code, $body];
}
function jd_post(string $path, string $rawBody): never
{
    $idem = (string)($_SERVER['HTTP_X_JD_IDEM'] ?? '');
    if (!preg_match('/^[a-f0-9]{16,64}$/', $idem)) { jd_log('400', $path, 'idem=absent'); [$c, $b] = jd_err(400, 'idem'); jd_out($c, $b); }
    $b = json_decode($rawBody, true);
    if (!is_array($b) || $b === [] || array_is_list($b)) { jd_log('400', $path, 'idem=' . $idem); [$c, $r] = jd_err(400, 'corps'); jd_out($c, $r); }
    require_once __DIR__ . '/bootstrap.php';
    if (session_status() === PHP_SESSION_ACTIVE) { session_destroy(); } header_remove('Set-Cookie');   // aucune session pour cette route
    $isEval = str_ends_with($path, '/evaluation'); $isSauv = str_ends_with($path, '/sauvegarde'); $isRest = str_ends_with($path, '/restauration');
    @set_time_limit(0);
    try {
        [$code, $body] = jd_idem_run($idem, hash('sha256', $path . "\n" . $rawBody), fn() => $isSauv ? jd_do_sauvegarde($b) : ($isRest ? jd_do_restauration($b) : ($isEval ? jd_do_evaluation($b) : jd_do_licence($b))));
    } catch (Throwable $e) { error_log('Mahd jawla-admin: ' . $e->getMessage()); [$code, $body] = jd_err(500, 'erreur'); }
    $cl = $body['client']['id'] ?? ($b['id'] ?? ''); $act = $isEval ? 'evaluation' : ($isSauv || $isRest ? (string)($b['espace'] ?? '') : (is_string($b['action'] ?? null) ? $b['action'] : ''));
    jd_log((string)$code, $path, 'action=' . $act . ' client=' . (is_scalar($cl) ? $cl : '') . ' idem=' . $idem);
    jd_out($code, $body);
}
/** Point d'entrée de la route : répond et termine. */
function jd_handle(): never
{
    $cfg = is_file(dirname(__DIR__) . '/config.php') ? (array)require dirname(__DIR__) . '/config.php' : [];
    date_default_timezone_set((string)($cfg['timezone'] ?? 'UTC'));
    $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH); $method = (string)($_SERVER['REQUEST_METHOD'] ?? '');
    if (empty($_SERVER['HTTPS']) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https') { jd_log('http', $path); jd_out(403); }
    $key = jd_key($cfg);
    if ($key === '') { jd_log('503', $path); jd_out(503); }
    if (!jd_rate_ok()) { jd_log('429', $path); jd_out(429); }
    $isPing = $path === '/jawla-admin/v1/ping'; $isClients = $path === '/jawla-admin/v1/clients';
    $isAction = $path === '/jawla-admin/v1/evaluation' || $path === '/jawla-admin/v1/licence' || $path === '/jawla-admin/v1/sauvegarde' || $path === '/jawla-admin/v1/restauration';
    $isSList = $path === '/jawla-admin/v1/sauvegardes'; $isSFile = (bool)preg_match('#^/jawla-admin/v1/sauvegardes/(S\d{14}[a-f0-9]{8})/fichier$#', $path, $mf);
    $isDl = $method === 'GET' && preg_match('#^/jawla-admin/v1/telechargement/([a-f0-9]{32})$#', $path, $md);
    if ($isDl) {   // lien signé à usage unique (5 minutes), HTTPS seulement : sans signature, le jeton fait foi
        jd_boot(); $f = Sauvegardes::fichierParJeton($md[1]);
        if (!$f) { jd_log('404', '/jawla-admin/v1/telechargement'); jd_out(404); }
        jd_log('200', '/jawla-admin/v1/telechargement');
        header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $f['nom'] . '"'); header('Content-Length: ' . strlen($f['octets'])); header('X-Content-SHA256: ' . $f['sha256']); header('Cache-Control: no-store');
        echo $f['octets']; exit;
    }
    if (!$isPing && !$isClients && !$isAction && !$isSList && !$isSFile) { jd_log('404', $path); jd_out(404); }
    if ($method !== ($isAction ? 'POST' : 'GET')) { jd_log('405', $path); jd_out(405); }
    $raw = (string)file_get_contents('php://input');
    if (!jd_verify($key, $method, $path, $raw)) { jd_log('401', $path); jd_out(401); }
    if ($isAction) jd_post($path, $raw);
    if ($isSList || $isSFile) {
        jd_boot();
        try {
            if ($isSFile) { $r = ['ok' => true] + Sauvegardes::lienFichier($mf[1]); }
            else $r = ['api' => 1, 'app' => 'mahd', 'version' => jd_version(), 'sauvegardes' => Sauvegardes::lister(), 'derniere_ok' => Sauvegardes::derniereOk(), 'prochaine' => Sauvegardes::prochaine()];
        } catch (SauvegardesErreur $e) { $c = $e->errCode === 'INTROUVABLE' ? 404 : 400; jd_log((string)$c, $path); jd_out($c, ['ok' => false, 'err' => strtolower($e->errCode ?: 'erreur')]); }
        catch (Throwable $e) { error_log('Mahd jawla-admin: ' . $e->getMessage()); jd_log('500', $path); jd_out(500); }
        jd_log('200', $path); jd_out(200, $r);
    }
    $head = ['api' => 1, 'app' => 'mahd', 'version' => jd_version()];
    if ($isPing) { jd_log('200', $path); jd_out(200, $head); }
    try {
        $pdo = new PDO("mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4", (string)$cfg['db_user'], (string)$cfg['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
        $clients = jd_clients($pdo, date('Y-m-d'));
    } catch (Throwable $e) { error_log('Mahd jawla-admin: ' . $e->getMessage()); jd_log('500', $path); jd_out(500); }
    jd_log('200', $path);
    jd_out(200, $head + ['generated' => date('c'), 'clients' => $clients]);
}
