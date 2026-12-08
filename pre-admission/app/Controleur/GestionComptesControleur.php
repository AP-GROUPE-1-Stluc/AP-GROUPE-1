<?php
namespace App\Controleur;

use App\Modele\Dao\GestionComptesDaoPdo as G;
use App\Modele\Service\ValidationCompte;

/**
 * CONTRÔLEUR de la gestion des comptes et des habilitations (informaticien admin).
 * Le contrôleur frontal a DÉJÀ vérifié la session et le profil informaticien.
 */
final class GestionComptesControleur
{
    private const MESSAGES = [
        'cree'       => 'Compte créé.',
        'profil'     => 'Profil attribué : il s\'applique à la prochaine page ouverte par la personne.',
        'suspendu'   => 'Compte suspendu : la personne ne peut plus se connecter, sa session en cours est fermée.',
        'reactive'   => 'Compte réactivé.',
        'revoque'    => 'Compte révoqué : habilitations closes, fiche Personnel conservée.',
        'mot_passe'  => 'Mot de passe réinitialisé.',
        'chef'       => 'Médecin désigné chef de son service : il voit toutes les pré-admissions du service (volet médical en lecture seule).',
        'plus_chef'  => 'Rôle de chef de service retiré.',
    ];

    public function __construct(private readonly G $dao) {}

    /** Accueil de l'informaticien : liste du personnel et état des comptes. */
    public function liste(): void
    {
        Rendu::vue('informaticien/accueil', [
            'utilisateur' => Session::utilisateur(),
            'csrf'        => Session::jetonCsrf(),
            'personnel'   => $this->dao->personnel(),
        ]);
    }

    /** Création d'un compte (fiche Personnel + identifiant + mot de passe + profil). */
    public function nouveau(): void
    {
        $ref = $this->dao->referentiels();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->vueNouveau($ref, [], []);
            return;
        }
        if (!Session::verifierCsrf($_POST['csrf'] ?? null)) {
            $this->vueNouveau($ref, self::sansMotDePasse($_POST), [], 'Session expirée, veuillez réessayer.', 400);
            return;
        }
        [$d, $erreurs] = ValidationCompte::creation($_POST, array_column($ref['services'], 'id'),
            array_column($ref['profils'], 'code_profil'), $this->dao->identifiants());
        if ($erreurs !== []) {
            $this->vueNouveau($ref, self::sansMotDePasse($_POST), $erreurs, 'Le formulaire contient des erreurs : rien n\'a été enregistré.', 422);
            return;
        }
        $id = $this->dao->creer($d);
        Rendu::rediriger('compte', ['id' => $id, 'ok' => 'cree']);
    }

    /** Fiche d'un compte : profil, suspension, réactivation, révocation, mot de passe. */
    public function compte(): void
    {
        $id = $_GET['id'] ?? '';
        $fiche = is_string($id) && ctype_digit($id) ? $this->dao->fiche((int) $id) : null;
        if ($fiche === null) {
            Rendu::vue('erreur404', [], 404);
            return;
        }
        $idPersonnel = (int) $fiche['id_personnel'];
        $soiMeme = $idPersonnel === Session::utilisateur()->id;
        $ref = $this->dao->referentiels();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->vueCompte($fiche, $ref, [], [], null, self::MESSAGES[$_GET['ok'] ?? ''] ?? null);
            return;
        }
        if (!Session::verifierCsrf($_POST['csrf'] ?? null)) {
            $this->vueCompte($fiche, $ref, [], [], 'Session expirée, veuillez réessayer.', null, 400);
            return;
        }

        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        // Règle de sécurité : on ne se bloque pas soi-même (dernier accès à la gestion des comptes)
        if ($soiMeme && in_array($action, ['profil', 'suspendre', 'revoquer'], true)) {
            $this->vueCompte($fiche, $ref, [], [], 'Action impossible sur votre propre compte : demandez à un autre informaticien.', null, 403);
            return;
        }

        switch ($action) {
            case 'profil':
                [$d, $erreurs] = ValidationCompte::profil($_POST, array_column($ref['profils'], 'code_profil'));
                if ($erreurs !== []) {
                    $this->vueCompte($fiche, $ref, $_POST, $erreurs, 'Le profil n\'a pas été modifié.', null, 422);
                    return;
                }
                $this->dao->attribuerProfil($idPersonnel, $d['code_profil'], $d['date_expiration']);
                Rendu::rediriger('compte', ['id' => $idPersonnel, 'ok' => 'profil']);

            case 'suspendre':
                if ($fiche['etat'] !== G::ACTIF) {
                    $this->vueCompte($fiche, $ref, [], [], 'Seul un compte actif peut être suspendu.', null, 409);
                    return;
                }
                $this->dao->suspendre($idPersonnel);
                Rendu::rediriger('compte', ['id' => $idPersonnel, 'ok' => 'suspendu']);

            case 'reactiver':
                if ($fiche['etat'] !== G::SUSPENDU) {
                    $this->vueCompte($fiche, $ref, [], [], $fiche['etat'] === G::REVOQUE
                        ? 'Compte révoqué : attribuez d\'abord un profil, puis réactivez-le.'
                        : 'Ce compte est déjà actif.', null, 409);
                    return;
                }
                $this->dao->reactiver($idPersonnel);
                Rendu::rediriger('compte', ['id' => $idPersonnel, 'ok' => 'reactive']);

            case 'revoquer':
                if ($fiche['etat'] === G::REVOQUE) {
                    $this->vueCompte($fiche, $ref, [], [], 'Ce compte est déjà révoqué.', null, 409);
                    return;
                }
                if (empty($_POST['confirmer_revocation'])) {
                    $this->vueCompte($fiche, $ref, [], ['confirmer_revocation' => 'Cochez la case pour confirmer la révocation.'],
                        'La révocation n\'a pas été faite.', null, 422);
                    return;
                }
                $this->dao->revoquer($idPersonnel);
                Rendu::rediriger('compte', ['id' => $idPersonnel, 'ok' => 'revoque']);

            case 'mot_de_passe':
                [$d, $erreurs] = ValidationCompte::motDePasse($_POST);
                if ($erreurs !== []) {
                    $this->vueCompte($fiche, $ref, [], $erreurs, 'Le mot de passe n\'a pas été modifié.', null, 422);
                    return;
                }
                $this->dao->reinitialiserMotDePasse($idPersonnel, $d['mot_de_passe_hash']);
                Rendu::rediriger('compte', ['id' => $idPersonnel, 'ok' => 'mot_passe']);

            case 'chef_designer':
                // Seul un médecin actif, rattaché à un service médical, peut être chef de ce service
                if ($fiche['etat'] !== G::ACTIF || $fiche['code_profil'] !== 'MEDECIN' || $fiche['id_service'] === null
                    || (int) $fiche['est_medical'] !== 1) {
                    $this->vueCompte($fiche, $ref, [], [],
                        'Seul un médecin actif, rattaché à un service médical, peut être désigné chef de service.', null, 409);
                    return;
                }
                $this->dao->designerChef($idPersonnel);
                Rendu::rediriger('compte', ['id' => $idPersonnel, 'ok' => 'chef']);

            case 'chef_retirer':
                $this->dao->retirerChef($idPersonnel);
                Rendu::rediriger('compte', ['id' => $idPersonnel, 'ok' => 'plus_chef']);

            default:
                $this->vueCompte($fiche, $ref, [], [], 'Action inconnue.', null, 400);
        }
    }

    /** Les mots de passe ne sont jamais renvoyés dans le formulaire. */
    private static function sansMotDePasse(array $saisie): array
    {
        unset($saisie['mot_de_passe'], $saisie['mot_de_passe_confirmation']);
        return $saisie;
    }

    private function vueNouveau(array $ref, array $valeurs, array $erreurs, ?string $erreur = null, int $code = 200): void
    {
        Rendu::vue('informaticien/compte_nouveau', [
            'utilisateur' => Session::utilisateur(), 'csrf' => Session::jetonCsrf(),
            'ref' => $ref, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'erreur' => $erreur,
        ], $code);
    }

    private function vueCompte(array $fiche, array $ref, array $valeurs, array $erreurs, ?string $erreur, ?string $info, int $code = 200): void
    {
        Rendu::vue('informaticien/compte', [
            'utilisateur' => Session::utilisateur(), 'csrf' => Session::jetonCsrf(),
            'fiche' => $fiche, 'ref' => $ref, 'matrice' => $this->dao->matrice($fiche['id_habilitation'] !== null ? (int) $fiche['id_habilitation'] : null),
            'soiMeme' => (int) $fiche['id_personnel'] === Session::utilisateur()->id,
            'valeurs' => $valeurs, 'erreurs' => $erreurs, 'erreur' => $erreur, 'info' => $info,
        ], $code);
    }
}
