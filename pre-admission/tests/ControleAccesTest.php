<?php
use App\Modele\Entite\Profil;
use App\Modele\Entite\Utilisateur;
use App\Modele\Service\ControleAcces;
use PHPUnit\Framework\TestCase;

/** Protection des pages : session obligatoire et profil autorisé. */
final class ControleAccesTest extends TestCase
{
    private static function utilisateur(Profil $p): Utilisateur
    {
        return new Utilisateur(1, 'test', 'NOM', 'Prenom', $p);
    }

    public function testPageProtegeeSansSessionRefusee(): void
    {
        foreach (array_keys(ControleAcces::PAGES_PROTEGEES) as $page) {
            $this->assertSame(ControleAcces::NON_CONNECTE, ControleAcces::verifier(null, $page), $page);
        }
    }

    public function testChaqueProfilAccedeSeulementASonEcran(): void
    {
        foreach (Profil::cases() as $profil) {
            foreach (Profil::cases() as $autre) {
                $attendu = $profil === $autre ? ControleAcces::AUTORISE : ControleAcces::INTERDIT;
                $this->assertSame($attendu,
                    ControleAcces::verifier(self::utilisateur($profil), $autre->pageAccueil()),
                    "{$profil->value} sur {$autre->pageAccueil()}");
            }
        }
    }

    public function testSecretaireNePeutPasOuvrirEcranMedecin(): void
    {
        $this->assertSame(ControleAcces::INTERDIT,
            ControleAcces::verifier(self::utilisateur(Profil::SECRETAIRE), 'accueil_medecin'));
    }

    public function testCreationPreadmissionReserveeALaSecretaire(): void
    {
        foreach (['preadmission_patient', 'preadmission_sejour', 'preadmission_confirmation'] as $page) {
            $this->assertTrue(ControleAcces::estProtegee($page), $page);
            $this->assertSame(ControleAcces::NON_CONNECTE, ControleAcces::verifier(null, $page), $page);
            foreach (Profil::cases() as $profil) {
                $attendu = $profil === Profil::SECRETAIRE ? ControleAcces::AUTORISE : ControleAcces::INTERDIT;
                $this->assertSame($attendu, ControleAcces::verifier(self::utilisateur($profil), $page),
                    "{$profil->value} sur $page");
            }
        }
    }

    public function testVoletMedicalReserveAuMedecin(): void
    {
        $this->assertSame(ControleAcces::NON_CONNECTE, ControleAcces::verifier(null, 'volet_medical'));
        foreach (Profil::cases() as $profil) {
            $attendu = $profil === Profil::MEDECIN ? ControleAcces::AUTORISE : ControleAcces::INTERDIT;
            $this->assertSame($attendu, ControleAcces::verifier(self::utilisateur($profil), 'volet_medical'), $profil->value);
        }
    }

    public function testResponsableEnEcritureChefDeServiceEnLectureAutresRefuses(): void
    {
        $dossier = ['id_personnel_responsable' => 1, 'id_chef_service' => 7, 'statut' => 'EN_ATTENTE_VALIDATION'];
        $responsable = self::utilisateur(Profil::MEDECIN);                                  // id 1
        $chef        = new Utilisateur(7, 'chef', 'CHEF', 'Service', Profil::MEDECIN);
        $autre       = new Utilisateur(8, 'autre', 'AUTRE', 'Medecin', Profil::MEDECIN);

        $this->assertSame(ControleAcces::ECRITURE, ControleAcces::niveauVoletMedical($responsable, $dossier));
        $this->assertSame(ControleAcces::LECTURE, ControleAcces::niveauVoletMedical($chef, $dossier));
        $this->assertNull(ControleAcces::niveauVoletMedical($autre, $dossier));
        $this->assertNull(ControleAcces::niveauVoletMedical($chef, ['statut' => 'BROUILLON'] + $dossier));      // pas les brouillons
        $this->assertNull(ControleAcces::niveauVoletMedical($chef, ['id_chef_service' => null] + $dossier));    // service sans chef
        $administratifId7 = new Utilisateur(7, 'adm', 'ADM', 'Ini', Profil::ADMINISTRATIF);
        $this->assertNull(ControleAcces::niveauVoletMedical($administratifId7, $dossier));                       // seul un médecin
    }

    public function testVoletMedicalReserveAuMedecinResponsable(): void
    {
        $dossier = ['id_personnel_responsable' => 1, 'statut' => 'EN_ATTENTE_VALIDATION'];
        $medecin = self::utilisateur(Profil::MEDECIN);                       // id 1 : responsable
        $autreMedecin = new Utilisateur(7, 'autre', 'AUTRE', 'Medecin', Profil::MEDECIN);

        $this->assertTrue(ControleAcces::peutOuvrirVoletMedical($medecin, $dossier));
        $this->assertFalse(ControleAcces::peutOuvrirVoletMedical($autreMedecin, $dossier));   // pas son patient
        $this->assertFalse(ControleAcces::peutOuvrirVoletMedical(null, $dossier));            // sans session
        $this->assertFalse(ControleAcces::peutOuvrirVoletMedical($medecin, null));            // dossier inexistant
        $this->assertFalse(ControleAcces::peutOuvrirVoletMedical($medecin, ['statut' => 'BROUILLON'] + $dossier));
        foreach ([Profil::SECRETAIRE, Profil::ADMINISTRATIF, Profil::INFORMATICIEN] as $profil) {
            $this->assertFalse(ControleAcces::peutOuvrirVoletMedical(self::utilisateur($profil), $dossier), $profil->value);
        }
    }

    public function testPriseEnChargeReserveeAuDepartementAdministratif(): void
    {
        foreach (['accueil_administratif', 'prise_en_charge', 'statistiques'] as $page) {
            $this->assertSame(ControleAcces::NON_CONNECTE, ControleAcces::verifier(null, $page), $page);
            foreach (Profil::cases() as $profil) {
                $attendu = $profil === Profil::ADMINISTRATIF ? ControleAcces::AUTORISE : ControleAcces::INTERDIT;
                $this->assertSame($attendu, ControleAcces::verifier(self::utilisateur($profil), $page), "{$profil->value} sur $page");
            }
        }
        // Cloisonnement : le département administratif n'ouvre jamais le volet médical
        $this->assertSame(ControleAcces::INTERDIT, ControleAcces::verifier(self::utilisateur(Profil::ADMINISTRATIF), 'volet_medical'));
    }

    public function testGestionDesComptesReserveeALInformaticien(): void
    {
        foreach (['accueil_informaticien', 'compte_nouveau', 'compte'] as $page) {
            $this->assertSame(ControleAcces::NON_CONNECTE, ControleAcces::verifier(null, $page), $page);
            foreach (Profil::cases() as $profil) {
                $attendu = $profil === Profil::INFORMATICIEN ? ControleAcces::AUTORISE : ControleAcces::INTERDIT;
                $this->assertSame($attendu, ControleAcces::verifier(self::utilisateur($profil), $page), "{$profil->value} sur $page");
            }
        }
        // Séparation des rôles : l'informaticien n'ouvre aucune page de données patient
        foreach (['accueil_secretaire', 'preadmission_patient', 'volet_medical', 'prise_en_charge'] as $page) {
            $this->assertSame(ControleAcces::INTERDIT, ControleAcces::verifier(self::utilisateur(Profil::INFORMATICIEN), $page), $page);
        }
    }

    public function testConnexionEtDeconnexionNeSontPasProtegees(): void
    {
        $this->assertFalse(ControleAcces::estProtegee('connexion'));
        $this->assertFalse(ControleAcces::estProtegee('deconnexion'));
    }
}
