<?php
use App\Modele\Dao\PriseEnChargeDaoPdo;
use PHPUnit\Framework\TestCase;

/** Validation de la prise en charge sur une base SQLite en mémoire (mêmes tables que MySQL, sans XAMPP). */
final class PriseEnChargeDaoPdoTest extends TestCase
{
    private PDO $pdo;
    private PriseEnChargeDaoPdo $dao;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        foreach ([
            'CREATE TABLE service (id_service INTEGER PRIMARY KEY, nom_service TEXT)',
            'CREATE TABLE personnel (id_personnel INTEGER PRIMARY KEY, nom TEXT, prenom TEXT)',
            'CREATE TABLE patient (id_patient INTEGER PRIMARY KEY, civilite TEXT, nom_usage TEXT, nom_naissance TEXT, prenom TEXT,
                sexe TEXT, date_naissance TEXT, numero_securite_sociale TEXT, cle_nir TEXT)',
            'CREATE TABLE preadmission (id_preadmission INTEGER PRIMARY KEY, statut TEXT, date_saisie TEXT, motif_hospitalisation TEXT,
                type_sejour TEXT, date_prevue_admission TEXT, heure_prevue_admission TEXT, duree_prevue_nuits INTEGER,
                chambre_particuliere INTEGER, id_patient INTEGER REFERENCES patient, id_personnel_responsable INTEGER REFERENCES personnel,
                id_service INTEGER REFERENCES service)',
            'CREATE TABLE organisme_amo (id_organisme INTEGER PRIMARY KEY, nom_organisme TEXT, code_caisse TEXT)',
            'CREATE TABLE est_couvert_par (id_patient INTEGER, id_organisme INTEGER, regime TEXT, exoneration_ald TEXT,
                date_fin_droits TEXT, date_lecture_vitale TEXT)',
            'CREATE TABLE mutuelle (id_mutuelle INTEGER PRIMARY KEY, nom_mutuelle TEXT)',
            'CREATE TABLE est_affilie (id_patient INTEGER, id_mutuelle INTEGER, numero_adherent TEXT)',
            'CREATE TABLE valide (id_preadmission INTEGER PRIMARY KEY REFERENCES preadmission, id_personnel INTEGER NOT NULL REFERENCES personnel,
                date_validation TEXT NOT NULL, decision TEXT NOT NULL, numero_pec TEXT, motif_rejet TEXT)',
            // Tables du volet médical : présentes en base, mais jamais lues par ce DAO (cloisonnement)
            "CREATE TABLE dossier_medical (id_patient INTEGER PRIMARY KEY, antecedents_detail TEXT)",
        ] as $sql) {
            $this->pdo->exec($sql);
        }
        $this->pdo->exec("INSERT INTO service VALUES (1, 'Orthopédie')");
        $this->pdo->exec("INSERT INTO personnel VALUES (2, 'LEROY', 'Sophie'), (3, 'QUIRION', 'Camille')");
        $this->pdo->exec("INSERT INTO patient VALUES (1, 'M.', 'MOREL', 'MOREL', 'Paul', 'M', '1985-07-14', '1850775123456', '12'),
                                                     (2, 'Mme', 'DURAND', NULL, 'Léa', 'F', '1990-01-01', '2900175123456', '34')");
        $this->pdo->exec("INSERT INTO preadmission VALUES
            (1, 'EN_ATTENTE_VALIDATION', '2026-11-30', 'Arthroscopie', 'AMBULATOIRE', '2026-12-20', '08:00', NULL, 0, 1, 2, 1),
            (2, 'EN_ATTENTE_VALIDATION', '2026-11-30', 'Prothèse',     'HOSPITALISATION_COMPLETE', '2026-12-10', '07:30', 3, 1, 2, 2, 1),
            (3, 'BROUILLON',             '2026-11-30', 'Brouillon',    'AMBULATOIRE', '2026-12-05', '09:00', NULL, 0, 1, 2, 1)");
        $this->pdo->exec("INSERT INTO organisme_amo VALUES (1, 'CPAM du Rhône', '691')");
        $this->pdo->exec("INSERT INTO est_couvert_par VALUES (1, 1, 'Régime général', NULL, '2027-06-30', '2026-11-03')");
        $this->pdo->exec("INSERT INTO mutuelle VALUES (2, 'MGEN')");
        $this->pdo->exec("INSERT INTO est_affilie VALUES (1, 2, 'MG-1')");
        $this->pdo->exec("INSERT INTO dossier_medical VALUES (1, 'Donnée de santé confidentielle')");
        $this->dao = new PriseEnChargeDaoPdo($this->pdo);
    }

    public function testListeATraiterSansBrouillonLaPlusProcheDEntreeEnPremier(): void
    {
        $liste = $this->dao->aTraiter();
        $this->assertSame([2, 1], array_map('intval', array_column($liste, 'id_preadmission')));
        $this->assertSame('MGEN', $liste[1]['nom_mutuelle']);
        $this->assertNull($liste[0]['nom_mutuelle']);
    }

    public function testDossierNeContientAucuneDonneeMedicale(): void
    {
        $dossier = $this->dao->dossier(1);
        $this->assertSame('CPAM du Rhône', $dossier['nom_organisme']);
        $this->assertSame('MGEN', $dossier['nom_mutuelle']);
        $this->assertStringNotContainsString('confidentielle', json_encode($dossier, JSON_UNESCAPED_UNICODE));
        $this->assertArrayNotHasKey('antecedents_detail', $dossier);
        $this->assertNull($this->dao->dossier(3));   // brouillon : pas transmis au département administratif
    }

    public function testValidationMetAJourLeStatutEtTraceLAgent(): void
    {
        $ok = $this->dao->decider(1, 3, ['decision' => 'VALIDEE', 'numero_pec' => 'PEC-123456', 'motif_rejet' => null], '2026-12-01 11:00:00');
        $this->assertTrue($ok);
        $dossier = $this->dao->dossier(1);
        $this->assertSame('VALIDEE', $dossier['statut']);
        $this->assertSame('PEC-123456', $dossier['numero_pec']);
        $this->assertSame('QUIRION', $dossier['agent_nom']);
        $this->assertSame('2026-12-01 11:00:00', $dossier['date_validation']);
        $this->assertSame([2], array_map('intval', array_column($this->dao->aTraiter(), 'id_preadmission')));
    }

    public function testRejetAvecMotif(): void
    {
        $this->assertTrue($this->dao->decider(2, 3, ['decision' => 'REJETEE', 'numero_pec' => null, 'motif_rejet' => 'Pas de couverture AMO.'], '2026-12-01 11:00:00'));
        $dossier = $this->dao->dossier(2);
        $this->assertSame('REJETEE', $dossier['statut']);
        $this->assertSame('Pas de couverture AMO.', $dossier['motif_rejet']);
        $this->assertSame('REJETEE', $this->dao->decisionsRecentes()[0]['decision']);
    }

    public function testPasDeDoubleTraitement(): void
    {
        $this->dao->decider(1, 3, ['decision' => 'VALIDEE', 'numero_pec' => 'PEC-1', 'motif_rejet' => null], '2026-12-01 11:00:00');
        $this->assertFalse($this->dao->decider(1, 3, ['decision' => 'REJETEE', 'numero_pec' => null, 'motif_rejet' => 'Trop tard'], '2026-12-01 11:05:00'));
        $this->assertFalse($this->dao->decider(3, 3, ['decision' => 'VALIDEE', 'numero_pec' => 'PEC-2', 'motif_rejet' => null]));   // brouillon
        $this->assertSame('VALIDEE', $this->dao->dossier(1)['statut']);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM valide')->fetchColumn());
    }
}
