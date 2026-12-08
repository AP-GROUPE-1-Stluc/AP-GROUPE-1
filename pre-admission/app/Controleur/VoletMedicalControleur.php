<?php
namespace App\Controleur;

use App\Modele\Dao\VoletMedicalDaoPdo;
use App\Modele\Service\ControleAcces;
use App\Modele\Service\ValidationVoletMedical;

/**
 * CONTRÔLEUR du volet médical (profil médecin).
 * Le contrôleur frontal a DÉJÀ vérifié la session et le profil médecin ;
 * ici on vérifie en plus que le médecin est le praticien responsable de la pré-admission.
 */
final class VoletMedicalControleur
{
    public function __construct(private readonly VoletMedicalDaoPdo $dao) {}

    /** Accueil du médecin : ses pré-admissions, et celles de son service s'il en est le chef. */
    public function liste(): void
    {
        $utilisateur = Session::utilisateur();
        Rendu::vue('medecin/accueil', [
            'utilisateur'     => $utilisateur,
            'csrf'            => Session::jetonCsrf(),
            'preadmissions'   => $this->dao->preadmissionsDuMedecin($utilisateur->id),
            'servicesDuChef'  => $this->dao->servicesDuChef($utilisateur->id),
            'duService'       => $this->dao->preadmissionsDesServicesDuChef($utilisateur->id),
        ]);
    }

    /** Consultation et complément du volet médical d'une pré-admission. */
    public function dossier(): void
    {
        $utilisateur = Session::utilisateur();
        $id = $_GET['id'] ?? '';
        $entete = is_string($id) && ctype_digit($id) ? $this->dao->entete((int) $id) : null;

        if ($entete === null) {
            Rendu::vue('erreur404', [], 404);
            return;
        }
        // Contrôle côté serveur : écriture pour le responsable, lecture pour le chef du service, refus sinon
        $niveau = ControleAcces::niveauVoletMedical($utilisateur, $entete);
        if ($niveau === null) {
            Rendu::vue('erreur403', [], 403);
            return;
        }
        $entete['lecture_seule'] = $niveau === ControleAcces::LECTURE;

        $idPreadmission = (int) $entete['id_preadmission'];
        $idPatient      = (int) $entete['id_patient'];
        $ref            = $this->dao->referentiels();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->vue($entete, $ref, $this->valeursDepuisLaBase($idPreadmission, $idPatient), [],
                null, self::messageEnregistrement($_GET['enregistre'] ?? null));
            return;
        }
        // Le chef de service consulte mais ne modifie pas : tout enregistrement est refusé côté serveur
        if ($entete['lecture_seule']) {
            Rendu::vue('erreur403', [], 403);
            return;
        }
        if (!Session::verifierCsrf($_POST['csrf'] ?? null)) {
            $this->vue($entete, $ref, $this->valeursDepuisLaBase($idPreadmission, $idPatient) + $_POST, [],
                'Session expirée, veuillez réessayer.', null, 400);
            return;
        }

        [$donnees, $erreurs] = ValidationVoletMedical::valider(
            $_POST,
            array_column($ref['pathologies'], 'id'),
            array_column($ref['medicaments'], 'id'),
            $this->dao->clesTraitements($idPatient)
        );
        if ($erreurs !== []) {
            $valeurs = $_POST + ['traitements' => $this->dao->volet($idPreadmission, $idPatient)['traitements']];
            $this->vue($entete, $ref, $valeurs, $erreurs, 'Le formulaire contient des erreurs : rien n\'a été enregistré.', null, 422);
            return;
        }

        try {
            $nombre = $this->dao->enregistrer($idPreadmission, $idPatient, $utilisateur->id, $donnees);
        } catch (\PDOException $e) {
            error_log('Volet médical non enregistré : ' . $e->getMessage());
            $valeurs = $_POST + ['traitements' => $this->dao->volet($idPreadmission, $idPatient)['traitements']];
            $this->vue($entete, $ref, $valeurs, [], 'Erreur lors de l\'enregistrement : rien n\'a été enregistré. Réessayez.', null, 500);
            return;
        }
        Rendu::rediriger('volet_medical', ['id' => $idPreadmission, 'enregistre' => $nombre]);
    }

    /** Message après enregistrement : nombre de changements tracés dans l'historique. */
    private static function messageEnregistrement(mixed $nombre): ?string
    {
        if (!is_string($nombre) || !ctype_digit($nombre)) {
            return null;
        }
        return match ((int) $nombre) {
            0       => 'Aucune modification : rien n\'a été changé.',
            1       => 'Données médicales enregistrées : 1 modification tracée dans l\'historique.',
            default => 'Données médicales enregistrées : ' . $nombre . ' modifications tracées dans l\'historique.',
        };
    }

    /** Valeurs du formulaire lues en base (affichage initial). */
    private function valeursDepuisLaBase(int $idPreadmission, int $idPatient): array
    {
        $volet = $this->dao->volet($idPreadmission, $idPatient);
        return [
            'antecedents_detail'     => $volet['dossier']['antecedents_detail'] ?? '',
            'pathologies'            => $volet['pathologies'],
            'allergies_detail'       => $volet['dossier']['allergies_detail'] ?? '',
            'aucune_allergie_connue' => !empty($volet['dossier']['aucune_allergie_connue']),
            'traitements'            => $volet['traitements'],
            'avis_detaille'          => $volet['avis']['avis_detaille'] ?? '',
            'avis_global'            => $volet['avis']['avis_global'] ?? '',
            'date_avis'              => $volet['avis']['date_avis'] ?? null,
        ];
    }

    private function vue(array $entete, array $ref, array $valeurs, array $erreurs, ?string $erreur, ?string $info, int $code = 200): void
    {
        Rendu::vue('medecin/volet_medical', [
            'utilisateur' => Session::utilisateur(),
            'csrf'        => Session::jetonCsrf(),
            'entete'      => $entete,
            'ref'         => $ref,
            'valeurs'     => $valeurs,
            'erreurs'     => $erreurs,
            'erreur'      => $erreur,
            'info'        => $info,
            'historique'  => $this->dao->historique((int) $entete['id_patient']),
        ], $code);
    }
}
