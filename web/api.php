<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
    require __DIR__ . '/src/bootstrap.php';
    require __DIR__ . '/src/Api.php';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_name('nibras');
    session_set_cookie_params(['httponly' => true, 'secure' => $https, 'samesite' => 'Lax', 'path' => '/']);
    ini_set('session.use_strict_mode', '1');
    session_start();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new Refus('methode', 405);
    $b = json_decode((string)file_get_contents('php://input', false, null, 0, 262144), true); // 256 Ko : un import CSV de 500 lignes
    if (!is_array($b)) throw new Refus('corps', 400);
    $action = is_string($b['action'] ?? null) ? $b['action'] : '';
    // Seules ces listes sont admises ; toute autre valeur est simple.
    $listes = ['compteCreer' => 'roles', 'compteModifier' => 'roles', 'tempsRegler' => 'jours', 'appelEnregistrer' => 'presences', 'notesSaisir' => 'notes', 'appreciationsEnregistrer' => 'textes'];
    foreach ($b as $k => $v) if (!is_scalar($v) && $v !== null && $k !== ($listes[$action] ?? '')) throw new Refus('corps', 400);
    // Anti-CSRF : tout appel sauf la lecture de la session porte le jeton de la session.
    if ($action !== 'moi' && !hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF'] ?? "\0"))) throw new Refus('session', 401);
    echo json_encode(['ok' => true] + Api::executer($action, $b), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Refus $e) {
    http_response_code($e->http);
    echo json_encode(['ok' => false, 'err' => $e->errCode]);
} catch (Throwable $e) {
    $sauv = class_exists('SauvegardesErreur', false) && $e instanceof SauvegardesErreur;
    if (!$sauv) error_log('nibras : ' . $e->getMessage());
    http_response_code($sauv ? 409 : 500);
    echo json_encode(['ok' => false, 'err' => $sauv ? 'sauv_' . strtolower((string)$e->errCode) : 'serveur']);
}
