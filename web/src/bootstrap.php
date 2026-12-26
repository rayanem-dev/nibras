<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Algiers');
foreach (['multisite_core', 'Detection', 'Sauvegardes', 'Comptes', 'Adaptateur', 'JawlaAdmin', 'Creneaux', 'Ecole', 'Temps', 'Notes', 'Frais', 'Annonces', 'Suivi', 'Demo'] as $f) require __DIR__ . '/' . $f . '.php';

const DELAI_GRACE = 15; // jours de lecture seule après la fin d'une licence (valeur à confirmer par le propriétaire)
const ROLES = ['direction', 'secretariat', 'enseignant', 'comptable', 'parent'];

/** Erreur montrée à l'utilisateur : un code, traduit par l'interface. */
final class Refus extends Exception
{
    public function __construct(public string $errCode, public int $http = 400) { parent::__construct($errCode); }
}

function conf(string $k, $defaut = null)
{
    static $c = null;
    if ($c === null) {
        $f = getenv('NIBRAS_CONFIG') ?: __DIR__ . '/config.php';
        $c = is_file($f) ? require $f : [];
    }
    return $c[$k] ?? $defaut;
}

function db(): PDO
{
    static $p = null;
    if (!$p) {
        $p = new PDO((string)conf('db_dsn'), (string)conf('db_user'), (string)conf('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $p;
}

function q(string $sql, array $p = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

function version_app(): string
{
    return (string)(json_decode((string)file_get_contents(__DIR__ . '/../version.json'), true)['version'] ?? '0');
}

/** Applique les migrations absentes. Renvoie leurs noms. */
function migrer(): array
{
    db()->exec('CREATE TABLE IF NOT EXISTS migrations (nom VARCHAR(100) NOT NULL PRIMARY KEY) ENGINE=InnoDB');
    $faites = q('SELECT nom FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
    $neuves = [];
    foreach (glob(__DIR__ . '/sql/*.sql') as $f) {
        if (in_array(basename($f), $faites, true)) continue;
        $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents($f));
        foreach (preg_split('/;\s*$/m', $sql) as $ordre) if (trim($ordre) !== '') db()->exec($ordre);
        q('INSERT INTO migrations (nom) VALUES (?)', [basename($f)]);
        $neuves[] = basename($f);
    }
    return $neuves;
}

function journal(?int $ecole, ?int $utilisateur, string $action, string $cible = ''): void
{
    q('INSERT INTO journal_acces (le, ecole_id, utilisateur_id, action, cible) VALUES (?, ?, ?, ?, ?)',
        [date('Y-m-d H:i:s'), $ecole, $utilisateur, $action, mb_substr($cible, 0, 80)]);
}

Sauvegardes::hote(new AdaptateurNibras());
