<?php
// Serveur d'essai (php -S) : mêmes réécritures et en-têtes utiles que web/.htaccess.
$c = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$web = __DIR__ . '/../web';
if (str_starts_with($c, '/jawla-admin/v1/')) { require "$web/jawla-admin.php"; return true; }
if (preg_match('#^/(src|data)(/|$)#', $c) || str_starts_with(basename($c), '.')) { http_response_code(403); return true; }
if (preg_match('/content-security-policy "([^"]+)"/i', (string)file_get_contents("$web/.htaccess"), $m) && ($c === '/' || str_ends_with($c, '.html'))) {
    header('Content-Security-Policy: ' . $m[1]);
    header('Content-Type: text/html; charset=utf-8');
    readfile("$web/index.html");
    return true;
}
return false;
