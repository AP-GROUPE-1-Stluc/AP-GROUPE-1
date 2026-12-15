# Pré-admission LPFH

Application web de pré-admission de la clinique LPFH (AP BTS SIO, groupe 1).
PHP 8 en MVC sans framework, base MariaDB/MySQL.

**Environnement de test :** http://192.168.20.22/slam/pre-admission/

## Comptes de test

Lab de test : données fictives, purgées et comptes modifiés à la fin du projet.

| Profil | Identifiant / mot de passe |
|---|---|
| Secrétaire médicale | `secretaire / Secret2026!` |
| Médecin | `medecin / Medecin2026!` |
| Médecins des autres services | `medecin_cardio`, `medecin_ortho`, `medecin_anesth` (même mot de passe que `medecin`) |
| Département administratif | `administratif / Admin2026!` |
| Informaticien admin | `informaticien / Info2026!` |

## Fonctionnalités

- **Connexion par profil** : chaque profil arrive sur son espace ; pages protégées côté serveur ; déconnexion automatique après 30 min d'inactivité.
- **Secrétaire médicale** : création d'une pré-admission (patient, séjour, personne de confiance) et tableau de bord des pré-admissions.
- **Médecin** : liste de ses pré-admissions et volet médical (antécédents, allergies, traitements, avis pré-opératoire), réservé au médecin responsable ; chaque modification est tracée.
- **Département administratif** : validation ou rejet de la prise en charge (assurance maladie, mutuelle), sans accès au volet médical.
- **Informaticien admin** : création des comptes, attribution du profil, suspension, révocation, réinitialisation du mot de passe ; aucun accès aux données des patients.
