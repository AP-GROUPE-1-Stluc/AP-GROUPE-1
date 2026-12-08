<?php
use App\Modele\Service\TauxOccupation;
use PHPUnit\Framework\TestCase;

/**
 * Taux d'occupation : chaque résultat attendu ci-dessous a été calculé À LA MAIN sur le jeu de données
 * fictives de bdd/evolution_05_occupations_fictives.sql (3 lits par service, sauf Anesthésie : 0).
 *
 * Novembre 2026 = 30 nuits ; 3 lits x 30 = 90 nuits possibles par service.
 *   Chirurgie digestive : 01/11 -> 11/11 = 10 nuits ; 05/11 -> 25/11 = 20 nuits ;
 *                         28/10 -> 03/11 = 2 nuits en novembre (1er et 2)          => 32 / 90 = 35,6 %
 *   Cardiologie         : 01/11 -> 01/12 = 30 nuits ; 10/11 -> 20/11 = 10 nuits ;
 *                         25/11 -> 05/12 = 6 nuits en novembre (25 au 30)          => 46 / 90 = 51,1 %
 *   Orthopédie          : 15/11 -> 18/11 = 3 nuits                                 =>  3 / 90 =  3,3 %
 *   Tous les services   : 81 / 270                                                 => 30,0 %
 */
final class TauxOccupationTest extends TestCase
{
    private const SERVICES = [
        ['id' => 1, 'nom' => 'Chirurgie digestive', 'lits' => 3],
        ['id' => 2, 'nom' => 'Cardiologie', 'lits' => 3],
        ['id' => 3, 'nom' => 'Orthopédie', 'lits' => 3],
        ['id' => 4, 'nom' => 'Anesthésie', 'lits' => 0],
    ];

    /** Les 7 occupations fictives du script d'évolution n° 5. */
    public static function occupationsFictives(): array
    {
        return [
            ['id_service' => 1, 'date_entree' => '2026-11-01 14:00:00', 'date_sortie' => '2026-11-11 10:00:00'],
            ['id_service' => 1, 'date_entree' => '2026-11-05 14:00:00', 'date_sortie' => '2026-11-25 10:00:00'],
            ['id_service' => 1, 'date_entree' => '2026-10-28 14:00:00', 'date_sortie' => '2026-11-03 10:00:00'],
            ['id_service' => 2, 'date_entree' => '2026-11-01 14:00:00', 'date_sortie' => '2026-12-01 10:00:00'],
            ['id_service' => 2, 'date_entree' => '2026-11-10 14:00:00', 'date_sortie' => '2026-11-20 10:00:00'],
            ['id_service' => 2, 'date_entree' => '2026-11-25 14:00:00', 'date_sortie' => '2026-12-05 10:00:00'],
            ['id_service' => 3, 'date_entree' => '2026-11-15 14:00:00', 'date_sortie' => '2026-11-18 10:00:00'],
        ];
    }

    private function novembre(): array
    {
        return TauxOccupation::calculer(self::SERVICES, self::occupationsFictives(),
            new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30'));
    }

    public function testNovembreVerifieALaMain(): void
    {
        $r = $this->novembre();
        $parService = array_column($r['services'], null, 'nom');

        $this->assertSame(30, $r['periode']['nuits']);
        $this->assertSame([32, 90, 35.6], [$parService['Chirurgie digestive']['nuits_occupees'], $parService['Chirurgie digestive']['nuits_possibles'], $parService['Chirurgie digestive']['taux']]);
        $this->assertSame([46, 90, 51.1], [$parService['Cardiologie']['nuits_occupees'], $parService['Cardiologie']['nuits_possibles'], $parService['Cardiologie']['taux']]);
        $this->assertSame([3, 90, 3.3], [$parService['Orthopédie']['nuits_occupees'], $parService['Orthopédie']['nuits_possibles'], $parService['Orthopédie']['taux']]);
        $this->assertSame([9, 81, 270, 30.0], [$r['total']['lits'], $r['total']['nuits_occupees'], $r['total']['nuits_possibles'], $r['total']['taux']]);
    }

    public function testServiceSansChambreSansObjet(): void
    {
        $anesthesie = array_column($this->novembre()['services'], null, 'nom')['Anesthésie'];
        $this->assertSame(0, $anesthesie['nuits_possibles']);
        $this->assertNull($anesthesie['taux']);
    }

    public function testJourDeSortieNonCompte(): void
    {
        // Entrée le 15, sortie le 18 : nuits du 15, 16 et 17 = 3 (pas le 18)
        $r = TauxOccupation::calculer([['id' => 1, 'nom' => 'S', 'lits' => 1]],
            [['id_service' => 1, 'date_entree' => '2026-11-15 23:00:00', 'date_sortie' => '2026-11-18 06:00:00']],
            new DateTimeImmutable('2026-11-15'), new DateTimeImmutable('2026-11-18'));
        $this->assertSame(3, $r['services'][0]['nuits_occupees']);
        $this->assertSame(4, $r['periode']['nuits']);   // 15, 16, 17, 18 inclus
        $this->assertSame(75.0, $r['services'][0]['taux']);
    }

    public function testSejourQuiDebordeEstCoupeAuxBornesDeLaPeriode(): void
    {
        // Période du 01/11 au 02/11 (2 nuits) ; séjour du 28/10 au 03/11 => 2 nuits comptées
        $r = TauxOccupation::calculer([['id' => 1, 'nom' => 'S', 'lits' => 1]],
            [['id_service' => 1, 'date_entree' => '2026-10-28 14:00:00', 'date_sortie' => '2026-11-03 10:00:00']],
            new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-02'));
        $this->assertSame(2, $r['services'][0]['nuits_occupees']);
        $this->assertSame(100.0, $r['services'][0]['taux']);
    }

    public function testSejourEnCoursCompteJusquALaFinDeLaPeriode(): void
    {
        $r = TauxOccupation::calculer([['id' => 1, 'nom' => 'S', 'lits' => 2]],
            [['id_service' => 1, 'date_entree' => '2026-11-21 14:00:00', 'date_sortie' => null]],
            new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30'));
        $this->assertSame(10, $r['services'][0]['nuits_occupees']);   // du 21 au 30 inclus
        $this->assertSame(16.7, $r['services'][0]['taux']);          // 10 / 60
    }

    public function testPeriodeSansOccupationEtDureeMoyenne(): void
    {
        $r = TauxOccupation::calculer(self::SERVICES, self::occupationsFictives(),
            new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-31'));
        $this->assertSame(0.0, $r['total']['taux']);
        $this->assertNull($r['duree_moyenne']);

        // Novembre : durées complètes 10, 20, 6, 30, 10, 10, 3 = 89 nuits / 7 séjours = 12,7
        $this->assertSame(12.7, $this->novembre()['duree_moyenne']);
    }

    public function testQuatriemeTrimestre(): void
    {
        // T4 2026 = 92 nuits ; 3 lits => 276 nuits possibles par service
        // Chirurgie : 10 + 20 + 6 (28/10 -> 03/11 entier) = 36 => 13,0 % ; Cardiologie : 30 + 10 + 10 = 50 => 18,1 %
        $r = TauxOccupation::calculer(self::SERVICES, self::occupationsFictives(),
            new DateTimeImmutable('2026-10-01'), new DateTimeImmutable('2026-12-31'));
        $parService = array_column($r['services'], null, 'nom');
        $this->assertSame(92, $r['periode']['nuits']);
        $this->assertSame([36, 13.0], [$parService['Chirurgie digestive']['nuits_occupees'], $parService['Chirurgie digestive']['taux']]);
        $this->assertSame([50, 18.1], [$parService['Cardiologie']['nuits_occupees'], $parService['Cardiologie']['taux']]);
    }
}
