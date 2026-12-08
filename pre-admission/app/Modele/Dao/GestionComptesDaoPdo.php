<?php
namespace App\Modele\Dao;

use PDO;

/**
 * Accès aux données de la gestion des comptes et des habilitations (informaticien admin).
 * Cloisonnement : aucune requête de ce fichier ne lit les données des patients.
 *
 * États d'un compte (déduits, aucune colonne en plus) :
 * - ACTIF    : compte_actif = 1 et une habilitation valide ;
 * - SUSPENDU : compte_actif = 0, habilitation conservée (réactivable) ;
 * - REVOQUE  : plus aucune habilitation valide (fiche Personnel conservée, jamais supprimée).
 * Un compte suspendu ou révoqué ne peut plus se connecter (voir CompteDaoPdo / AuthService).
 */
final class GestionComptesDaoPdo
{
    public const ACTIF    = 'ACTIF';
    public const SUSPENDU = 'SUSPENDU';
    public const REVOQUE  = 'REVOQUE';

    public function __construct(private readonly PDO $pdo) {}

    // ------------------------------------------------------------ lecture

    /** Personnel avec son profil valide (s'il en a un), son service et l'état de son compte. */
    public function personnel(?string $aujourdhui = null): array
    {
        $requete = $this->pdo->prepare(
            'SELECT p.id_personnel, p.nom, p.prenom, p.fonction, p.identifiant, p.compte_actif, p.derniere_connexion,
                    s.nom_service, h.code_profil, h.libelle_role, po.date_expiration
             FROM personnel p
             LEFT JOIN service s ON s.id_service = p.id_service
             LEFT JOIN possede po ON po.id_personnel = p.id_personnel
                    AND (po.date_expiration IS NULL OR po.date_expiration >= :aujourdhui)
             LEFT JOIN habilitation h ON h.id_habilitation = po.id_habilitation
             ORDER BY p.nom, p.prenom'
        );
        $requete->execute(['aujourdhui' => $aujourdhui ?? date('Y-m-d')]);
        return array_map([self::class, 'avecEtat'], $requete->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Fiche d'un membre du personnel avec son profil valide et l'état de son compte. */
    public function fiche(int $idPersonnel, ?string $aujourdhui = null): ?array
    {
        $requete = $this->pdo->prepare(
            'SELECT p.id_personnel, p.nom, p.prenom, p.email, p.telephone, p.fonction, p.identifiant, p.compte_actif,
                    p.derniere_connexion, p.id_service, s.nom_service, s.est_medical, s.id_chef_service,
                    ch.prenom AS chef_prenom, ch.nom AS chef_nom, h.id_habilitation, h.code_profil, h.libelle_role,
                    po.date_attribution, po.date_expiration
             FROM personnel p
             LEFT JOIN service s ON s.id_service = p.id_service
             LEFT JOIN personnel ch ON ch.id_personnel = s.id_chef_service
             LEFT JOIN possede po ON po.id_personnel = p.id_personnel
                    AND (po.date_expiration IS NULL OR po.date_expiration >= :aujourdhui)
             LEFT JOIN habilitation h ON h.id_habilitation = po.id_habilitation
             WHERE p.id_personnel = :id'
        );
        $requete->execute(['id' => $idPersonnel, 'aujourdhui' => $aujourdhui ?? date('Y-m-d')]);
        $ligne = $requete->fetch(PDO::FETCH_ASSOC);
        return $ligne === false ? null : self::avecEtat($ligne);
    }

    /** Matrice des droits par module héritée d'un profil (lecture seule). */
    public function matrice(?int $idHabilitation): array
    {
        $requete = $this->pdo->prepare(
            'SELECT m.libelle, COALESCE(d.lecture, 0) AS lecture, COALESCE(d.ecriture, 0) AS ecriture,
                    COALESCE(d.administration, 0) AS administration
             FROM module m
             LEFT JOIN droit d ON d.id_module = m.id_module AND d.id_habilitation = :h
             ORDER BY m.id_module'
        );
        $requete->execute(['h' => $idHabilitation ?? 0]);
        return $requete->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Listes de référence : profils et services. */
    public function referentiels(): array
    {
        return [
            'profils'  => $this->pdo->query('SELECT id_habilitation AS id, code_profil, libelle_role FROM habilitation ORDER BY id_habilitation')->fetchAll(PDO::FETCH_ASSOC),
            'services' => $this->pdo->query('SELECT id_service AS id, nom_service AS nom FROM service ORDER BY nom_service')->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    /** @return string[] */
    public function identifiants(): array
    {
        return $this->pdo->query('SELECT identifiant FROM personnel')->fetchAll(PDO::FETCH_COLUMN);
    }

    // ------------------------------------------------------------ écriture

    /** Crée la fiche Personnel, son compte et son profil dans UNE transaction. */
    public function creer(array $d, ?string $aujourdhui = null): int
    {
        $aujourdhui ??= date('Y-m-d');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'INSERT INTO personnel (nom, prenom, email, telephone, fonction, identifiant, mot_de_passe_hash, compte_actif, id_service)
                 VALUES (:nom, :prenom, :email, :telephone, :fonction, :identifiant, :hash, 1, :service)'
            )->execute([
                'nom' => $d['nom'], 'prenom' => $d['prenom'], 'email' => $d['email'], 'telephone' => $d['telephone'],
                'fonction' => $d['fonction'], 'identifiant' => $d['identifiant'], 'hash' => $d['mot_de_passe_hash'],
                'service' => $d['id_service'],
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $this->ecrireProfil($id, $d['code_profil'], $d['date_expiration'], $aujourdhui);
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $erreur) {
            $this->pdo->rollBack();
            throw $erreur;
        }
    }

    /** Attribue un profil (un seul profil valide à la fois : les autres sont clos). Ne réactive pas un compte suspendu. */
    public function attribuerProfil(int $idPersonnel, string $codeProfil, ?string $dateExpiration, ?string $aujourdhui = null): void
    {
        $aujourdhui ??= date('Y-m-d');
        $this->pdo->beginTransaction();
        try {
            $this->ecrireProfil($idPersonnel, $codeProfil, $dateExpiration, $aujourdhui);
            $this->pdo->commit();
        } catch (\Throwable $erreur) {
            $this->pdo->rollBack();
            throw $erreur;
        }
    }

    public function suspendre(int $idPersonnel): void
    {
        $this->pdo->prepare('UPDATE personnel SET compte_actif = 0 WHERE id_personnel = :id')->execute(['id' => $idPersonnel]);
    }

    public function reactiver(int $idPersonnel): void
    {
        $this->pdo->prepare('UPDATE personnel SET compte_actif = 1 WHERE id_personnel = :id')->execute(['id' => $idPersonnel]);
    }

    /** Révoque : toutes les habilitations sont closes à hier et le compte est désactivé. La fiche est conservée. */
    public function revoquer(int $idPersonnel, ?string $aujourdhui = null): void
    {
        $aujourdhui ??= date('Y-m-d');
        $this->pdo->beginTransaction();
        try {
            $this->clore($idPersonnel, null, $aujourdhui);
            $this->retirerChef($idPersonnel);   // un compte révoqué n'est plus chef de service
            $this->suspendre($idPersonnel);
            $this->pdo->commit();
        } catch (\Throwable $erreur) {
            $this->pdo->rollBack();
            throw $erreur;
        }
    }

    /** Désigne le médecin chef de SON service (remplace le chef précédent de ce service). */
    public function designerChef(int $idPersonnel): void
    {
        $this->pdo->prepare(
            'UPDATE service SET id_chef_service = :id
             WHERE id_service = (SELECT id_service FROM personnel WHERE id_personnel = :id2)'
        )->execute(['id' => $idPersonnel, 'id2' => $idPersonnel]);
    }

    /** Retire le rôle de chef de service (aucun service n'a plus ce médecin pour chef). */
    public function retirerChef(int $idPersonnel): void
    {
        $this->pdo->prepare('UPDATE service SET id_chef_service = NULL WHERE id_chef_service = :id')->execute(['id' => $idPersonnel]);
    }

    /** Remplace le mot de passe par un nouveau hash (le mot de passe en clair n'arrive jamais ici). */
    public function reinitialiserMotDePasse(int $idPersonnel, string $hash): void
    {
        $this->pdo->prepare('UPDATE personnel SET mot_de_passe_hash = :hash WHERE id_personnel = :id')
            ->execute(['hash' => $hash, 'id' => $idPersonnel]);
    }

    // ------------------------------------------------------------ outils

    private function ecrireProfil(int $idPersonnel, string $codeProfil, ?string $dateExpiration, string $aujourdhui): void
    {
        $h = $this->pdo->prepare('SELECT id_habilitation FROM habilitation WHERE code_profil = :code');
        $h->execute(['code' => $codeProfil]);
        $idHabilitation = (int) $h->fetchColumn();

        $this->clore($idPersonnel, $idHabilitation, $aujourdhui);
        if ($codeProfil !== 'MEDECIN') {
            $this->retirerChef($idPersonnel);   // seul un médecin peut être chef de service
        }

        $existe = $this->pdo->prepare('SELECT 1 FROM possede WHERE id_personnel = :p AND id_habilitation = :h');
        $existe->execute(['p' => $idPersonnel, 'h' => $idHabilitation]);
        $valeurs = ['p' => $idPersonnel, 'h' => $idHabilitation, 'debut' => $aujourdhui, 'fin' => $dateExpiration];
        if ($existe->fetchColumn()) {
            $this->pdo->prepare('UPDATE possede SET date_attribution = :debut, date_expiration = :fin WHERE id_personnel = :p AND id_habilitation = :h')
                ->execute($valeurs);
        } else {
            $this->pdo->prepare('INSERT INTO possede (id_personnel, id_habilitation, date_attribution, date_expiration) VALUES (:p, :h, :debut, :fin)')
                ->execute($valeurs);
        }
    }

    /** Clôt à hier les habilitations encore valides (sauf $sauf), pour un effet immédiat dès aujourd'hui. */
    private function clore(int $idPersonnel, ?int $sauf, string $aujourdhui): void
    {
        $hier = (new \DateTimeImmutable($aujourdhui))->modify('-1 day')->format('Y-m-d');
        $this->pdo->prepare(
            'UPDATE possede SET date_expiration = :hier
             WHERE id_personnel = :p AND id_habilitation <> :sauf
               AND (date_expiration IS NULL OR date_expiration >= :aujourdhui)'
        )->execute(['hier' => $hier, 'p' => $idPersonnel, 'sauf' => $sauf ?? 0, 'aujourdhui' => $aujourdhui]);
    }

    private static function avecEtat(array $ligne): array
    {
        $ligne['etat'] = $ligne['code_profil'] === null ? self::REVOQUE
            : ((int) $ligne['compte_actif'] === 1 ? self::ACTIF : self::SUSPENDU);
        return $ligne;
    }
}
