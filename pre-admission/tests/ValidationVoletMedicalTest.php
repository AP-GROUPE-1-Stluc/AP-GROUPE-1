<?php
use App\Modele\Service\ValidationVoletMedical;
use PHPUnit\Framework\TestCase;

/** Contrôles de saisie côté serveur du volet médical. */
final class ValidationVoletMedicalTest extends TestCase
{
    private const PATHOLOGIES = [1, 2, 3];
    private const MEDICAMENTS = [10, 11];
    private const TRAITEMENTS = ['2|10|2026-11-30 10:00:00'];

    public static function saisieValide(): array
    {
        return [
            'antecedents_detail' => 'Appendicectomie en 2005.',
            'pathologies'        => ['1', '2'],
            'allergies_detail'   => 'Pénicilline (urticaire).',
            'nouveau_medicament' => '10', 'nouveau_dosage' => '400 mg', 'nouveau_frequence' => '3x/j', 'nouveau_voie' => 'Orale',
            'avis_detaille'      => 'Aucune contre-indication.',
            'avis_global'        => 'FAVORABLE',
        ];
    }

    private function valider(array $modifications): array
    {
        return ValidationVoletMedical::valider(array_merge(self::saisieValide(), $modifications),
            self::PATHOLOGIES, self::MEDICAMENTS, self::TRAITEMENTS);
    }

    public function testSaisieValideAccepteeEtNettoyee(): void
    {
        [$d, $e] = $this->valider([]);
        $this->assertSame([], $e);
        $this->assertSame([1, 2], $d['pathologies']);
        $this->assertFalse($d['aucune_allergie_connue']);
        $this->assertSame(['id_medicament' => 10, 'posologie' => '400 mg', 'frequence' => '3x/j', 'voie' => 'Orale'], $d['nouveau_traitement']);
        $this->assertSame('FAVORABLE', $d['avis_global']);
    }

    public function testToutEstFacultatif(): void
    {
        [$d, $e] = ValidationVoletMedical::valider([], self::PATHOLOGIES, self::MEDICAMENTS, self::TRAITEMENTS);
        $this->assertSame([], $e);
        $this->assertNull($d['nouveau_traitement']);
        $this->assertNull($d['avis_global']);
        $this->assertSame([], $d['pathologies']);
    }

    public function testAucuneAllergieIncoherenteAvecUneAllergieSaisie(): void
    {
        $this->assertArrayHasKey('allergies_detail', $this->valider(['aucune_allergie_connue' => '1'])[1]);
        $this->assertSame([], $this->valider(['aucune_allergie_connue' => '1', 'allergies_detail' => ''])[1]);
    }

    public function testAntecedentHorsListeRefuse(): void
    {
        $this->assertArrayHasKey('pathologies', $this->valider(['pathologies' => ['99']])[1]);
        $this->assertArrayHasKey('pathologies', $this->valider(['pathologies' => ['1 OR 1=1']])[1]);
    }

    public function testTraitementIncompletOuHorsListeRefuse(): void
    {
        $this->assertArrayHasKey('nouveau_medicament', $this->valider(['nouveau_medicament' => ''])[1]);
        $this->assertArrayHasKey('nouveau_medicament', $this->valider(['nouveau_medicament' => '99'])[1]);
        $this->assertArrayHasKey('nouveau_dosage', $this->valider(['nouveau_dosage' => ''])[1]);
        $this->assertArrayHasKey('nouveau_frequence', $this->valider(['nouveau_frequence' => ''])[1]);
        $this->assertArrayHasKey('nouveau_voie', $this->valider(['nouveau_voie' => 'Par magie'])[1]);
    }

    public function testSuppressionDUnTraitementInconnuRefusee(): void
    {
        $this->assertSame([], $this->valider(['supprimer_traitement' => self::TRAITEMENTS])[1]);
        $this->assertArrayHasKey('traitements', $this->valider(['supprimer_traitement' => ['9|9|2000-01-01 00:00:00']])[1]);
    }

    public function testAvisGlobalObligatoireAvecUnAvisDetailleEtDansLaListe(): void
    {
        $this->assertArrayHasKey('avis_global', $this->valider(['avis_global' => ''])[1]);
        $this->assertArrayHasKey('avis_global', $this->valider(['avis_global' => 'PEUT_ETRE'])[1]);
        $this->assertSame([], $this->valider(['avis_global' => '', 'avis_detaille' => ''])[1]);
    }

    public function testTexteTropLongRefuse(): void
    {
        $long = str_repeat('a', ValidationVoletMedical::TEXTE_LONG_MAX + 1);
        $this->assertArrayHasKey('antecedents_detail', $this->valider(['antecedents_detail' => $long])[1]);
    }
}
