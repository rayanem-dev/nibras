<?php
declare(strict_types=1);

/**
 * Chevauchement de créneaux, sans base ni dépendance (candidate à la brique commune avec Nadi).
 * Un créneau est [debut, fin[ en minutes : deux créneaux qui se touchent ne sont pas en conflit.
 * Une prestation : duree, avec un temps de pose facultatif [pose_debut, pose_debut + pose[ pendant lequel
 * l'employée est libre ; le poste (fauteuil, cabine) reste occupé du début à la fin.
 */
final class Creneaux
{
    /** @param list<array{duree:int,pose_debut?:int,pose?:int}> $lignes prestations enchaînées
     *  @return array{0:list<array{0:int,1:int}>,1:int} créneaux où l'employée est occupée, fin du rendez-vous */
    public static function occupation(int $debut, array $lignes): array
    {
        $occ = [];
        $t = $debut;
        foreach ($lignes as $l) {
            $d = (int) $l['duree'];
            $pose = (int) ($l['pose'] ?? 0);
            $pd = (int) ($l['pose_debut'] ?? 0);
            $parts = $pose > 0 ? [[$t, $t + $pd], [$t + $pd + $pose, $t + $d]] : [[$t, $t + $d]];
            foreach ($parts as [$a, $b]) {
                if ($b <= $a) continue;
                if ($occ && $occ[count($occ) - 1][1] >= $a) $occ[count($occ) - 1][1] = $b;
                else $occ[] = [$a, $b];
            }
            $t += $d;
        }
        return [$occ, $t];
    }

    /** @param list<array{0:int,1:int}> $a  @param list<array{0:int,1:int}> $b */
    public static function chevauche(array $a, array $b): bool
    {
        foreach ($a as [$a1, $a2]) foreach ($b as [$b1, $b2]) if ($a1 < $b2 && $b1 < $a2) return true;
        return false;
    }
}
