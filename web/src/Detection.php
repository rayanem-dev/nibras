<?php
/**
 * multisite / Detection : trouver l'entreprise pendant la saisie du code ou du nom à la connexion (applications multisites).
 * Extrait de Sijil 3.65 (php/src/Tenants.php). Fonctions pures : l'application fournit la liste de ses entreprises, rien d'autre n'est lu.
 *
 * Règles (décidées par le propriétaire, décembre 2026) :
 *  - on compare ce que l'utilisateur tape au CODE et au NOM de l'entreprise, sans accents, sans majuscules, sans formes juridiques
 *    (« sarl Setersud » donne SETERSUD) ;
 *  - au moins 3 caractères utiles ;
 *  - on ne répond que si UNE seule entreprise correspond (début du code ou du nom) ; un code exact l'emporte toujours ;
 *  - jamais de liste : sans correspondance unique, aucune information n'est donnée ;
 *  - les codes réservés (ADMIN, DEMO) et les entreprises suspendues ne sont jamais proposés ;
 *  - appels limités (60 par minute et par adresse) pour qu'on ne puisse pas parcourir l'annuaire.
 */
final class Detection {
    const LONGUEUR_MIN = 3;
    const FORMES = 'sarl|sarlu|eurl|spa|sas|snc|scs|ste|societe|entreprise|ets|etablissements?|groupe';

    private static function sansAccents(string $t): string {
        if (class_exists('Transliterator')) { $x = Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC'); if ($x) { $r = $x->transliterate($t); if (is_string($r)) return $r; } }
        $r = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t); return $r !== false ? $r : $t;
    }
    /** « SARL Société Étoile » -> « etoile » */
    public static function simplifier(string $t): string {
        $t = mb_strtolower(self::sansAccents($t));
        $t = preg_replace('/\b(' . self::FORMES . ')\b/u', ' ', $t);
        return preg_replace('/[^a-z0-9]/', '', $t);
    }
    /**
     * @param array $entreprises liste de ['code' => 'SETERSUD', 'nom' => 'SARL Setersud Services', 'suspendu' => false]
     * @return array|null ['code' => ..., 'nom' => ...] si une seule entreprise correspond, sinon null
     */
    public static function detecter(array $entreprises, string $saisie, array $reserves = ['ADMIN', 'DEMO']): ?array {
        $q = self::simplifier($saisie); if (strlen($q) < self::LONGUEUR_MIN) return null;
        $trouves = [];
        foreach ($entreprises as $e) {
            $code = strtoupper((string)($e['code'] ?? '')); if ($code === '' || in_array($code, $reserves, true) || !empty($e['suspendu'])) continue;
            if (strpos(self::simplifier($code), $q) === 0 || strpos(self::simplifier((string)($e['nom'] ?? '')), $q) === 0) $trouves[$code] = $e;
        }
        foreach ($trouves as $code => $e) if (self::simplifier($code) === $q) return ['code' => $code, 'nom' => (string)($e['nom'] ?? '')]; // code exact : prioritaire
        if (count($trouves) !== 1) return null;
        $code = array_key_first($trouves); return ['code' => $code, 'nom' => (string)($trouves[$code]['nom'] ?? '')];
    }
    /** Limite d'appels : true si l'appel est permis (compteur par adresse et par minute dans $dossier, à fermer au web). */
    public static function limiter(string $dossier, string $adresse, int $max = 60): bool {
        @mkdir($dossier, 0750, true);
        $f = $dossier . '/' . md5($adresse) . '-' . gmdate('YmdHi'); $n = (int)@file_get_contents($f) + 1; @file_put_contents($f, (string)$n);
        foreach (glob($dossier . '/*') ?: [] as $old) if (filemtime($old) < time() - 300) @unlink($old);
        return $n <= $max;
    }
}
