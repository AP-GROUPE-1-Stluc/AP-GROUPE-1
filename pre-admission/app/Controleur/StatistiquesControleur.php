<?php
namespace App\Controleur;

use App\Modele\Dao\StatistiquesDaoPdo;
use App\Modele\Service\TauxOccupation;
use App\Modele\Service\ValidationPeriode;

/**
 * CONTRÔLEUR des statistiques d'occupation des chambres (département administratif).
 * Le contrôleur frontal a DÉJÀ vérifié la session et le profil administratif.
 * Simple consultation (GET) : aucune donnée n'est modifiée.
 */
final class StatistiquesControleur
{
    public function __construct(private readonly StatistiquesDaoPdo $dao) {}

    public function afficher(): void
    {
        $tousLesServices = $this->dao->services();
        [$periode, $erreurs] = ValidationPeriode::valider($_GET, array_column($tousLesServices, 'id'));

        $resultat = null;
        if ($erreurs === []) {
            $resultat = TauxOccupation::calculer(
                $this->dao->services($periode['id_service']),
                $this->dao->occupations($periode['debut']->format('Y-m-d'), $periode['fin']->format('Y-m-d'), $periode['id_service']),
                $periode['debut'],
                $periode['fin']
            );
        }

        Rendu::vue('administratif/statistiques', [
            'utilisateur' => Session::utilisateur(),
            'csrf'        => Session::jetonCsrf(),
            'services'    => $tousLesServices,
            'valeurs'     => $_GET,
            'periode'     => $periode,
            'erreurs'     => $erreurs,
            'resultat'    => $resultat,
        ], $erreurs === [] ? 200 : 422);
    }
}
