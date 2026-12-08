<?php
use App\Modele\Dao\StatistiquesDaoPdo;
use App\Modele\Service\TauxOccupation;
use PHPUnit\Framework\TestCase;

/** Statistiques d'occupation sur une base SQLite en mémoire, avec le jeu de données fictives. */
final class StatistiquesDaoPdoTest extends TestCase
{
    private PDO $pdo;
    private StatistiquesDaoPdo $dao;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('CREATE TABLE service (id_service INTEGER PRIMARY KEY, nom_service TEXT, est_medical INTEGER)');
        $this->pdo->exec('CREATE TABLE chambre (numero_chambre TEXT PRIMARY KEY, nb_lits INTEGER, id_service INTEGER)');
        $this->pdo->exec('CREATE TABLE patient (id_patient INTEGER PRIMARY KEY, nom_usage TEXT, prenom TEXT)');
        $this->pdo->exec('CREATE TABLE occupation (id_occupation INTEGER PRIMARY KEY, date_entree TEXT, date_sortie TEXT,
            numero_lit INTEGER, id_patient INTEGER, numero_chambre TEXT)');
        $this->pdo->exec("INSERT INTO service VALUES (1, 'Chirurgie digestive', 1), (2, 'Cardiologie', 1), (3, 'Orthopédie', 1),
            (4, 'Anesthésie', 1), (5, 'Administration', 0)");
        $this->pdo->exec("INSERT INTO chambre VALUES ('A101', 1, 1), ('A102', 2, 1), ('A201', 1, 2), ('A202', 2, 2), ('B101', 1, 3), ('B102', 2, 3)");
        $this->pdo->exec("INSERT INTO patient VALUES (1, 'FICTIF-STAT', 'Alain')");
        $this->pdo->exec("INSERT INTO occupation (date_entree, date_sortie, numero_lit, id_patient, numero_chambre) VALUES
            ('2026-11-01 14:00:00', '2026-11-11 10:00:00', 1, 1, 'A101'), ('2026-11-05 14:00:00', '2026-11-25 10:00:00', 1, 1, 'A102'),
            ('2026-10-28 14:00:00', '2026-11-03 10:00:00', 2, 1, 'A102'), ('2026-11-01 14:00:00', '2026-12-01 10:00:00', 1, 1, 'A201'),
            ('2026-11-10 14:00:00', '2026-11-20 10:00:00', 1, 1, 'A202'), ('2026-11-25 14:00:00', '2026-12-05 10:00:00', 2, 1, 'A202'),
            ('2026-11-15 14:00:00', '2026-11-18 10:00:00', 1, 1, 'B101'), ('2026-06-01 14:00:00', '2026-06-05 10:00:00', 1, 1, 'B101')");
        $this->dao = new StatistiquesDaoPdo($this->pdo);
    }

    public function testServicesMedicauxAvecLeurNombreDeLits(): void
    {
        $lits = array_column($this->dao->services(), 'lits', 'nom');
        $this->assertEquals(['Anesthésie' => 0, 'Cardiologie' => 3, 'Chirurgie digestive' => 3, 'Orthopédie' => 3], $lits);   // pas Administration
        $this->assertCount(1, $this->dao->services(2));
    }

    public function testOccupationsDeLaPeriodeSansIdentiteDesPatients(): void
    {
        $occupations = $this->dao->occupations('2026-11-01', '2026-11-30');
        $this->assertCount(7, $occupations);   // pas celle de juin
        $this->assertSame(['id_service', 'date_entree', 'date_sortie'], array_keys($occupations[0]));
        $this->assertCount(3, $this->dao->occupations('2026-11-01', '2026-11-30', 2));
    }

    public function testCalculCompletSurNovembre(): void
    {
        $r = TauxOccupation::calculer($this->dao->services(), $this->dao->occupations('2026-11-01', '2026-11-30'),
            new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30'));
        $this->assertSame(30.0, $r['total']['taux']);   // 81 / 270, vérifié à la main
    }
}
