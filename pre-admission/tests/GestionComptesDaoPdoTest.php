<?php
use App\Modele\Dao\CompteDaoPdo;
use App\Modele\Dao\GestionComptesDaoPdo as G;
use App\Modele\Entite\Profil;
use App\Modele\Service\AuthService;
use App\Modele\Service\ValidationCompte;
use PHPUnit\Framework\TestCase;

/**
 * Gestion des comptes sur une base SQLite en mémoire, avec la VRAIE authentification (AuthService + CompteDaoPdo) :
 * on vérifie qu'un compte suspendu ou révoqué ne peut plus se connecter.
 */
final class GestionComptesDaoPdoTest extends TestCase
{
    private PDO $pdo;
    private G $dao;
    private AuthService $auth;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        foreach ([
            'CREATE TABLE service (id_service INTEGER PRIMARY KEY, nom_service TEXT, est_medical INTEGER NOT NULL DEFAULT 1, id_chef_service INTEGER)',
            'CREATE TABLE personnel (id_personnel INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL, prenom TEXT NOT NULL, email TEXT,
                telephone TEXT, fonction TEXT, identifiant TEXT NOT NULL UNIQUE, mot_de_passe_hash TEXT NOT NULL,
                compte_actif INTEGER NOT NULL DEFAULT 1, derniere_connexion TEXT, id_service INTEGER REFERENCES service)',
            'CREATE TABLE habilitation (id_habilitation INTEGER PRIMARY KEY, code_profil TEXT UNIQUE, libelle_role TEXT)',
            'CREATE TABLE possede (id_personnel INTEGER REFERENCES personnel, id_habilitation INTEGER REFERENCES habilitation,
                date_attribution TEXT, date_expiration TEXT, PRIMARY KEY (id_personnel, id_habilitation))',
            'CREATE TABLE module (id_module INTEGER PRIMARY KEY, libelle TEXT)',
            'CREATE TABLE droit (id_habilitation INTEGER, id_module INTEGER, lecture INTEGER, ecriture INTEGER, administration INTEGER)',
        ] as $sql) {
            $this->pdo->exec($sql);
        }
        $this->pdo->exec("INSERT INTO service VALUES (4, 'Anesthésie', 1, NULL), (5, 'Administration', 0, NULL)");
        $this->pdo->exec("INSERT INTO habilitation VALUES (1, 'SECRETAIRE', 'Secrétaire médicale'), (2, 'MEDECIN', 'Médecin'),
            (3, 'ADMINISTRATIF', 'Département administratif'), (4, 'INFORMATICIEN', 'Informaticien admin')");
        $this->pdo->exec("INSERT INTO module VALUES (1, 'Gestion des comptes & droits'), (3, 'Dossier médical')");
        $this->pdo->exec('INSERT INTO droit VALUES (2, 3, 1, 1, 0), (4, 1, 1, 1, 1)');
        $this->dao = new G($this->pdo);
        $this->auth = new AuthService(new CompteDaoPdo($this->pdo));
    }

    /** Crée le compte p.moreau (médecin) avec un mot de passe connu ; renvoie son id. */
    private function creerMedecin(): int
    {
        [$d, $e] = ValidationCompte::creation([
            'nom' => 'MOREAU', 'prenom' => 'Paul', 'id_service' => '4', 'identifiant' => 'p.moreau', 'code_profil' => 'MEDECIN',
            'mot_de_passe' => 'MotDePasse2026', 'mot_de_passe_confirmation' => 'MotDePasse2026',
        ], [4], ['SECRETAIRE', 'MEDECIN', 'ADMINISTRATIF', 'INFORMATICIEN'], []);
        $this->assertSame([], $e);
        return $this->dao->creer($d);
    }

    public function testCompteCreePeutSeConnecterAvecSonProfil(): void
    {
        $id = $this->creerMedecin();
        $fiche = $this->dao->fiche($id);
        $this->assertSame(G::ACTIF, $fiche['etat']);
        $this->assertSame('MEDECIN', $fiche['code_profil']);
        $this->assertNotSame('MotDePasse2026', $this->pdo->query('SELECT mot_de_passe_hash FROM personnel')->fetchColumn());

        $utilisateur = $this->auth->authentifier('p.moreau', 'MotDePasse2026');
        $this->assertNotNull($utilisateur);
        $this->assertSame(Profil::MEDECIN, $utilisateur->profil);
    }

    public function testCompteSuspenduNePeutPlusSeConnecterPuisReactive(): void
    {
        $id = $this->creerMedecin();
        $this->dao->suspendre($id);
        $this->assertSame(G::SUSPENDU, $this->dao->fiche($id)['etat']);
        $this->assertNull($this->auth->authentifier('p.moreau', 'MotDePasse2026'));
        $this->assertFalse((new CompteDaoPdo($this->pdo))->estToujoursAutorise($id, Profil::MEDECIN));   // session en cours fermée

        $this->dao->reactiver($id);
        $this->assertNotNull($this->auth->authentifier('p.moreau', 'MotDePasse2026'));
    }

    public function testCompteRevoqueNePeutPlusSeConnecterEtFicheConservee(): void
    {
        $id = $this->creerMedecin();
        $this->dao->revoquer($id, date('Y-m-d'));

        $fiche = $this->dao->fiche($id);
        $this->assertNotNull($fiche);                                  // révoquer n'est pas supprimer
        $this->assertSame(G::REVOQUE, $fiche['etat']);
        $this->assertNull($fiche['code_profil']);
        $this->assertNull($this->auth->authentifier('p.moreau', 'MotDePasse2026'));
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM possede')->fetchColumn());   // historique gardé

        // Réactiver un compte révoqué ne suffit pas : il faut d'abord lui attribuer un profil
        $this->dao->reactiver($id);
        $this->assertNull($this->auth->authentifier('p.moreau', 'MotDePasse2026'));
        $this->dao->attribuerProfil($id, 'SECRETAIRE', null);
        $this->assertSame(Profil::SECRETAIRE, $this->auth->authentifier('p.moreau', 'MotDePasse2026')->profil);
    }

    public function testUnSeulProfilValideApresChangement(): void
    {
        $id = $this->creerMedecin();
        $this->dao->attribuerProfil($id, 'ADMINISTRATIF', null);
        $valides = $this->pdo->query("SELECT COUNT(*) FROM possede WHERE id_personnel = $id AND (date_expiration IS NULL OR date_expiration >= '" . date('Y-m-d') . "')")->fetchColumn();
        $this->assertSame(1, (int) $valides);
        $this->assertSame(Profil::ADMINISTRATIF, $this->auth->authentifier('p.moreau', 'MotDePasse2026')->profil);
        $this->assertFalse((new CompteDaoPdo($this->pdo))->estToujoursAutorise($id, Profil::MEDECIN));   // ancienne session médecin fermée
    }

    public function testHabilitationExpireeNePermetPlusDeSeConnecter(): void
    {
        $id = $this->creerMedecin();
        $this->pdo->exec("UPDATE possede SET date_expiration = '2000-01-01' WHERE id_personnel = $id");
        $this->assertSame(G::REVOQUE, $this->dao->fiche($id)['etat']);
        $this->assertNull($this->auth->authentifier('p.moreau', 'MotDePasse2026'));
    }

    public function testReinitialisationDuMotDePasse(): void
    {
        $id = $this->creerMedecin();
        [$d] = ValidationCompte::motDePasse(['mot_de_passe' => 'NouveauSecret2027', 'mot_de_passe_confirmation' => 'NouveauSecret2027']);
        $this->dao->reinitialiserMotDePasse($id, $d['mot_de_passe_hash']);
        $this->assertNull($this->auth->authentifier('p.moreau', 'MotDePasse2026'));
        $this->assertNotNull($this->auth->authentifier('p.moreau', 'NouveauSecret2027'));
    }

    private function chefDuService(int $idService): ?int
    {
        $id = $this->pdo->query("SELECT id_chef_service FROM service WHERE id_service = $idService")->fetchColumn();
        return $id === null || $id === false ? null : (int) $id;
    }

    public function testDesignerEtRetirerLeChefDeSonService(): void
    {
        $id = $this->creerMedecin();   // médecin du service Anesthésie (4)
        $this->dao->designerChef($id);
        $this->assertSame($id, $this->chefDuService(4));
        $this->assertSame($id, (int) $this->dao->fiche($id)['id_chef_service']);

        $this->dao->retirerChef($id);
        $this->assertNull($this->chefDuService(4));
    }

    public function testUnCompteRevoqueOuQuiNEstPlusMedecinNEstPlusChef(): void
    {
        $id = $this->creerMedecin();
        $this->dao->designerChef($id);
        $this->dao->attribuerProfil($id, 'ADMINISTRATIF', null);
        $this->assertNull($this->chefDuService(4));

        $this->dao->attribuerProfil($id, 'MEDECIN', null);
        $this->dao->designerChef($id);
        $this->dao->revoquer($id);
        $this->assertNull($this->chefDuService(4));
    }

    public function testMatriceHeriteeDuProfil(): void
    {
        $id = $this->creerMedecin();
        $matrice = array_column($this->dao->matrice((int) $this->dao->fiche($id)['id_habilitation']), null, 'libelle');
        $this->assertEquals(1, $matrice['Dossier médical']['ecriture']);
        $this->assertEquals(0, $matrice['Gestion des comptes & droits']['lecture']);
    }
}
