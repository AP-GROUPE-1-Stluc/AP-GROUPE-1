<?php
namespace App\Modele\Service;

use DateTimeImmutable;

/**
 * Choix de la période des statistiques d'occupation : un mois, un trimestre ou des dates libres.
 * Renvoie [['debut' => DateTimeImmutable, 'fin' => DateTimeImmutable, 'libelle' => string, 'id_service' => ?int], erreurs].
 */
final class ValidationPeriode
{
    public const MOIS      = 'mois';
    public const TRIMESTRE = 'trimestre';
    public const LIBRE     = 'libre';
    public const DUREE_MAX_JOURS = 366;

    private const NOMS_MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** @param int[] $idsServices services proposés dans le filtre */
    public static function valider(array $saisie, array $idsServices, ?DateTimeImmutable $aujourdhui = null): array
    {
        $aujourdhui ??= new DateTimeImmutable('today');
        $e = [];
        $type = is_string($saisie['type'] ?? null) ? $saisie['type'] : self::MOIS;
        $debut = $fin = null;
        $libelle = '';

        switch ($type) {
            case self::MOIS:
                $mois = is_string($saisie['mois'] ?? null) && $saisie['mois'] !== '' ? $saisie['mois'] : $aujourdhui->format('Y-m');
                $d = DateTimeImmutable::createFromFormat('!Y-m', $mois);
                if ($d === false || $d->format('Y-m') !== $mois) {
                    $e['mois'] = 'Mois invalide.';
                    break;
                }
                $debut = $d;
                $fin = $d->modify('last day of this month');
                $libelle = ucfirst(self::NOMS_MOIS[(int) $d->format('n') - 1]) . ' ' . $d->format('Y');
                break;

            case self::TRIMESTRE:
                $annee = is_scalar($saisie['annee'] ?? null) ? (string) $saisie['annee'] : $aujourdhui->format('Y');
                $trimestre = is_scalar($saisie['trimestre'] ?? null) ? (string) $saisie['trimestre'] : (string) intdiv((int) $aujourdhui->format('n') + 2, 3);
                if (!preg_match('/^\d{4}$/', $annee)) {
                    $e['annee'] = 'Année invalide.';
                }
                if (!in_array($trimestre, ['1', '2', '3', '4'], true)) {
                    $e['trimestre'] = 'Trimestre invalide.';
                }
                if ($e !== []) {
                    break;
                }
                $debut = new DateTimeImmutable(sprintf('%s-%02d-01', $annee, ((int) $trimestre - 1) * 3 + 1));
                $fin = $debut->modify('+2 months')->modify('last day of this month');
                $libelle = $trimestre . ($trimestre === '1' ? 'er' : 'e') . ' trimestre ' . $annee;
                break;

            case self::LIBRE:
                foreach (['date_debut', 'date_fin'] as $champ) {
                    $valeur = is_string($saisie[$champ] ?? null) ? $saisie[$champ] : '';
                    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);
                    if ($valeur === '') {
                        $e[$champ] = 'Ce champ est obligatoire.';
                    } elseif ($d === false || $d->format('Y-m-d') !== $valeur) {
                        $e[$champ] = 'Date invalide.';
                    } else {
                        $champ === 'date_debut' ? $debut = $d : $fin = $d;
                    }
                }
                if ($debut !== null && $fin !== null) {
                    if ($fin < $debut) {
                        $e['date_fin'] = 'La date de fin doit être après la date de début.';
                    } elseif ($debut->diff($fin)->days + 1 > self::DUREE_MAX_JOURS) {
                        $e['date_fin'] = 'Période trop longue : ' . self::DUREE_MAX_JOURS . ' jours maximum.';
                    }
                    $libelle = 'Du ' . $debut->format('d/m/Y') . ' au ' . $fin->format('d/m/Y');
                }
                break;

            default:
                $e['type'] = 'Type de période inconnu.';
        }

        $service = is_scalar($saisie['id_service'] ?? null) ? trim((string) $saisie['id_service']) : '';
        $idService = null;
        if ($service !== '') {
            if (!ctype_digit($service) || !in_array((int) $service, array_map('intval', $idsServices), true)) {
                $e['id_service'] = 'Valeur non proposée dans la liste.';
            } else {
                $idService = (int) $service;
            }
        }

        return [['type' => $type, 'debut' => $debut, 'fin' => $fin, 'libelle' => $libelle, 'id_service' => $idService], $e];
    }
}
