<?php
// Copier en config.php (ignoré par Git) sur l'hébergement. Le workflow de publication le produit depuis les secrets GitHub.
return [
    'db_dsn' => 'mysql:host=localhost;dbname=NOM_DE_LA_BASE;charset=utf8mb4',
    'db_user' => '',
    'db_pass' => '',
    'app_url' => 'https://nibras.jawladev.com',
    'install_key' => '',          // 32 caractères au moins ; nécessaire à la première installation seulement
    'jawla_admin_key' => '',      // clé de la console, 32 caractères au moins (vide : la console ne répond pas)
    'backup_key' => '',           // clé de chiffrement des sauvegardes, 32 caractères au moins
    'data_dir' => __DIR__ . '/../data',
    'mail_from' => 'nibras@jawladev.com',
];
