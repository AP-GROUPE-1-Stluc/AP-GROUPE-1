-- =====================================================================
-- Évolution n° 4 de la base clinique_lfph (Sprint 4) : chef de service
--
-- Chaque service médical peut avoir un chef de service : un médecin rattaché à ce service,
-- désigné par l'informaticien admin. Le chef garde son profil Médecin et voit, en plus de ses
-- propres dossiers, toutes les pré-admissions de son service (volet médical en lecture seule).
--
-- À exécuter UNE fois, en root, dans phpMyAdmin (base clinique_lfph, onglet SQL),
-- AVANT de déployer la version de l'application qui l'utilise.
-- =====================================================================

ALTER TABLE service
  ADD COLUMN id_chef_service INT NULL
  COMMENT 'Médecin chef de ce service (NULL si aucun)'
  AFTER est_medical,
  ADD CONSTRAINT fk_service_chef FOREIGN KEY (id_chef_service) REFERENCES personnel(id_personnel);

-- Données fictives : le médecin de test devient chef de son service (Chirurgie digestive)
UPDATE service s
JOIN personnel p ON p.identifiant = 'medecin' AND p.id_service = s.id_service
SET s.id_chef_service = p.id_personnel;

-- Vérification
SELECT s.nom_service, CONCAT(p.prenom, ' ', p.nom) AS chef_de_service
FROM service s LEFT JOIN personnel p ON p.id_personnel = s.id_chef_service
WHERE s.est_medical = 1 ORDER BY s.nom_service;
