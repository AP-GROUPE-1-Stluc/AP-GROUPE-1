<?php
use App\Modele\Service\ValidationPriseEnCharge;
use PHPUnit\Framework\TestCase;

/** Contrôles de saisie côté serveur de la décision de prise en charge. */
final class ValidationPriseEnChargeTest extends TestCase
{
    public function testValidationAvecNumeroDePriseEnCharge(): void
    {
        [$d, $e] = ValidationPriseEnCharge::valider(['action' => 'valider', 'numero_pec' => ' pec-123456 ', 'motif_rejet' => 'ignoré'], true);
        $this->assertSame([], $e);
        $this->assertSame(['decision' => 'VALIDEE', 'numero_pec' => 'PEC-123456', 'motif_rejet' => null], $d);
    }

    public function testNumeroObligatoireSeulementSiLePatientAUneMutuelle(): void
    {
        $this->assertArrayHasKey('numero_pec', ValidationPriseEnCharge::valider(['action' => 'valider'], true)[1]);
        $this->assertSame([], ValidationPriseEnCharge::valider(['action' => 'valider'], false)[1]);
    }

    public function testNumeroInvalideRefuse(): void
    {
        $this->assertArrayHasKey('numero_pec', ValidationPriseEnCharge::valider(['action' => 'valider', 'numero_pec' => 'x'], true)[1]);
        $this->assertArrayHasKey('numero_pec', ValidationPriseEnCharge::valider(['action' => 'valider', 'numero_pec' => "PEC'; DROP TABLE valide;--"], true)[1]);
    }

    public function testRejetAvecMotifObligatoire(): void
    {
        [$d, $e] = ValidationPriseEnCharge::valider(['action' => 'rejeter', 'motif_rejet' => 'Droits AMO expirés.', 'numero_pec' => 'ignoré'], true);
        $this->assertSame([], $e);
        $this->assertSame(['decision' => 'REJETEE', 'numero_pec' => null, 'motif_rejet' => 'Droits AMO expirés.'], $d);

        $this->assertArrayHasKey('motif_rejet', ValidationPriseEnCharge::valider(['action' => 'rejeter', 'motif_rejet' => '  '], true)[1]);
        $this->assertArrayHasKey('motif_rejet', ValidationPriseEnCharge::valider(['action' => 'rejeter', 'motif_rejet' => str_repeat('a', 256)], true)[1]);
    }

    public function testActionInconnueRefusee(): void
    {
        $this->assertArrayHasKey('action', ValidationPriseEnCharge::valider([], true)[1]);
        $this->assertArrayHasKey('action', ValidationPriseEnCharge::valider(['action' => 'supprimer'], true)[1]);
    }
}
