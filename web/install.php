<?php
// Première installation et mises à niveau de la base. Protégé par « install_key » ; ne crée le compte éditeur que s'il n'en existe aucun.
declare(strict_types=1);
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'");
require __DIR__ . '/src/bootstrap.php';
$message = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $cle = (string)conf('install_key', '');
    if (strlen($cle) < 32 || !hash_equals($cle, (string)($_POST['cle'] ?? ''))) {
        sleep(1);
        http_response_code(403);
        $message = 'Clé refusée.';
    } else {
        try {
            $n = migrer();
            $message = 'Base à jour (' . count($n) . ' migration(s) appliquée(s)).';
            if (!q('SELECT 1 FROM utilisateurs WHERE ecole_id IS NULL')->fetch()) {
                $ident = mb_strtolower(trim((string)($_POST['identifiant'] ?? '')));
                $mdp = (string)($_POST['mot_de_passe'] ?? '');
                if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/', $ident)) throw new Refus('identifiant');
                Comptes::verifierMdp($mdp);
                q('INSERT INTO utilisateurs (ecole_id, identifiant, nom, mot_de_passe) VALUES (NULL, ?, ?, ?)', [$ident, 'Éditeur', password_hash($mdp, PASSWORD_DEFAULT)]);
                $message .= ' Compte éditeur créé : connectez-vous avec le code ADMIN.';
            }
        } catch (Refus $e) {
            $message .= ' Compte éditeur non créé : identifiant (3 caractères) ou mot de passe (10 caractères) trop court ou invalide.';
        }
    }
}
?><!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Nibras : installation</title>
<style>body{font-family:system-ui;max-width:26rem;margin:2rem auto;padding:0 1rem}input,button{display:block;width:100%;margin:.4rem 0 1rem;padding:.5rem;box-sizing:border-box}</style>
<h1>Installation de Nibras</h1><p role="status"><?= htmlspecialchars($message) ?></p>
<form method="post"><label>Clé d'installation<input type="password" name="cle" required></label>
<label>Identifiant du compte éditeur<input name="identifiant" autocomplete="username"></label>
<label>Mot de passe du compte éditeur (10 caractères au moins)<input type="password" name="mot_de_passe" autocomplete="new-password"></label>
<button>Installer ou mettre à niveau</button></form></html>
