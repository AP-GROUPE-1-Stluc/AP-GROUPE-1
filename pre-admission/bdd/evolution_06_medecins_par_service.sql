-- =====================================================================
-- Évolution n° 6 de la base clinique_lfph (Sprint 4) : au moins un médecin par service
--
-- Jeu de données FICTIF : un médecin de test pour chaque service médical qui n'en avait pas,
-- pour que la secrétaire puisse choisir un médecin quel que soit le service de la pré-admission.
--
--   Cardiologie  : Dr BERNARD Paul  (identifiant medecin_cardio)
--   Orthopédie   : Dr PETIT Lucas   (identifiant medecin_ortho)
--   Anesthésie   : Dr ROUX Emma     (identifiant medecin_anesth)
--   Chirurgie digestive : déjà couverte par Dr LEROY (identifiant medecin)
--
-- Mot de passe : le même que le compte « medecin » (son hash est recopié, aucun mot de passe
-- n'est écrit ici). Chaque nouveau médecin devient chef de son service s'il n'y en a pas déjà un.
-- Le script peut être relancé sans créer de doublon.
-- À exécuter en root, après l'évolution 04 (colonne service.id_chef_service).
-- =====================================================================

-- Médecins fictifs (créés seulement si l'identifiant n'existe pas)
INSERT INTO personnel (nom, prenom, email, telephone, fonction, identifiant, mot_de_passe_hash, id_service)
SELECT n.nom, n.prenom, n.email, n.telephone, n.fonction, n.identifiant, ref.mot_de_passe_hash, n.id_service
FROM (
  SELECT 'BERNARD' AS nom, 'Paul' AS prenom, 'p.bernard@clinique-lfph.fr' AS email, '0400000005' AS telephone,
         'Cardiologue' AS fonction, 'medecin_cardio' AS identifiant, 2 AS id_service UNION ALL
  SELECT 'PETIT', 'Lucas', 'l.petit@clinique-lfph.fr', '0400000006', 'Chirurgien orthopédiste', 'medecin_ortho', 3 UNION ALL
  SELECT 'ROUX', 'Emma', 'e.roux@clinique-lfph.fr', '0400000007', 'Anesthésiste', 'medecin_anesth', 4
) n
JOIN personnel ref ON ref.identifiant = 'medecin'
WHERE NOT EXISTS (SELECT 1 FROM personnel p WHERE p.identifiant = n.identifiant);

-- Habilitation MEDECIN (ajoutée seulement si elle manque)
INSERT INTO possede (id_personnel, id_habilitation, date_attribution)
SELECT p.id_personnel, h.id_habilitation, '2026-09-01'
FROM personnel p
JOIN habilitation h ON h.code_profil = 'MEDECIN'
WHERE p.identifiant IN ('medecin_cardio', 'medecin_ortho', 'medecin_anesth')
  AND NOT EXISTS (SELECT 1 FROM possede po WHERE po.id_personnel = p.id_personnel AND po.id_habilitation = h.id_habilitation);

-- Chef de service, seulement pour les services qui n'en ont pas
UPDATE service s
JOIN personnel p ON p.id_service = s.id_service
                AND p.identifiant IN ('medecin_cardio', 'medecin_ortho', 'medecin_anesth')
SET s.id_chef_service = p.id_personnel
WHERE s.id_chef_service IS NULL;

-- Vérification : chaque service médical doit avoir au moins 1 médecin
-- SELECT s.nom_service, COUNT(p.id_personnel) AS medecins
-- FROM service s
-- LEFT JOIN personnel p ON p.id_service = s.id_service AND p.compte_actif = 1
--   AND EXISTS (SELECT 1 FROM possede po JOIN habilitation h ON h.id_habilitation = po.id_habilitation
--               WHERE po.id_personnel = p.id_personnel AND h.code_profil = 'MEDECIN')
-- WHERE s.est_medical = 1
-- GROUP BY s.id_service, s.nom_service;
