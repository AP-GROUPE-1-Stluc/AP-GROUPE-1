<?php
namespace App\Modele\Dao;

use App\Modele\Entite\Compte;
use App\Modele\Entite\Profil;
use PDO;

/** Implémentation PDO — uniquement des requêtes préparées (anti-injection SQL). */
final class CompteDaoPdo implements CompteDao
{
    // Le compte + son habilitation encore valide (non expirée).
    private const SQL_COMPTE = <<<SQL
        SELECT p.id_personnel, p.identifiant, p.nom, p.prenom,
               p.mot_de_passe_hash, p.compte_actif, h.code_profil
        FROM personnel p
        JOIN possede po     ON po.id_personnel = p.id_personnel
        JOIN habilitation h ON h.id_habilitation = po.id_habilitation
        WHERE p.identifiant = :identifiant
          AND (po.date_expiration IS NULL OR po.date_expiration >= :aujourdhui)
        LIMIT 1
        SQL;

    private const SQL_DERNIERE_CONNEXION =
        'UPDATE personnel SET derniere_connexion = :maintenant WHERE id_personnel = :id';

    public function __construct(private readonly PDO $pdo) {}

    public function trouverParIdentifiant(string $identifiant): ?Compte
    {
        $requete = $this->pdo->prepare(self::SQL_COMPTE);
        $requete->execute([
            'identifiant' => $identifiant,
            'aujourdhui'  => date('Y-m-d'),
        ]);
        $ligne = $requete->fetch(PDO::FETCH_ASSOC);
        if ($ligne === false) {
            return null;
        }
        return new Compte(
            (int) $ligne['id_personnel'],
            $ligne['identifiant'],
            $ligne['nom'],
            $ligne['prenom'],
            $ligne['mot_de_passe_hash'],
            (bool) $ligne['compte_actif'],
            Profil::from($ligne['code_profil']),
        );
    }

    /**
     * Le compte connecté est-il toujours autorisé (actif, avec une habilitation valide du même profil) ?
     * Vérifié à chaque page protégée : une suspension ou une révocation prend effet immédiatement,
     * même pour une session déjà ouverte.
     */
    public function estToujoursAutorise(int $idPersonnel, Profil $profil): bool
    {
        $requete = $this->pdo->prepare(
            'SELECT 1
             FROM personnel p
             JOIN possede po     ON po.id_personnel = p.id_personnel
             JOIN habilitation h ON h.id_habilitation = po.id_habilitation
             WHERE p.id_personnel = :id AND p.compte_actif = 1 AND h.code_profil = :profil
               AND (po.date_expiration IS NULL OR po.date_expiration >= :aujourdhui)
             LIMIT 1'
        );
        $requete->execute(['id' => $idPersonnel, 'profil' => $profil->value, 'aujourdhui' => date('Y-m-d')]);
        return (bool) $requete->fetchColumn();
    }

    public function enregistrerConnexion(int $idPersonnel): void
    {
        $requete = $this->pdo->prepare(self::SQL_DERNIERE_CONNEXION);
        $requete->execute(['maintenant' => date('Y-m-d H:i:s'), 'id' => $idPersonnel]);
    }
}
