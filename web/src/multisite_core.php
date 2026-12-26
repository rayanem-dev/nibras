<?php
declare(strict_types=1);
/**
 * multisite — cœur sans dépendance (pas de base, pas de session) : calcul de l'état d'un client (crèche) et dates de licence.
 * Brique prévue pour `lib` (PHP/MySQL multi-clients) ; vocabulaire repris de `comptespreme` : client, essai, actif, suspendu.
 */

/** Ajoute $months mois calendaires à une date AAAA-MM-JJ (31 janvier + 1 mois = 28/29 février, jamais mars). */
function ms_add_months(string $date, int $months): string
{
    $d = new DateTimeImmutable($date);
    $day = (int)$d->format('j');
    $first = $d->modify('first day of this month')->modify(($months >= 0 ? '+' : '') . $months . ' months');
    return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), min($day, (int)$first->format('t')))->format('Y-m-d');
}
function ms_add_days(string $date, int $days): string
{
    return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
}
function ms_days_between(string $from, string $to): int
{
    return (int)(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a');
}

/**
 * État d'un client à la date $today.
 * $site = ligne ms_sites (ou null = client sans licence suivie : actif sans limite). $creche_active = creches.active.
 * Retour : state = essai | actif | grace (lecture seule) | suspendu ; end = date de fin suivie (ou null) ;
 *          days_left = jours restants (négatif en grâce) ; grace_end ; reason = manual | expire | null.
 */
function ms_compute(?array $site, string $today, int $graceDays, bool $crecheActive = true): array
{
    $out = ['state' => 'actif', 'end' => null, 'days_left' => null, 'grace_end' => null, 'reason' => null];
    if (!$crecheActive) return ['state' => 'suspendu', 'reason' => 'manual'] + $out;
    if (!$site) return $out;
    $statut = (string)($site['statut'] ?? 'actif');
    if ($statut === 'suspendu') return ['state' => 'suspendu', 'reason' => 'manual'] + $out;
    $end = $statut === 'essai' ? ($site['essai_fin'] ?? null) : ($site['licence_fin'] ?? null);
    $out['state'] = $statut;
    if (!$end) return $out;
    $out['end'] = $end;
    $left = ms_days_between($today, $end);
    $out['days_left'] = $left;
    if ($left >= 0) return $out;
    $out['grace_end'] = ms_add_days($end, $graceDays);
    if ($today <= $out['grace_end']) { $out['state'] = 'grace'; return $out; }
    $out['state'] = 'suspendu'; $out['reason'] = 'expire';
    return $out;
}

/** Nouvelle fin de licence après un paiement de $months mois : on repart de la fin actuelle si elle est encore à venir, sinon d'aujourd'hui. */
function ms_license_after_payment(?string $currentEnd, string $today, int $months): array
{
    $from = ($currentEnd && $currentEnd > $today) ? $currentEnd : $today;
    return ['from' => $from, 'to' => ms_add_months($from, $months)];
}

/** Nouvelle fin d'essai après une prolongation de $days jours (depuis la fin actuelle si à venir, sinon depuis aujourd'hui). */
function ms_trial_after_extension(?string $currentEnd, string $today, int $days): string
{
    return ms_add_days(($currentEnd && $currentEnd > $today) ? $currentEnd : $today, $days);
}
