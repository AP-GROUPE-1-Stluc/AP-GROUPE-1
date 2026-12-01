<?php
namespace App\Modele\Service;

/**
 * Contrôles de saisie CÔTÉ SERVEUR de la décision de prise en charge (département administratif).
 * Renvoie [données nettoyées, erreurs] ; erreurs = [nom du champ => message].
 */
final class ValidationPriseEnCharge
{
    public const VALIDER = 'VALIDEE';
    public const REJETER = 'REJETEE';
    public const MOTIF_MAX = 255;

    /**
     * @param bool $aUneMutuelle le numéro de prise en charge (accord de la mutuelle) n'est exigé
     *                           que si le patient a une mutuelle
     */
    public static function valider(array $saisie, bool $aUneMutuelle): array
    {
        $e = [];
        $action = is_string($saisie['action'] ?? null) ? $saisie['action'] : '';
        $decision = match ($action) {
            'valider' => self::VALIDER,
            'rejeter' => self::REJETER,
            default   => null,
        };
        if ($decision === null) {
            $e['action'] = 'Choisissez de valider ou de rejeter la prise en charge.';
        }

        $numero = is_string($saisie['numero_pec'] ?? null) ? strtoupper(trim($saisie['numero_pec'])) : '';
        $motif  = is_string($saisie['motif_rejet'] ?? null) ? trim($saisie['motif_rejet']) : '';

        if ($decision === self::VALIDER) {
            if ($numero === '' && $aUneMutuelle) {
                $e['numero_pec'] = 'Le numéro de prise en charge de la mutuelle est obligatoire pour valider.';
            } elseif ($numero !== '' && !preg_match('/^[A-Z0-9][A-Z0-9\-\/ ]{2,49}$/', $numero)) {
                $e['numero_pec'] = 'Numéro invalide : 3 à 50 caractères (lettres, chiffres, tirets).';
            }
            $motif = '';   // un motif de rejet n'a pas de sens pour une validation
        }
        if ($decision === self::REJETER) {
            if ($motif === '') {
                $e['motif_rejet'] = 'Le motif du rejet est obligatoire.';
            } elseif (mb_strlen($motif) > self::MOTIF_MAX) {
                $e['motif_rejet'] = 'Motif trop long : ' . self::MOTIF_MAX . ' caractères maximum.';
            }
            $numero = '';
        }

        return [[
            'decision'    => $decision,
            'numero_pec'  => $numero === '' ? null : $numero,
            'motif_rejet' => $motif === '' ? null : $motif,
        ], $e];
    }
}
