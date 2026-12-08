<?php
use App\Modele\Dao\VoletMedicalDaoPdo;
use App\Modele\Service\ValidationVoletMedical;
use PHPUnit\Framework\TestCase;

/** Volet médical sur une base SQLite en mémoire (mêmes tables que MySQL, sans XAMPP). */
final class VoletMedicalDaoPdoTest extends TestCase
{
    private PDO $pdo;
    private VoletMedicalDaoPdo $dao;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        foreach ([
            'CREATE TABLE service (id_service INTEGER PRIMARY KEY, nom_service TEXT, est_medical INTEGER NOT NULL DEFAULT 1, id_chef_service INTEGER)',
            'CREATE TABLE personnel (id_personnel INTEGER PRIMARY KEY, nom TEXT, prenom TEXT)',
            'CREATE TABLE patient (id_patient INTEGER PRIMARY KEY, civilite TEXT, nom_usage TEXT, prenom TEXT, sexe TEXT,
                date_naissance TEXT, numero_securite_sociale TEXT)',
            'CREATE TABLE preadmission (id_preadmission INTEGER PRIMARY KEY, statut TEXT, motif_hospitalisation TEXT, type_sejour TEXT,
                date_prevue_admission TEXT, heure_prevue_admission TEXT, id_patient INTEGER REFERENCES patient,
                id_personnel_responsable INTEGER REFERENCES personnel, id_service INTEGER REFERENCES service)',
            'CREATE TABLE pathologie (id_pathologie INTEGER PRIMARY KEY, libelle TEXT)',
            'CREATE TABLE atteint_de (id_patient INTEGER REFERENCES patient, id_pathologie INTEGER REFERENCES pathologie,
                PRIMARY KEY (id_patient, id_pathologie))',
            'CREATE TABLE medicament (id_medicament INTEGER PRIMARY KEY, nom_commercial TEXT, dci TEXT, dosage TEXT)',
            'CREATE TABLE prescrit (id_personnel INTEGER REFERENCES personnel, id_patient INTEGER REFERENCES patient,
                id_medicament INTEGER REFERENCES medicament, date_prescription TEXT, posologie TEXT, frequence TEXT, voie TEXT,
                PRIMARY KEY (id_personnel, id_patient, id_medicament, date_prescription))',
            'CREATE TABLE avis_preop (id_preadmission INTEGER PRIMARY KEY REFERENCES preadmission, id_personnel INTEGER REFERENCES personnel,
                avis_global TEXT NOT NULL, avis_detaille TEXT, date_avis TEXT NOT NULL)',
            'CREATE TABLE dossier_medical (id_patient INTEGER PRIMARY KEY REFERENCES patient, antecedents_detail TEXT, allergies_detail TEXT,
                aucune_allergie_connue INTEGER NOT NULL DEFAULT 0, date_mise_a_jour TEXT NOT NULL,
                id_personnel_mise_a_jour INTEGER NOT NULL REFERENCES personnel)',
            'CREATE TABLE historique_volet_medical (id_historique INTEGER PRIMARY KEY AUTOINCREMENT,
                id_preadmission INTEGER NOT NULL REFERENCES preadmission, id_patient INTEGER NOT NULL REFERENCES patient,
                id_personnel INTEGER NOT NULL REFERENCES personnel, date_action TEXT NOT NULL, rubrique TEXT NOT NULL,
                action TEXT NOT NULL, ancienne_valeur TEXT, nouvelle_valeur TEXT)',
        ] as $sql) {
            $this->pdo->exec($sql);
        }
        $this->pdo->exec("INSERT INTO service VALUES (1, 'Orthopédie', 1, 5), (2, 'Cardiologie', 1, NULL)");
        $this->pdo->exec("INSERT INTO personnel VALUES (2, 'LEROY', 'Sophie'), (5, 'MOREAU', 'Paul')");
        $this->pdo->exec("INSERT INTO patient VALUES (1, 'M.', 'MOREL', 'Paul', 'M', '1985-07-14', '1850775123456')");
        $this->pdo->exec("INSERT INTO preadmission VALUES
            (1, 'EN_ATTENTE_VALIDATION', 'Arthroscopie', 'AMBULATOIRE', '2026-12-10', '07:30', 1, 2, 1),
            (2, 'BROUILLON',             'Contrôle',     'AMBULATOIRE', '2026-12-20', '08:00', 1, 2, 1),
            (3, 'EN_ATTENTE_VALIDATION', 'Autre',        'AMBULATOIRE', '2026-12-05', '09:00', 1, 5, 1)");
        $this->pdo->exec("INSERT INTO pathologie VALUES (1, 'Diabète'), (2, 'HTA'), (3, 'Cardiopathie')");
        $this->pdo->exec("INSERT INTO medicament VALUES (10, 'Ibuprofène', 'Ibuprofène', '400 mg'), (11, 'Doliprane', 'Paracétamol', '1 g')");
        $this->dao = new VoletMedicalDaoPdo($this->pdo);
    }

    private function donnees(array $modifications = []): array
    {
        [$d, $e] = ValidationVoletMedical::valider(array_merge(ValidationVoletMedicalTest::saisieValide(), $modifications),
            [1, 2, 3], [10, 11], $this->dao->clesTraitements(1));
        $this->assertSame([], $e);
        return $d;
    }

    private function compter(string $table): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }

    public function testListeDuMedecinSansBrouillonNiDossierDUnAutreMedecin(): void
    {
        $liste = $this->dao->preadmissionsDuMedecin(2);
        $this->assertSame([1], array_map('intval', array_column($liste, 'id_preadmission')));
        $this->assertNull($liste[0]['avis_global']);
        $this->assertSame([3], array_map('intval', array_column($this->dao->preadmissionsDuMedecin(5), 'id_preadmission')));
    }

    public function testEnregistrementCompletDuVoletMedical(): void
    {
        $this->dao->enregistrer(1, 1, 2, $this->donnees(), '2026-11-30 10:00:00');
        $volet = $this->dao->volet(1, 1);

        $this->assertSame('Appendicectomie en 2005.', $volet['dossier']['antecedents_detail']);
        $this->assertSame('Pénicilline (urticaire).', $volet['dossier']['allergies_detail']);
        $this->assertSame([1, 2], $volet['pathologies']);
        $this->assertCount(1, $volet['traitements']);
        $this->assertSame('Ibuprofène', $volet['traitements'][0]['nom_commercial']);
        $this->assertSame('FAVORABLE', $volet['avis']['avis_global']);
        $this->assertEquals(2, $this->pdo->query('SELECT id_personnel_mise_a_jour FROM dossier_medical')->fetchColumn());
    }

    public function testModificationsEtSuppressions(): void
    {
        $this->dao->enregistrer(1, 1, 2, $this->donnees(), '2026-11-30 10:00:00');
        $cle = $this->dao->clesTraitements(1)[0];

        // Décoche HTA, coche Cardiopathie, supprime le traitement, change l'avis, sans nouveau traitement
        $this->dao->enregistrer(1, 1, 2, $this->donnees([
            'pathologies' => ['1', '3'], 'supprimer_traitement' => [$cle],
            'nouveau_medicament' => '', 'nouveau_dosage' => '', 'nouveau_frequence' => '', 'nouveau_voie' => '',
            'avis_global' => 'A_DISCUTER', 'avis_detaille' => 'Bilan cardiaque à prévoir.',
        ]), '2026-11-30 11:00:00');

        $volet = $this->dao->volet(1, 1);
        $this->assertSame([1, 3], $volet['pathologies']);
        $this->assertSame([], $volet['traitements']);
        $this->assertSame('A_DISCUTER', $volet['avis']['avis_global']);
        $this->assertSame(1, $this->compter('dossier_medical'));   // mis à jour, pas dupliqué
        $this->assertSame(1, $this->compter('avis_preop'));
    }

    public function testDonneesPatientPartageesEntrePreadmissionsMaisAvisPropreAChacune(): void
    {
        $this->dao->enregistrer(1, 1, 2, $this->donnees(), '2026-11-30 10:00:00');
        $autre = $this->dao->volet(3, 1);
        $this->assertSame('Pénicilline (urticaire).', $autre['dossier']['allergies_detail']);   // même patient
        $this->assertSame([], $autre['avis']);                                                  // avis propre à la pré-admission 1
    }

    public function testEchecAnnuleToutLEnregistrement(): void
    {
        $donnees = $this->donnees();
        $donnees['nouveau_traitement']['id_medicament'] = 999;   // médicament inexistant : la clé étrangère refuse
        try {
            $this->dao->enregistrer(1, 1, 2, $donnees, '2026-11-30 10:00:00');
            $this->fail('Une exception était attendue.');
        } catch (PDOException) {
            $this->assertSame(0, $this->compter('dossier_medical'));
            $this->assertSame(0, $this->compter('atteint_de'));
            $this->assertSame(0, $this->compter('avis_preop'));
        }
    }

    // ------------------------------------------------------------ traçabilité

    public function testPremierEnregistrementTraceChaqueAjoutAvecAuteurEtDate(): void
    {
        $this->assertSame(6, $this->dao->enregistrer(1, 1, 2, $this->donnees(), '2026-11-30 10:00:00'));

        $historique = $this->dao->historique(1);
        $this->assertCount(6, $historique);   // antécédents, Diabète, HTA, allergies, traitement, avis
        foreach ($historique as $h) {
            $this->assertSame('Ajout', $h['action']);
            $this->assertSame('LEROY', $h['auteur_nom']);
            $this->assertSame('2026-11-30 10:00:00', $h['date_action']);
            $this->assertEquals(1, $h['id_preadmission']);
        }
        $this->assertContains('Ibuprofène — 400 mg, 3x/j, Orale', array_column($historique, 'nouvelle_valeur'));
        $this->assertContains('Favorable : Aucune contre-indication.', array_column($historique, 'nouvelle_valeur'));
    }

    public function testModificationTraceeAvecValeurAvantEtApres(): void
    {
        $this->dao->enregistrer(1, 1, 2, $this->donnees(), '2026-11-30 10:00:00');
        $cle = $this->dao->clesTraitements(1)[0];
        $sansNouveauTraitement = ['nouveau_medicament' => '', 'nouveau_dosage' => '', 'nouveau_frequence' => '', 'nouveau_voie' => ''];

        // Un autre médecin modifie : antécédent HTA retiré, traitement supprimé, avis changé
        $this->dao->enregistrer(1, 1, 5, $this->donnees($sansNouveauTraitement + [
            'pathologies' => ['1'], 'supprimer_traitement' => [$cle],
            'avis_global' => 'A_DISCUTER', 'avis_detaille' => 'Bilan cardiaque à prévoir.',
        ]), '2026-11-30 11:00:00');

        $recents = array_filter($this->dao->historique(1), fn($h) => $h['date_action'] === '2026-11-30 11:00:00');
        $this->assertCount(3, $recents);
        $parRubrique = array_column($recents, null, 'rubrique');
        $this->assertSame('Suppression', $parRubrique['Antécédents']['action']);
        $this->assertSame('HTA', $parRubrique['Antécédents']['ancienne_valeur']);
        $this->assertSame('Suppression', $parRubrique['Traitements']['action']);
        $this->assertSame('Modification', $parRubrique['Avis pré-opératoire']['action']);
        $this->assertSame('Favorable : Aucune contre-indication.', $parRubrique['Avis pré-opératoire']['ancienne_valeur']);
        $this->assertSame('À discuter : Bilan cardiaque à prévoir.', $parRubrique['Avis pré-opératoire']['nouvelle_valeur']);
        $this->assertSame('MOREAU', $parRubrique['Avis pré-opératoire']['auteur_nom']);   // le bon auteur
    }

    public function testRienNEstTraceSiRienNAChange(): void
    {
        $this->dao->enregistrer(1, 1, 2, $this->donnees(), '2026-11-30 10:00:00');
        $memesDonnees = $this->donnees(['nouveau_medicament' => '', 'nouveau_dosage' => '', 'nouveau_frequence' => '', 'nouveau_voie' => '']);

        $this->assertSame(0, $this->dao->enregistrer(1, 1, 2, $memesDonnees, '2026-11-30 12:00:00'));
        $this->assertSame(6, $this->compter('historique_volet_medical'));
        $this->assertEquals('2026-11-30 10:00:00', $this->pdo->query('SELECT date_mise_a_jour FROM dossier_medical')->fetchColumn());
    }

    public function testEchecSansTraceDansLHistorique(): void
    {
        $donnees = $this->donnees();
        $donnees['nouveau_traitement']['id_medicament'] = 999;   // la clé étrangère refuse
        try {
            $this->dao->enregistrer(1, 1, 2, $donnees, '2026-11-30 10:00:00');
            $this->fail('Une exception était attendue.');
        } catch (PDOException) {
            $this->assertSame(0, $this->compter('historique_volet_medical'));
        }
    }

    // ------------------------------------------------------------ chef de service

    public function testChefDeServiceVoitToutesLesPreadmissionsDeSonServiceSaufBrouillons(): void
    {
        // Dr MOREAU (n° 5) est chef d'Orthopédie : il voit la n° 1 (Dr LEROY) et la n° 3 (lui), pas le brouillon n° 2
        $liste = $this->dao->preadmissionsDesServicesDuChef(5);
        $this->assertSame([3, 1], array_map('intval', array_column($liste, 'id_preadmission')));
        $this->assertSame('LEROY', $liste[1]['medecin_nom']);
        $this->assertSame(['Orthopédie'], $this->dao->servicesDuChef(5));

        // Dr LEROY n'est chef d'aucun service : pas de liste de service
        $this->assertSame([], $this->dao->servicesDuChef(2));
        $this->assertSame([], $this->dao->preadmissionsDesServicesDuChef(2));
    }

    public function testEnteteIndiqueLeChefDuService(): void
    {
        $this->assertEquals(5, $this->dao->entete(1)['id_chef_service']);
    }

    public function testInjectionSqlEnregistreeCommeDuTexte(): void
    {
        $this->dao->enregistrer(1, 1, 2, $this->donnees(['antecedents_detail' => "x'); DROP TABLE patient; --"]), '2026-11-30 10:00:00');
        $this->assertSame("x'); DROP TABLE patient; --", $this->dao->volet(1, 1)['dossier']['antecedents_detail']);
        $this->assertSame(1, $this->compter('patient'));
    }
}
