<?php
namespace App\Controleur;

use App\Modele\Dao\PriseEnChargeDaoPdo;
use App\Modele\Service\ValidationPriseEnCharge;

/**
 * CONTRÔLEUR de la validation de la prise en charge (département administratif).
 * Le contrôleur frontal a DÉJÀ vérifié la session et le profil administratif.
 */
final class PriseEnChargeControleur
{
    public function __construct(private readonly PriseEnChargeDaoPdo $dao) {}

    /** Accueil du département administratif : pré-admissions à traiter et dernières décisions. */
    public function liste(): void
    {
        Rendu::vue('administratif/accueil', [
            'utilisateur' => Session::utilisateur(),
            'csrf'        => Session::jetonCsrf(),
            'aTraiter'    => $this->dao->aTraiter(),
            'decisions'   => $this->dao->decisionsRecentes(),
        ]);
    }

    /** Dossier administratif d'une pré-admission : consultation, puis validation ou rejet. */
    public function dossier(): void
    {
        $id = $_GET['id'] ?? '';
        $dossier = is_string($id) && ctype_digit($id) ? $this->dao->dossier((int) $id) : null;
        if ($dossier === null) {
            Rendu::vue('erreur404', [], 404);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->vue($dossier, [], [], null);
            return;
        }
        if (!Session::verifierCsrf($_POST['csrf'] ?? null)) {
            $this->vue($dossier, $_POST, [], 'Session expirée, veuillez réessayer.', 400);
            return;
        }
        if ($dossier['statut'] !== PriseEnChargeDaoPdo::EN_ATTENTE) {
            $this->vue($dossier, [], [], 'Cette pré-admission a déjà été traitée : la décision ne peut plus être modifiée.', 409);
            return;
        }

        [$donnees, $erreurs] = ValidationPriseEnCharge::valider($_POST, $dossier['nom_mutuelle'] !== null);
        if ($erreurs !== []) {
            $this->vue($dossier, $_POST, $erreurs, 'Le formulaire contient des erreurs : rien n\'a été enregistré.', 422);
            return;
        }

        try {
            $enregistre = $this->dao->decider((int) $dossier['id_preadmission'], Session::utilisateur()->id, $donnees);
        } catch (\PDOException $e) {
            error_log('Décision de prise en charge non enregistrée : ' . $e->getMessage());
            $this->vue($dossier, $_POST, [], 'Erreur lors de l\'enregistrement : rien n\'a été enregistré. Réessayez.', 500);
            return;
        }
        if (!$enregistre) {
            $this->vue($this->dao->dossier((int) $dossier['id_preadmission']), [], [],
                'Cette pré-admission vient d\'être traitée par un autre agent : rien n\'a été enregistré.', 409);
            return;
        }
        Rendu::rediriger('prise_en_charge', ['id' => $dossier['id_preadmission'], 'decision' => 1]);
    }

    private function vue(array $dossier, array $valeurs, array $erreurs, ?string $erreur, int $code = 200): void
    {
        $info = null;
        if (isset($_GET['decision']) && $erreur === null) {
            $info = $dossier['decision'] === ValidationPriseEnCharge::VALIDER
                ? 'Prise en charge validée : la secrétaire voit le nouveau statut.'
                : 'Prise en charge rejetée : la pré-admission est renvoyée au secrétariat avec le motif.';
        }
        Rendu::vue('administratif/prise_en_charge', [
            'utilisateur' => Session::utilisateur(),
            'csrf'        => Session::jetonCsrf(),
            'dossier'     => $dossier,
            'valeurs'     => $valeurs,
            'erreurs'     => $erreurs,
            'erreur'      => $erreur,
            'info'        => $info,
        ], $code);
    }
}
