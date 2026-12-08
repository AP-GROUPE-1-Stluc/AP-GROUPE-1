<?php
namespace App\Modele\Dao;

use App\Modele\Service\HistoriqueVoletMedical;
use App\Modele\Service\ValidationVoletMedical;
use PDO;

/**
 * Accès aux données du volet médical (profil médecin uniquement).
 * Uniquement des requêtes préparées : aucune saisie n'est concaténée dans le SQL.
 *
 * Données patient (valables pour toutes ses pré-admissions) : dossier_medical, atteint_de, prescrit.
 * Donnée propre à une pré-admission : avis_preop.
 */
final class VoletMedicalDaoPdo
{
    public function __construct(private readonly PDO $pdo) {}

    // ------------------------------------------------------------ liste du médecin

    /** Pré-admissions dont le médecin est le praticien responsable (les brouillons ne lui sont pas transmis). */
    public function preadmissionsDuMedecin(int $idMedecin): array
    {
        $requete = $this->pdo->prepare(
            "SELECT pa.id_preadmission, pa.statut, pa.motif_hospitalisation, pa.type_sejour,
                    pa.date_prevue_admission, pa.heure_prevue_admission,
                    p.civilite, p.nom_usage, p.prenom, p.date_naissance, s.nom_service, a.avis_global
             FROM preadmission pa
             JOIN patient p        ON p.id_patient = pa.id_patient
             JOIN service s        ON s.id_service = pa.id_service
             LEFT JOIN avis_preop a ON a.id_preadmission = pa.id_preadmission
             WHERE pa.id_personnel_responsable = :medecin AND pa.statut <> 'BROUILLON'
             ORDER BY pa.date_prevue_admission, pa.heure_prevue_admission"
        );
        $requete->execute(['medecin' => $idMedecin]);
        return $requete->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Chef de service : toutes les pré-admissions (hors brouillons) des services dont il est le chef,
     * avec le médecin responsable de chacune.
     */
    public function preadmissionsDesServicesDuChef(int $idChef): array
    {
        $requete = $this->pdo->prepare(
            "SELECT pa.id_preadmission, pa.statut, pa.motif_hospitalisation, pa.type_sejour,
                    pa.date_prevue_admission, pa.heure_prevue_admission, pa.id_personnel_responsable,
                    p.civilite, p.nom_usage, p.prenom, p.date_naissance, s.nom_service, a.avis_global,
                    m.nom AS medecin_nom, m.prenom AS medecin_prenom
             FROM preadmission pa
             JOIN service s         ON s.id_service = pa.id_service
             JOIN patient p         ON p.id_patient = pa.id_patient
             JOIN personnel m       ON m.id_personnel = pa.id_personnel_responsable
             LEFT JOIN avis_preop a ON a.id_preadmission = pa.id_preadmission
             WHERE s.id_chef_service = :chef AND pa.statut <> 'BROUILLON'
             ORDER BY pa.date_prevue_admission, pa.heure_prevue_admission"
        );
        $requete->execute(['chef' => $idChef]);
        return $requete->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Noms des services dont le médecin est le chef (vide s'il n'est chef d'aucun service). */
    public function servicesDuChef(int $idChef): array
    {
        $requete = $this->pdo->prepare('SELECT nom_service FROM service WHERE id_chef_service = :chef ORDER BY nom_service');
        $requete->execute(['chef' => $idChef]);
        return $requete->fetchAll(PDO::FETCH_COLUMN);
    }

    // ------------------------------------------------------------ lecture d'un dossier

    /** En-tête du dossier : pré-admission, résumé du patient et praticien responsable. */
    public function entete(int $idPreadmission): ?array
    {
        $requete = $this->pdo->prepare(
            'SELECT pa.id_preadmission, pa.id_patient, pa.id_personnel_responsable, pa.statut,
                    pa.motif_hospitalisation, pa.date_prevue_admission, pa.heure_prevue_admission,
                    p.nom_usage, p.prenom, p.sexe, p.date_naissance, p.numero_securite_sociale,
                    pa.id_service, s.nom_service, s.id_chef_service, m.nom AS medecin_nom, m.prenom AS medecin_prenom
             FROM preadmission pa
             JOIN patient p   ON p.id_patient = pa.id_patient
             JOIN service s   ON s.id_service = pa.id_service
             JOIN personnel m ON m.id_personnel = pa.id_personnel_responsable
             WHERE pa.id_preadmission = :id'
        );
        $requete->execute(['id' => $idPreadmission]);
        $ligne = $requete->fetch(PDO::FETCH_ASSOC);
        return $ligne === false ? null : $ligne;
    }

    /** Toutes les données médicales affichées dans l'écran. */
    public function volet(int $idPreadmission, int $idPatient): array
    {
        $dossier = $this->pdo->prepare('SELECT antecedents_detail, allergies_detail, aucune_allergie_connue FROM dossier_medical WHERE id_patient = :p');
        $dossier->execute(['p' => $idPatient]);

        $pathologies = $this->pdo->prepare('SELECT id_pathologie FROM atteint_de WHERE id_patient = :p');
        $pathologies->execute(['p' => $idPatient]);

        $traitements = $this->pdo->prepare(
            'SELECT pr.id_personnel, pr.id_medicament, pr.date_prescription, pr.posologie, pr.frequence, pr.voie,
                    m.nom_commercial, m.dci
             FROM prescrit pr JOIN medicament m ON m.id_medicament = pr.id_medicament
             WHERE pr.id_patient = :p
             ORDER BY pr.date_prescription'
        );
        $traitements->execute(['p' => $idPatient]);

        $avis = $this->pdo->prepare('SELECT avis_global, avis_detaille, date_avis FROM avis_preop WHERE id_preadmission = :id');
        $avis->execute(['id' => $idPreadmission]);

        return [
            'dossier'     => $dossier->fetch(PDO::FETCH_ASSOC) ?: [],
            'pathologies' => array_map('intval', $pathologies->fetchAll(PDO::FETCH_COLUMN)),
            'traitements' => $traitements->fetchAll(PDO::FETCH_ASSOC),
            'avis'        => $avis->fetch(PDO::FETCH_ASSOC) ?: [],
        ];
    }

    /** Listes de référence : antécédents courants (cases à cocher) et médicaments. */
    public function referentiels(): array
    {
        return [
            'pathologies' => $this->pdo->query('SELECT id_pathologie AS id, libelle FROM pathologie ORDER BY id_pathologie')->fetchAll(PDO::FETCH_ASSOC),
            'medicaments' => $this->pdo->query('SELECT id_medicament AS id, nom_commercial, dci, dosage FROM medicament ORDER BY nom_commercial')->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    // ------------------------------------------------------------ enregistrement

    /**
     * Enregistre le volet médical dans UNE transaction : si une requête échoue, rien n'est enregistré.
     * Chaque changement est inscrit dans l'historique (auteur, date, valeur avant / après),
     * dans la même transaction : pas de modification sans trace, pas de trace sans modification.
     *
     * @param array $donnees données validées par ValidationVoletMedical
     * @return int nombre de changements enregistrés (0 si rien n'a changé)
     */
    public function enregistrer(int $idPreadmission, int $idPatient, int $idMedecin, array $donnees, ?string $maintenant = null): int
    {
        $maintenant ??= date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $ref = $this->referentiels();
            $changements = HistoriqueVoletMedical::changements(
                $this->volet($idPreadmission, $idPatient),
                $donnees,
                array_column($ref['pathologies'], 'libelle', 'id'),
                array_column($ref['medicaments'], 'nom_commercial', 'id')
            );
            if ($changements === []) {
                $this->pdo->commit();
                return 0;
            }

            $this->enregistrerDossier($idPatient, $idMedecin, $donnees, $maintenant);
            $this->enregistrerPathologies($idPatient, $donnees['pathologies']);
            $this->enregistrerTraitements($idPatient, $idMedecin, $donnees, $maintenant);
            $this->enregistrerAvis($idPreadmission, $idMedecin, $donnees, $maintenant);
            $this->journaliser($idPreadmission, $idPatient, $idMedecin, $changements, $maintenant);
            $this->pdo->commit();
            return count($changements);
        } catch (\Throwable $erreur) {
            $this->pdo->rollBack();
            throw $erreur;
        }
    }

    /** Historique (ajout seul) : une ligne par changement. */
    private function journaliser(int $idPreadmission, int $idPatient, int $idMedecin, array $changements, string $maintenant): void
    {
        $requete = $this->pdo->prepare(
            'INSERT INTO historique_volet_medical (id_preadmission, id_patient, id_personnel, date_action, rubrique, action,
                    ancienne_valeur, nouvelle_valeur)
             VALUES (:preadmission, :patient, :medecin, :date, :rubrique, :action, :ancienne, :nouvelle)'
        );
        foreach ($changements as $c) {
            $requete->execute([
                'preadmission' => $idPreadmission, 'patient' => $idPatient, 'medecin' => $idMedecin, 'date' => $maintenant,
                'rubrique' => $c['rubrique'], 'action' => $c['action'],
                'ancienne' => $c['ancienne_valeur'], 'nouvelle' => $c['nouvelle_valeur'],
            ]);
        }
    }

    /** Historique du volet médical d'un patient, le plus récent en premier, avec le nom de l'auteur. */
    public function historique(int $idPatient): array
    {
        $requete = $this->pdo->prepare(
            'SELECT h.id_preadmission, h.date_action, h.rubrique, h.action, h.ancienne_valeur, h.nouvelle_valeur,
                    p.nom AS auteur_nom, p.prenom AS auteur_prenom
             FROM historique_volet_medical h
             JOIN personnel p ON p.id_personnel = h.id_personnel
             WHERE h.id_patient = :p
             ORDER BY h.date_action DESC, h.id_historique DESC'
        );
        $requete->execute(['p' => $idPatient]);
        return $requete->fetchAll(PDO::FETCH_ASSOC);
    }

    private function enregistrerDossier(int $idPatient, int $idMedecin, array $d, string $maintenant): void
    {
        $valeurs = [
            'antecedents' => $d['antecedents_detail'],
            'allergies'   => $d['allergies_detail'],
            'aucune'      => (int) $d['aucune_allergie_connue'],
            'date'        => $maintenant,
            'medecin'     => $idMedecin,
            'patient'     => $idPatient,
        ];
        $existe = $this->pdo->prepare('SELECT 1 FROM dossier_medical WHERE id_patient = :p');
        $existe->execute(['p' => $idPatient]);
        if ($existe->fetchColumn()) {
            $this->pdo->prepare(
                'UPDATE dossier_medical SET antecedents_detail = :antecedents, allergies_detail = :allergies,
                        aucune_allergie_connue = :aucune, date_mise_a_jour = :date, id_personnel_mise_a_jour = :medecin
                 WHERE id_patient = :patient'
            )->execute($valeurs);
        } else {
            $this->pdo->prepare(
                'INSERT INTO dossier_medical (id_patient, antecedents_detail, allergies_detail, aucune_allergie_connue,
                        date_mise_a_jour, id_personnel_mise_a_jour)
                 VALUES (:patient, :antecedents, :allergies, :aucune, :date, :medecin)'
            )->execute($valeurs);
        }
    }

    /** Cases à cocher : les antécédents courants cochés sont ajoutés, ceux décochés retirés. */
    private function enregistrerPathologies(int $idPatient, array $cochees): void
    {
        $actuelles = $this->pdo->prepare('SELECT id_pathologie FROM atteint_de WHERE id_patient = :p');
        $actuelles->execute(['p' => $idPatient]);
        $actuelles = array_map('intval', $actuelles->fetchAll(PDO::FETCH_COLUMN));

        $ajout = $this->pdo->prepare('INSERT INTO atteint_de (id_patient, id_pathologie) VALUES (:p, :id)');
        foreach (array_diff($cochees, $actuelles) as $id) {
            $ajout->execute(['p' => $idPatient, 'id' => $id]);
        }
        $retrait = $this->pdo->prepare('DELETE FROM atteint_de WHERE id_patient = :p AND id_pathologie = :id');
        foreach (array_diff($actuelles, $cochees) as $id) {
            $retrait->execute(['p' => $idPatient, 'id' => $id]);
        }
    }

    private function enregistrerTraitements(int $idPatient, int $idMedecin, array $d, string $maintenant): void
    {
        $suppression = $this->pdo->prepare(
            'DELETE FROM prescrit WHERE id_patient = :p AND id_personnel = :medecin AND id_medicament = :medicament AND date_prescription = :date'
        );
        foreach ($d['traitements_a_supprimer'] as $cle) {
            [$medecin, $medicament, $date] = explode('|', $cle, 3);
            $suppression->execute(['p' => $idPatient, 'medecin' => (int) $medecin, 'medicament' => (int) $medicament, 'date' => $date]);
        }

        if ($d['nouveau_traitement'] !== null) {
            $t = $d['nouveau_traitement'];
            $this->pdo->prepare(
                'INSERT INTO prescrit (id_personnel, id_patient, id_medicament, date_prescription, posologie, frequence, voie)
                 VALUES (:medecin, :p, :medicament, :date, :posologie, :frequence, :voie)'
            )->execute([
                'medecin' => $idMedecin, 'p' => $idPatient, 'medicament' => $t['id_medicament'], 'date' => $maintenant,
                'posologie' => $t['posologie'], 'frequence' => $t['frequence'], 'voie' => $t['voie'],
            ]);
        }
    }

    private function enregistrerAvis(int $idPreadmission, int $idMedecin, array $d, string $maintenant): void
    {
        if ($d['avis_global'] === null) {
            return;   // pas d'avis saisi : l'avis existant éventuel est conservé
        }
        $valeurs = ['id' => $idPreadmission, 'medecin' => $idMedecin, 'global' => $d['avis_global'],
                    'detail' => $d['avis_detaille'], 'date' => $maintenant];
        $existe = $this->pdo->prepare('SELECT 1 FROM avis_preop WHERE id_preadmission = :id');
        $existe->execute(['id' => $idPreadmission]);
        if ($existe->fetchColumn()) {
            $this->pdo->prepare(
                'UPDATE avis_preop SET id_personnel = :medecin, avis_global = :global, avis_detaille = :detail, date_avis = :date
                 WHERE id_preadmission = :id'
            )->execute($valeurs);
        } else {
            $this->pdo->prepare(
                'INSERT INTO avis_preop (id_preadmission, id_personnel, avis_global, avis_detaille, date_avis)
                 VALUES (:id, :medecin, :global, :detail, :date)'
            )->execute($valeurs);
        }
    }

    /** Clés des traitements en cours du patient (sert à vérifier les suppressions demandées). */
    public function clesTraitements(int $idPatient): array
    {
        $requete = $this->pdo->prepare('SELECT id_personnel, id_medicament, date_prescription FROM prescrit WHERE id_patient = :p');
        $requete->execute(['p' => $idPatient]);
        return array_map([ValidationVoletMedical::class, 'cleTraitement'], $requete->fetchAll(PDO::FETCH_ASSOC));
    }
}
