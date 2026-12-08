<?php
namespace App\Modele\Service;

use DateTimeImmutable;

/**
 * Calcul du taux d'occupation des chambres par service sur une période (US27).
 * Aucune base de données ici : la classe se teste seule, sur des résultats vérifiés à la main.
 *
 * RÈGLE DE CALCUL (proposée, à valider par le Product Owner) — à modifier ici seulement :
 * - le taux se calcule par LIT, en NUITS : nuits occupées ÷ (nombre de lits × nombre de nuits de la période) ;
 * - une nuit est comptée à la date du soir : le jour d'entrée compte, le jour de sortie ne compte pas ;
 * - la période va du premier au dernier jour inclus ;
 * - un séjour qui déborde de la période n'est compté que pour ses nuits dans la période ;
 * - un séjour sans date de sortie (en cours) est compté jusqu'à la fin de la période.
 */
final class TauxOccupation
{
    /**
     * @param array $services    [['id' => int, 'nom' => string, 'lits' => int], ...]
     * @param array $occupations [['id_service' => int, 'date_entree' => 'Y-m-d H:i:s', 'date_sortie' => ?string], ...]
     * @return array{periode: array, services: array, total: array, duree_moyenne: ?float}
     */
    public static function calculer(array $services, array $occupations, DateTimeImmutable $debut, DateTimeImmutable $fin): array
    {
        $debut = $debut->setTime(0, 0);
        $finExclue = $fin->setTime(0, 0)->modify('+1 day');   // lendemain du dernier jour : première nuit hors période
        $nuitsPeriode = self::nuits($debut, $finExclue);

        $occupees = [];
        $durees = [];
        foreach ($occupations as $o) {
            $entree = (new DateTimeImmutable($o['date_entree']))->setTime(0, 0);
            $sortie = $o['date_sortie'] === null ? $finExclue : (new DateTimeImmutable($o['date_sortie']))->setTime(0, 0);
            $nuits = self::nuits(max($entree, $debut), min($sortie, $finExclue));
            if ($nuits <= 0) {
                continue;
            }
            $occupees[(int) $o['id_service']] = ($occupees[(int) $o['id_service']] ?? 0) + $nuits;
            if ($o['date_sortie'] !== null) {
                $durees[] = self::nuits($entree, $sortie);   // durée complète du séjour, pour la durée moyenne
            }
        }

        $lignes = [];
        $totalLits = 0;
        $totalOccupees = 0;
        foreach ($services as $s) {
            $lits = (int) $s['lits'];
            $nuits = $occupees[(int) $s['id']] ?? 0;
            $lignes[] = [
                'id'              => (int) $s['id'],
                'nom'             => $s['nom'],
                'lits'            => $lits,
                'nuits_possibles' => $lits * $nuitsPeriode,
                'nuits_occupees'  => $nuits,
                'taux'            => self::taux($nuits, $lits * $nuitsPeriode),
            ];
            $totalLits += $lits;
            $totalOccupees += $nuits;
        }

        return [
            'periode'       => ['debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d'), 'nuits' => $nuitsPeriode],
            'services'      => $lignes,
            'total'         => [
                'lits'            => $totalLits,
                'nuits_possibles' => $totalLits * $nuitsPeriode,
                'nuits_occupees'  => $totalOccupees,
                'taux'            => self::taux($totalOccupees, $totalLits * $nuitsPeriode),
            ],
            'duree_moyenne' => $durees === [] ? null : round(array_sum($durees) / count($durees), 1),
        ];
    }

    /** Nombre de nuits entre deux dates (0 si la seconde n'est pas après la première). */
    private static function nuits(DateTimeImmutable $de, DateTimeImmutable $a): int
    {
        return $a > $de ? (int) $de->diff($a)->days : 0;
    }

    /** Taux en pourcentage arrondi à 0,1 ; null si le service n'a aucun lit (sans objet). */
    private static function taux(int $occupees, int $possibles): ?float
    {
        return $possibles === 0 ? null : round($occupees / $possibles * 100, 1);
    }
}
