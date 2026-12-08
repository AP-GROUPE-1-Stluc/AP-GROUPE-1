<?php
use App\Modele\Service\ValidationPeriode;
use PHPUnit\Framework\TestCase;

/** Choix de la période des statistiques : mois, trimestre, dates libres, service. */
final class ValidationPeriodeTest extends TestCase
{
    private function valider(array $saisie): array
    {
        return ValidationPeriode::valider($saisie, [1, 2, 3], new DateTimeImmutable('2026-12-08'));
    }

    public function testMois(): void
    {
        [$p, $e] = $this->valider(['type' => 'mois', 'mois' => '2026-11']);
        $this->assertSame([], $e);
        $this->assertSame(['2026-11-01', '2026-11-30', 'Novembre 2026'], [$p['debut']->format('Y-m-d'), $p['fin']->format('Y-m-d'), $p['libelle']]);
        [$p] = $this->valider(['type' => 'mois', 'mois' => '2028-02']);
        $this->assertSame('2028-02-29', $p['fin']->format('Y-m-d'));   // année bissextile
    }

    public function testMoisParDefautLeMoisCourant(): void
    {
        [$p, $e] = $this->valider([]);
        $this->assertSame([], $e);
        $this->assertSame('Décembre 2026', $p['libelle']);
    }

    public function testTrimestre(): void
    {
        [$p, $e] = $this->valider(['type' => 'trimestre', 'annee' => '2026', 'trimestre' => '4']);
        $this->assertSame([], $e);
        $this->assertSame(['2026-10-01', '2026-12-31', '4e trimestre 2026'], [$p['debut']->format('Y-m-d'), $p['fin']->format('Y-m-d'), $p['libelle']]);
        $this->assertArrayHasKey('trimestre', $this->valider(['type' => 'trimestre', 'annee' => '2026', 'trimestre' => '5'])[1]);
    }

    public function testDatesLibres(): void
    {
        [$p, $e] = $this->valider(['type' => 'libre', 'date_debut' => '2026-11-15', 'date_fin' => '2026-11-18']);
        $this->assertSame([], $e);
        $this->assertSame('Du 15/11/2026 au 18/11/2026', $p['libelle']);
        $this->assertArrayHasKey('date_fin', $this->valider(['type' => 'libre', 'date_debut' => '2026-11-18', 'date_fin' => '2026-11-15'])[1]);
        $this->assertArrayHasKey('date_fin', $this->valider(['type' => 'libre', 'date_debut' => '2025-01-01', 'date_fin' => '2026-12-31'])[1]);
        $this->assertArrayHasKey('date_debut', $this->valider(['type' => 'libre', 'date_debut' => '15/11/2026', 'date_fin' => '2026-11-18'])[1]);
    }

    public function testFiltreService(): void
    {
        $this->assertSame(2, $this->valider(['id_service' => '2'])[0]['id_service']);
        $this->assertNull($this->valider(['id_service' => ''])[0]['id_service']);
        $this->assertArrayHasKey('id_service', $this->valider(['id_service' => '99'])[1]);
        $this->assertArrayHasKey('type', $this->valider(['type' => 'semaine'])[1]);
    }
}
