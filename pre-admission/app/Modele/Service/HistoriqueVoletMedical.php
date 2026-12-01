<?php
namespace App\Modele\Service;

/**
 * Traçabilité du volet médical : compare l'état enregistré avec les nouvelles données
 * et décrit chaque changement (rubrique, action, valeur avant, valeur après).
 * Aucune base de données ici : la classe se teste seule.
 */
final class HistoriqueVoletMedical
{
    public const AJOUT        = 'Ajout';
    public const MODIFICATION = 'Modification';
    public const SUPPRESSION  = 'Suppression';

    public const ANTECEDENTS = 'Antécédents';
    public const ALLERGIES   = 'Allergies';
    public const TRAITEMENTS = 'Traitements';
    public const AVIS        = 'Avis pré-opératoire';

    /**
     * @param array $avant   état actuel, tel que renvoyé par VoletMedicalDaoPdo::volet()
     * @param array $donnees nouvelles données validées par ValidationVoletMedical
     * @param array $libellesPathologies [id => libellé]
     * @param array $libellesMedicaments [id => nom commercial]
     * @return array<int, array{rubrique: string, action: string, ancienne_valeur: ?string, nouvelle_valeur: ?string}>
     */
    public static function changements(array $avant, array $donnees, array $libellesPathologies, array $libellesMedicaments): array
    {
        $c = [];
        $dossier = $avant['dossier'] ?? [];

        // --- Antécédents détaillés
        self::texte($c, self::ANTECEDENTS, $dossier['antecedents_detail'] ?? null, $donnees['antecedents_detail']);

        // --- Antécédents courants (cases à cocher)
        $avantCoches = array_map('intval', $avant['pathologies'] ?? []);
        foreach (array_diff($donnees['pathologies'], $avantCoches) as $id) {
            $c[] = self::ligne(self::ANTECEDENTS, self::AJOUT, null, $libellesPathologies[$id] ?? "Antécédent n° $id");
        }
        foreach (array_diff($avantCoches, $donnees['pathologies']) as $id) {
            $c[] = self::ligne(self::ANTECEDENTS, self::SUPPRESSION, $libellesPathologies[$id] ?? "Antécédent n° $id", null);
        }

        // --- Allergies
        self::texte($c, self::ALLERGIES, $dossier['allergies_detail'] ?? null, $donnees['allergies_detail']);
        $aucuneAvant = !empty($dossier['aucune_allergie_connue']);
        if ($aucuneAvant !== $donnees['aucune_allergie_connue']) {
            $c[] = self::ligne(self::ALLERGIES, self::MODIFICATION,
                'Aucune allergie connue : ' . ($aucuneAvant ? 'oui' : 'non'),
                'Aucune allergie connue : ' . ($donnees['aucune_allergie_connue'] ? 'oui' : 'non'));
        }

        // --- Traitements supprimés
        foreach ($avant['traitements'] ?? [] as $t) {
            if (in_array(ValidationVoletMedical::cleTraitement($t), $donnees['traitements_a_supprimer'], true)) {
                $c[] = self::ligne(self::TRAITEMENTS, self::SUPPRESSION,
                    self::traitement($t['nom_commercial'], $t['posologie'], $t['frequence'], $t['voie']), null);
            }
        }
        // --- Traitement ajouté
        if ($donnees['nouveau_traitement'] !== null) {
            $t = $donnees['nouveau_traitement'];
            $c[] = self::ligne(self::TRAITEMENTS, self::AJOUT, null,
                self::traitement($libellesMedicaments[$t['id_medicament']] ?? 'Médicament n° ' . $t['id_medicament'], $t['posologie'], $t['frequence'], $t['voie']));
        }

        // --- Avis pré-opératoire (pas de nouvel avis saisi = avis existant conservé)
        if ($donnees['avis_global'] !== null) {
            $ancien  = self::avis($avant['avis']['avis_global'] ?? null, $avant['avis']['avis_detaille'] ?? null);
            $nouveau = self::avis($donnees['avis_global'], $donnees['avis_detaille']);
            if ($ancien !== $nouveau) {
                $c[] = self::ligne(self::AVIS, $ancien === null ? self::AJOUT : self::MODIFICATION, $ancien, $nouveau);
            }
        }
        return $c;
    }

    private static function texte(array &$c, string $rubrique, ?string $ancien, ?string $nouveau): void
    {
        $ancien  = ($ancien === null || trim($ancien) === '') ? null : $ancien;
        $nouveau = ($nouveau === null || trim($nouveau) === '') ? null : $nouveau;
        if ($ancien === $nouveau) {
            return;
        }
        $action = $ancien === null ? self::AJOUT : ($nouveau === null ? self::SUPPRESSION : self::MODIFICATION);
        $c[] = self::ligne($rubrique, $action, $ancien, $nouveau);
    }

    private static function traitement(string $nom, ?string $dosage, ?string $frequence, ?string $voie): string
    {
        return $nom . ' — ' . implode(', ', array_filter([$dosage, $frequence, $voie], fn($v) => $v !== null && $v !== ''));
    }

    private static function avis(?string $global, ?string $detail): ?string
    {
        if ($global === null) {
            return null;
        }
        $libelle = ValidationVoletMedical::AVIS[$global] ?? $global;
        return $detail !== null && $detail !== '' ? $libelle . ' : ' . $detail : $libelle;
    }

    private static function ligne(string $rubrique, string $action, ?string $ancienne, ?string $nouvelle): array
    {
        return ['rubrique' => $rubrique, 'action' => $action, 'ancienne_valeur' => $ancienne, 'nouvelle_valeur' => $nouvelle];
    }
}
