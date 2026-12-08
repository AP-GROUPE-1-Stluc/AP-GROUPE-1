<?php
/**
 * CONTRÔLEUR FRONTAL : toutes les pages passent par ce fichier (index.php?page=...).
 * C'est ici que la protection CÔTÉ SERVEUR est appliquée, avant tout affichage.
 */
declare(strict_types=1);

require __DIR__ . '/../app/autoload.php';
require __DIR__ . '/../app/fonctions.php';

use App\Controleur\ConnexionControleur;
use App\Controleur\DeconnexionControleur;
use App\Controleur\GestionComptesControleur;
use App\Controleur\PreadmissionControleur;
use App\Controleur\PriseEnChargeControleur;
use App\Controleur\Rendu;
use App\Controleur\Session;
use App\Controleur\StatistiquesControleur;
use App\Controleur\VoletMedicalControleur;
use App\Modele\Dao\CompteDaoPdo;
use App\Modele\Dao\Database;
use App\Modele\Dao\GestionComptesDaoPdo;
use App\Modele\Dao\PreadmissionDaoPdo;
use App\Modele\Dao\PriseEnChargeDaoPdo;
use App\Modele\Dao\StatistiquesDaoPdo;
use App\Modele\Dao\VoletMedicalDaoPdo;
use App\Modele\Service\AuthService;
use App\Modele\Service\ControleAcces;

Session::demarrer();
$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'connexion';

// 1. Protection des pages : session + profil vérifiés côté serveur
if (ControleAcces::estProtegee($page)) {
    switch (ControleAcces::verifier(Session::utilisateur(), $page)) {
        case ControleAcces::NON_CONNECTE:
            Rendu::rediriger('connexion');
        case ControleAcces::INTERDIT:
            Rendu::vue('erreur403', [], 403);
            exit;
    }
    // Compte suspendu ou révoqué depuis l'ouverture de la session : déconnexion immédiate
    try {
        $utilisateur = Session::utilisateur();
        if (!(new CompteDaoPdo(Database::connexion()))->estToujoursAutorise($utilisateur->id, $utilisateur->profil)) {
            Session::detruire();
            Rendu::rediriger('connexion');
        }
    } catch (\PDOException $e) {
        error_log('Base de données inaccessible : ' . $e->getMessage());
        Rendu::vue('erreur500', [], 500);
        exit;
    }
    header('Cache-Control: no-store');   // pas de page en cache après déconnexion
}

// 2. Aiguillage vers le bon contrôleur
switch ($page) {
    case 'connexion':
        $controleur = new ConnexionControleur(fn() => new AuthService(new CompteDaoPdo(Database::connexion())));
        $_SERVER['REQUEST_METHOD'] === 'POST' ? $controleur->traiter() : $controleur->afficher();
        break;

    case 'deconnexion':
        (new DeconnexionControleur())->deconnecter();
        break;

    case 'accueil_informaticien':       // gestion des comptes et des habilitations
    case 'compte_nouveau':
    case 'compte':
        try {
            $controleur = new GestionComptesControleur(new GestionComptesDaoPdo(Database::connexion()));
            match ($page) {
                'accueil_informaticien' => $controleur->liste(),
                'compte_nouveau'        => $controleur->nouveau(),
                'compte'                => $controleur->compte(),
            };
        } catch (\PDOException $e) {
            error_log('Base de données inaccessible : ' . $e->getMessage());
            Rendu::vue('erreur500', [], 500);
        }
        break;

    case 'statistiques':                // taux d'occupation des chambres
        try {
            (new StatistiquesControleur(new StatistiquesDaoPdo(Database::connexion())))->afficher();
        } catch (\PDOException $e) {
            error_log('Base de données inaccessible : ' . $e->getMessage());
            Rendu::vue('erreur500', [], 500);
        }
        break;

    case 'accueil_administratif':       // pré-admissions à valider
    case 'prise_en_charge':
        try {
            $controleur = new PriseEnChargeControleur(new PriseEnChargeDaoPdo(Database::connexion()));
            $page === 'accueil_administratif' ? $controleur->liste() : $controleur->dossier();
        } catch (\PDOException $e) {
            error_log('Base de données inaccessible : ' . $e->getMessage());
            Rendu::vue('erreur500', [], 500);
        }
        break;

    case 'accueil_medecin':             // liste des pré-admissions du médecin
    case 'volet_medical':
        try {
            $controleur = new VoletMedicalControleur(new VoletMedicalDaoPdo(Database::connexion()));
            $page === 'accueil_medecin' ? $controleur->liste() : $controleur->dossier();
        } catch (\PDOException $e) {
            error_log('Base de données inaccessible : ' . $e->getMessage());
            Rendu::vue('erreur500', [], 500);
        }
        break;

    case 'accueil_secretaire':          // tableau de bord : liste des pré-admissions
    case 'preadmission_patient':
    case 'preadmission_sejour':
    case 'preadmission_confirmation':
        try {
            $controleur = new PreadmissionControleur(new PreadmissionDaoPdo(Database::connexion()));
            match ($page) {
                'accueil_secretaire'        => $controleur->tableauDeBord(),
                'preadmission_patient'      => $controleur->patient(),
                'preadmission_sejour'       => $controleur->sejour(),
                'preadmission_confirmation' => $controleur->confirmation(),
            };
        } catch (\PDOException $e) {
            error_log('Base de données inaccessible : ' . $e->getMessage());
            Rendu::vue('erreur500', [], 500);
        }
        break;

    default:
        Rendu::vue('erreur404', [], 404);
}
