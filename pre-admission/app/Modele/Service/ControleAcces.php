<?php
namespace App\Modele\Service;

use App\Modele\Entite\Profil;
use App\Modele\Entite\Utilisateur;

/**
 * Règles d'accès : quelle page est réservée à quel profil.
 * Vérifiées CÔTÉ SERVEUR par le contrôleur frontal avant d'afficher une page :
 * masquer un lien ne suffit pas.
 */
final class ControleAcces
{
    public const AUTORISE     = 'AUTORISE';
    public const NON_CONNECTE = 'NON_CONNECTE';
    public const INTERDIT     = 'INTERDIT';

    /** page protégée => profil autorisé. Ajouter ici chaque nouvelle page protégée. */
    public const PAGES_PROTEGEES = [
        'accueil_secretaire'    => Profil::SECRETAIRE,
        'accueil_medecin'       => Profil::MEDECIN,
        'accueil_administratif' => Profil::ADMINISTRATIF,
        'accueil_informaticien' => Profil::INFORMATICIEN,
        // Création d'une pré-admission : secrétaire médicale uniquement
        'preadmission_patient'      => Profil::SECRETAIRE,
        'preadmission_sejour'       => Profil::SECRETAIRE,
        'preadmission_confirmation' => Profil::SECRETAIRE,
        // Volet médical : médecin uniquement (données de santé)
        'volet_medical'             => Profil::MEDECIN,
        // Validation de la prise en charge : département administratif uniquement
        'prise_en_charge'           => Profil::ADMINISTRATIF,
        // Statistiques d'occupation des chambres : département administratif uniquement
        'statistiques'              => Profil::ADMINISTRATIF,
        // Gestion des comptes et des habilitations : informaticien admin uniquement
        'compte_nouveau'            => Profil::INFORMATICIEN,
        'compte'                    => Profil::INFORMATICIEN,
    ];

    public static function estProtegee(string $page): bool
    {
        return array_key_exists($page, self::PAGES_PROTEGEES);
    }

    public static function verifier(?Utilisateur $utilisateur, string $page): string
    {
        if ($utilisateur === null) {
            return self::NON_CONNECTE;
        }
        $profilAutorise = self::PAGES_PROTEGEES[$page] ?? null;
        if ($profilAutorise !== $utilisateur->profil) {
            return self::INTERDIT;
        }
        return self::AUTORISE;
    }

    public const ECRITURE = 'ECRITURE';
    public const LECTURE  = 'LECTURE';

    /**
     * Volet médical d'une pré-admission (jamais sur un brouillon), en plus du profil médecin :
     * - ECRITURE pour le praticien responsable de la pré-admission ;
     * - LECTURE  pour le chef du service de la pré-admission ;
     * - null     pour tout autre utilisateur (refus).
     *
     * @param array|null $entete pré-admission lue en base (id_personnel_responsable, id_chef_service, statut)
     */
    public static function niveauVoletMedical(?Utilisateur $utilisateur, ?array $entete): ?string
    {
        if ($utilisateur === null || $entete === null || $utilisateur->profil !== Profil::MEDECIN
            || $entete['statut'] === 'BROUILLON') {
            return null;
        }
        if ((int) $entete['id_personnel_responsable'] === $utilisateur->id) {
            return self::ECRITURE;
        }
        if (($entete['id_chef_service'] ?? null) !== null && (int) $entete['id_chef_service'] === $utilisateur->id) {
            return self::LECTURE;
        }
        return null;
    }

    /** Le médecin peut-il ouvrir le volet médical (en lecture ou en écriture) ? */
    public static function peutOuvrirVoletMedical(?Utilisateur $utilisateur, ?array $entete): bool
    {
        return self::niveauVoletMedical($utilisateur, $entete) !== null;
    }
}
