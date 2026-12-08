<?php
use App\Modele\Service\ValidationCompte;
use PHPUnit\Framework\TestCase;

/** Contrôles de saisie côté serveur de la gestion des comptes. */
final class ValidationCompteTest extends TestCase
{
    private const PROFILS = ['SECRETAIRE', 'MEDECIN', 'ADMINISTRATIF', 'INFORMATICIEN'];

    private static function saisie(array $modifications = []): array
    {
        return array_merge([
            'nom' => 'MOREAU', 'prenom' => 'Paul', 'fonction' => 'Anesthésiste', 'id_service' => '4',
            'email' => 'p.moreau@clinique-lfph.fr', 'telephone' => '04 00 00 00 05',
            'identifiant' => ' P.Moreau ', 'code_profil' => 'MEDECIN', 'date_expiration' => '',
            'mot_de_passe' => 'MotDePasse2026', 'mot_de_passe_confirmation' => 'MotDePasse2026',
        ], $modifications);
    }

    private function erreurs(array $modifications): array
    {
        return ValidationCompte::creation(self::saisie($modifications), [1, 4], self::PROFILS, ['secretaire', 'medecin'],
            new DateTimeImmutable('2026-12-08'))[1];
    }

    public function testCreationValideEtMotDePasseHache(): void
    {
        [$d, $e] = ValidationCompte::creation(self::saisie(), [1, 4], self::PROFILS, ['medecin'], new DateTimeImmutable('2026-12-08'));
        $this->assertSame([], $e);
        $this->assertSame('p.moreau', $d['identifiant']);            // nettoyé en minuscules
        $this->assertSame('0400000005', $d['telephone']);
        $this->assertSame(4, $d['id_service']);
        $this->assertArrayNotHasKey('mot_de_passe', $d);              // jamais en clair
        $this->assertTrue(password_verify('MotDePasse2026', $d['mot_de_passe_hash']));
    }

    public function testChampsObligatoires(): void
    {
        foreach (['nom', 'prenom', 'identifiant', 'code_profil', 'mot_de_passe'] as $champ) {
            $this->assertArrayHasKey($champ, $this->erreurs([$champ => '']), $champ);
        }
    }

    public function testIdentifiantDejaPrisOuInvalide(): void
    {
        $this->assertArrayHasKey('identifiant', $this->erreurs(['identifiant' => 'Medecin']));   // insensible à la casse
        $this->assertArrayHasKey('identifiant', $this->erreurs(['identifiant' => 'a']));
        $this->assertArrayHasKey('identifiant', $this->erreurs(['identifiant' => "x' OR '1'='1"]));
    }

    public function testMotDePasseTropFaibleOuConfirmationDifferente(): void
    {
        $this->assertArrayHasKey('mot_de_passe', $this->erreurs(['mot_de_passe' => 'Court1', 'mot_de_passe_confirmation' => 'Court1']));
        $this->assertArrayHasKey('mot_de_passe', $this->erreurs(['mot_de_passe' => 'sanschiffresici', 'mot_de_passe_confirmation' => 'sanschiffresici']));
        $this->assertArrayHasKey('mot_de_passe', $this->erreurs(['mot_de_passe' => '123456789012', 'mot_de_passe_confirmation' => '123456789012']));
        $this->assertArrayHasKey('mot_de_passe_confirmation', $this->erreurs(['mot_de_passe_confirmation' => 'Autre2026xxxx']));
    }

    public function testProfilEtDateDExpiration(): void
    {
        $this->assertArrayHasKey('code_profil', $this->erreurs(['code_profil' => 'ADMIN']));
        $this->assertArrayHasKey('date_expiration', $this->erreurs(['date_expiration' => '2026-12-07']));   // passée
        $this->assertArrayHasKey('date_expiration', $this->erreurs(['date_expiration' => '08/12/2026']));
        $this->assertSame([], $this->erreurs(['date_expiration' => '2027-06-30']));
    }

    public function testServiceEmailTelephoneInvalides(): void
    {
        $this->assertArrayHasKey('id_service', $this->erreurs(['id_service' => '99']));
        $this->assertArrayHasKey('email', $this->erreurs(['email' => 'pas-un-email']));
        $this->assertArrayHasKey('telephone', $this->erreurs(['telephone' => '123']));
    }
}
