<?php
namespace App\Modele\Dao;

use PDO;

/**
 * Accès aux données de la validation de la prise en charge (département administratif).
 * Cloisonnement : aucune requête de ce fichier ne lit les tables du volet médical
 * (dossier_medical, atteint_de, prescrit, avis_preop, historique_volet_medical).
 * Uniquement des requêtes préparées.
 */
final class PriseEnChargeDaoPdo
{
    public const EN_ATTENTE = 'EN_ATTENTE_VALIDATION';

    public function __construct(private readonly PDO $pdo) {}

    /** Pré-admissions en attente de validation, la plus proche date d'entrée en premier. */
    public function aTraiter(): array
    {
        $requete = $this->pdo->prepare(
            'SELECT pa.id_preadmission, pa.date_prevue_admission, pa.heure_prevue_admission, pa.type_sejour, pa.date_saisie,
                    p.civilite, p.nom_usage, p.prenom, s.nom_service, o.nom_organisme, m.nom_mutuelle
             FROM preadmission pa
             JOIN patient p ON p.id_patient = pa.id_patient
             JOIN service s ON s.id_service = pa.id_service
             LEFT JOIN est_couvert_par c ON c.id_patient = p.id_patient
             LEFT JOIN organisme_amo o   ON o.id_organisme = c.id_organisme
             LEFT JOIN est_affilie a     ON a.id_patient = p.id_patient
             LEFT JOIN mutuelle m        ON m.id_mutuelle = a.id_mutuelle
             WHERE pa.statut = :statut
             ORDER BY pa.date_prevue_admission, pa.heure_prevue_admission, pa.id_preadmission'
        );
        $requete->execute(['statut' => self::EN_ATTENTE]);
        return $requete->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Dernières décisions prises (validées ou rejetées), la plus récente en premier. */
    public function decisionsRecentes(int $limite = 20): array
    {
        $requete = $this->pdo->prepare(
            'SELECT v.id_preadmission, v.decision, v.date_validation, v.numero_pec, v.motif_rejet,
                    p.civilite, p.nom_usage, p.prenom, ag.nom AS agent_nom, ag.prenom AS agent_prenom
             FROM valide v
             JOIN preadmission pa ON pa.id_preadmission = v.id_preadmission
             JOIN patient p       ON p.id_patient = pa.id_patient
             JOIN personnel ag    ON ag.id_personnel = v.id_personnel
             ORDER BY v.date_validation DESC, v.id_preadmission DESC
             LIMIT :limite'
        );
        $requete->bindValue('limite', $limite, PDO::PARAM_INT);
        $requete->execute();
        return $requete->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Données ADMINISTRATIVES d'une pré-admission : identité, séjour, assurance maladie, mutuelle, décision. */
    public function dossier(int $idPreadmission): ?array
    {
        $requete = $this->pdo->prepare(
            'SELECT pa.id_preadmission, pa.statut, pa.date_saisie, pa.motif_hospitalisation, pa.type_sejour,
                    pa.date_prevue_admission, pa.heure_prevue_admission, pa.duree_prevue_nuits, pa.chambre_particuliere,
                    p.civilite, p.nom_usage, p.nom_naissance, p.prenom, p.sexe, p.date_naissance,
                    p.numero_securite_sociale, p.cle_nir,
                    s.nom_service, pr.nom AS praticien_nom, pr.prenom AS praticien_prenom,
                    o.nom_organisme, o.code_caisse, c.regime, c.exoneration_ald, c.date_fin_droits, c.date_lecture_vitale,
                    m.nom_mutuelle, a.numero_adherent,
                    v.decision, v.date_validation, v.numero_pec, v.motif_rejet,
                    ag.nom AS agent_nom, ag.prenom AS agent_prenom
             FROM preadmission pa
             JOIN patient p    ON p.id_patient = pa.id_patient
             JOIN service s    ON s.id_service = pa.id_service
             JOIN personnel pr ON pr.id_personnel = pa.id_personnel_responsable
             LEFT JOIN est_couvert_par c ON c.id_patient = p.id_patient
             LEFT JOIN organisme_amo o   ON o.id_organisme = c.id_organisme
             LEFT JOIN est_affilie a     ON a.id_patient = p.id_patient
             LEFT JOIN mutuelle m        ON m.id_mutuelle = a.id_mutuelle
             LEFT JOIN valide v          ON v.id_preadmission = pa.id_preadmission
             LEFT JOIN personnel ag      ON ag.id_personnel = v.id_personnel
             WHERE pa.id_preadmission = :id AND pa.statut <> \'BROUILLON\''
        );
        $requete->execute(['id' => $idPreadmission]);
        $ligne = $requete->fetch(PDO::FETCH_ASSOC);
        return $ligne === false ? null : $ligne;
    }

    /**
     * Enregistre la décision dans UNE transaction : statut de la pré-admission + ligne dans valide.
     * Seule une pré-admission encore en attente peut être décidée (pas de double traitement).
     *
     * @return bool false si la pré-admission n'était plus en attente de validation
     */
    public function decider(int $idPreadmission, int $idAgent, array $donnees, ?string $maintenant = null): bool
    {
        $maintenant ??= date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $statut = $this->pdo->prepare(
                'UPDATE preadmission SET statut = :decision WHERE id_preadmission = :id AND statut = :en_attente'
            );
            $statut->execute(['decision' => $donnees['decision'], 'id' => $idPreadmission, 'en_attente' => self::EN_ATTENTE]);
            if ($statut->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }
            $this->pdo->prepare(
                'INSERT INTO valide (id_preadmission, id_personnel, date_validation, decision, numero_pec, motif_rejet)
                 VALUES (:id, :agent, :date, :decision, :numero, :motif)'
            )->execute([
                'id' => $idPreadmission, 'agent' => $idAgent, 'date' => $maintenant, 'decision' => $donnees['decision'],
                'numero' => $donnees['numero_pec'], 'motif' => $donnees['motif_rejet'],
            ]);
            $this->pdo->commit();
            return true;
        } catch (\Throwable $erreur) {
            $this->pdo->rollBack();
            throw $erreur;
        }
    }
}
