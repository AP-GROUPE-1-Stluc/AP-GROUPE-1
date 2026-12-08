<?php
namespace App\Modele\Dao;

use PDO;

/**
 * Données des statistiques d'occupation des chambres (département administratif).
 * Chiffres agrégés uniquement : aucune requête de ce fichier ne lit l'identité des patients.
 */
final class StatistiquesDaoPdo
{
    public function __construct(private readonly PDO $pdo) {}

    /** Services médicaux avec leur nombre de lits (0 si le service n'a pas de chambre). */
    public function services(?int $idService = null): array
    {
        $requete = $this->pdo->prepare(
            'SELECT s.id_service AS id, s.nom_service AS nom, COALESCE(SUM(c.nb_lits), 0) AS lits
             FROM service s
             LEFT JOIN chambre c ON c.id_service = s.id_service
             WHERE s.est_medical = 1 AND (:tous = 1 OR s.id_service = :service)
             GROUP BY s.id_service, s.nom_service
             ORDER BY s.nom_service'
        );
        $requete->bindValue('tous', $idService === null ? 1 : 0, PDO::PARAM_INT);
        $requete->bindValue('service', $idService ?? 0, PDO::PARAM_INT);
        $requete->execute();
        return $requete->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Occupations qui touchent la période [debut, fin] (sans identité des patients).
     * @param string $debut 'Y-m-d' premier jour inclus
     * @param string $fin   'Y-m-d' dernier jour inclus
     */
    public function occupations(string $debut, string $fin, ?int $idService = null): array
    {
        $requete = $this->pdo->prepare(
            'SELECT c.id_service, o.date_entree, o.date_sortie
             FROM occupation o
             JOIN chambre c ON c.numero_chambre = o.numero_chambre
             WHERE o.date_entree < :fin_exclue
               AND (o.date_sortie IS NULL OR o.date_sortie >= :debut)
               AND (:tous = 1 OR c.id_service = :service)'
        );
        $requete->bindValue('fin_exclue', (new \DateTimeImmutable($fin))->modify('+1 day')->format('Y-m-d'));
        $requete->bindValue('debut', $debut);
        $requete->bindValue('tous', $idService === null ? 1 : 0, PDO::PARAM_INT);
        $requete->bindValue('service', $idService ?? 0, PDO::PARAM_INT);
        $requete->execute();
        return $requete->fetchAll(PDO::FETCH_ASSOC);
    }
}
