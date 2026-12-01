-- =====================================================================
-- Évolution n° 3 de la base clinique_lfph (Sprint 4) : traçabilité du volet médical
--
-- Journal des changements du volet médical : chaque ajout, modification ou suppression
-- garde son auteur, sa date, la pré-admission concernée et les valeurs avant / après.
-- Le journal est en ajout seul : l'application n'y fait jamais de modification ni de suppression.
--
-- À exécuter UNE fois, en root, dans phpMyAdmin (base clinique_lfph, onglet SQL),
-- AVANT de déployer la version de l'application qui l'utilise.
-- =====================================================================

CREATE TABLE IF NOT EXISTS historique_volet_medical (
  id_historique   INT AUTO_INCREMENT PRIMARY KEY,
  id_preadmission INT NOT NULL,
  id_patient      INT NOT NULL,
  id_personnel    INT NOT NULL,
  date_action     DATETIME NOT NULL,
  rubrique        VARCHAR(50) NOT NULL,
  action          VARCHAR(20) NOT NULL,
  ancienne_valeur TEXT NULL,
  nouvelle_valeur TEXT NULL,
  KEY idx_historique_patient (id_patient, date_action),
  CONSTRAINT fk_historique_preadm    FOREIGN KEY (id_preadmission) REFERENCES preadmission(id_preadmission),
  CONSTRAINT fk_historique_patient   FOREIGN KEY (id_patient)      REFERENCES patient(id_patient),
  CONSTRAINT fk_historique_personnel FOREIGN KEY (id_personnel)    REFERENCES personnel(id_personnel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Vérification
SELECT COUNT(*) AS lignes_historique FROM historique_volet_medical;
