<?php
declare(strict_types=1);
/* Route d'administration JawlaDev (lecture seule) : /jawla-admin/v1/ping et /jawla-admin/v1/clients — voir src/jawla_admin.php. N'utilise ni la session ni l'authentification de l'application. */
require __DIR__ . '/../src/jawla_admin.php';
jd_handle();
