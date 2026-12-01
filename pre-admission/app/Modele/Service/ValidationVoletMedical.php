<?php
namespace App\Modele\Service;

/**
 * Contrôles de saisie CÔTÉ SERVEUR du volet médical (profil médecin).
 * Renvoie [données nettoyées, erreurs] ; erreurs = [nom du champ => message].
 * Aucune base de données ici : la classe se teste seule.
 */
final class ValidationVoletMedical
{
    public const AVIS = [
        'FAVORABLE'   => 'Favorable',
        'A_DISCUTER'  => 'À discuter',
        'DEFAVORABLE' => 'Défavorable',
    ];
    public const VOIES = ['Orale', 'Intraveineuse', 'Intramusculaire', 'Sous-cutanée', 'Cutanée', 'Inhalée', 'Rectale'];

    public const TEXTE_LONG_MAX = 5000;

    /**
     * @param int[]    $idsPathologies  antécédents courants proposés (référentiel pathologie)
     * @param int[]    $idsMedicaments  médicaments proposés (référentiel medicament)
     * @param string[] $clesTraitements clés des traitements en cours du patient (pour la suppression)
     */
    public static function valider(array $saisie, array $idsPathologies, array $idsMedicaments, array $clesTraitements): array
    {
        $e = [];
        $d = [];

        // --- 4. Antécédents ---
        $d['antecedents_detail'] = self::texte($saisie, 'antecedents_detail', self::TEXTE_LONG_MAX, $e);
        $d['pathologies'] = [];
        foreach ((array) ($saisie['pathologies'] ?? []) as $id) {
            if (!is_scalar($id) || !ctype_digit((string) $id) || !in_array((int) $id, array_map('intval', $idsPathologies), true)) {
                $e['pathologies'] = 'Antécédent non proposé dans la liste.';
                continue;
            }
            $d['pathologies'][] = (int) $id;
        }
        $d['pathologies'] = array_values(array_unique($d['pathologies']));

        // --- 5. Allergies ---
        $d['allergies_detail']       = self::texte($saisie, 'allergies_detail', self::TEXTE_LONG_MAX, $e);
        $d['aucune_allergie_connue'] = !empty($saisie['aucune_allergie_connue']);
        if ($d['aucune_allergie_connue'] && $d['allergies_detail'] !== null) {
            $e['allergies_detail'] = 'Incohérent : « Aucune allergie connue » est coché alors que des allergies sont saisies.';
        }

        // --- 6. Traitements : suppressions ---
        $d['traitements_a_supprimer'] = [];
        foreach ((array) ($saisie['supprimer_traitement'] ?? []) as $cle) {
            if (!is_string($cle) || !in_array($cle, $clesTraitements, true)) {
                $e['traitements'] = 'Traitement à supprimer introuvable.';
                continue;
            }
            $d['traitements_a_supprimer'][] = $cle;
        }

        // --- 6. Traitements : ajout (une ligne, facultative) ---
        $medicament = trim((string) ($saisie['nouveau_medicament'] ?? ''));
        $dosage     = self::texte($saisie, 'nouveau_dosage', 100, $e);
        $frequence  = self::texte($saisie, 'nouveau_frequence', 50, $e);
        $voie       = trim((string) ($saisie['nouveau_voie'] ?? ''));
        $d['nouveau_traitement'] = null;
        if ($medicament !== '' || $dosage !== null || $frequence !== null || $voie !== '') {
            if ($medicament === '') {
                $e['nouveau_medicament'] = 'Choisissez le médicament.';
            } elseif (!ctype_digit($medicament) || !in_array((int) $medicament, array_map('intval', $idsMedicaments), true)) {
                $e['nouveau_medicament'] = 'Médicament non proposé dans la liste.';
            }
            if ($dosage === null && !isset($e['nouveau_dosage'])) {
                $e['nouveau_dosage'] = 'Ce champ est obligatoire.';
            }
            if ($frequence === null && !isset($e['nouveau_frequence'])) {
                $e['nouveau_frequence'] = 'Ce champ est obligatoire.';
            }
            if ($voie === '') {
                $e['nouveau_voie'] = 'Ce champ est obligatoire.';
            } elseif (!in_array($voie, self::VOIES, true)) {
                $e['nouveau_voie'] = 'Valeur non proposée dans la liste.';
            }
            $d['nouveau_traitement'] = [
                'id_medicament' => ctype_digit($medicament) ? (int) $medicament : null,
                'posologie'     => $dosage,
                'frequence'     => $frequence,
                'voie'          => $voie,
            ];
        }

        // --- 7. Avis pré-opératoire ---
        $d['avis_detaille'] = self::texte($saisie, 'avis_detaille', self::TEXTE_LONG_MAX, $e);
        $avis = trim((string) ($saisie['avis_global'] ?? ''));
        if ($avis === '') {
            $d['avis_global'] = null;
            if ($d['avis_detaille'] !== null) {
                $e['avis_global'] = 'Choisissez l\'avis global correspondant à l\'avis détaillé.';
            }
        } elseif (!array_key_exists($avis, self::AVIS)) {
            $e['avis_global'] = 'Valeur non proposée dans la liste.';
            $d['avis_global'] = null;
        } else {
            $d['avis_global'] = $avis;
        }

        return [$d, $e];
    }

    /** Clé d'un traitement en cours : médecin | médicament | date (clé primaire de la table prescrit). */
    public static function cleTraitement(array $traitement): string
    {
        return $traitement['id_personnel'] . '|' . $traitement['id_medicament'] . '|' . $traitement['date_prescription'];
    }

    private static function texte(array $saisie, string $cle, int $max, array &$e): ?string
    {
        $valeur = is_string($saisie[$cle] ?? null) ? trim($saisie[$cle]) : '';
        if ($valeur === '') {
            return null;
        }
        if (mb_strlen($valeur) > $max) {
            $e[$cle] = "Texte trop long : $max caractères maximum.";
        }
        return $valeur;
    }
}
