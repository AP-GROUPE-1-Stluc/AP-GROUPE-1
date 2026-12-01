-- =====================================================================
-- Évolution n° 2 de la base clinique_lfph (Sprint 4) : volet médical
--
-- 1. Table dossier_medical : textes libres du volet médical (antécédents détaillés,
--    allergies, « aucune allergie connue »). Séparée de la table patient : la secrétaire
--    lit la fiche patient et ne doit jamais charger de données de santé.
-- 2. Référentiel des antécédents courants (cases à cocher Diabète, HTA, Cardiopathie).
-- 3. Référentiel de médicaments fictifs (traitements en cours).
--
-- Les antécédents cochés vont dans atteint_de, les traitements dans prescrit,
-- l'avis pré-opératoire dans avis_preop (tables déjà présentes).
--
-- À exécuter UNE fois, en root, dans phpMyAdmin (base clinique_lfph, onglet SQL),
-- AVANT de déployer la version de l'application qui utilise le volet médical.
-- Le compte applicatif preadmission_app a déjà les droits sur toute la base.
-- =====================================================================

CREATE TABLE IF NOT EXISTS dossier_medical (
  id_patient               INT PRIMARY KEY,
  antecedents_detail       TEXT NULL,
  allergies_detail         TEXT NULL,
  aucune_allergie_connue   TINYINT(1) NOT NULL DEFAULT 0,
  date_mise_a_jour         DATETIME NOT NULL,
  id_personnel_mise_a_jour INT NOT NULL,
  CONSTRAINT fk_dossier_patient   FOREIGN KEY (id_patient)               REFERENCES patient(id_patient),
  CONSTRAINT fk_dossier_personnel FOREIGN KEY (id_personnel_mise_a_jour) REFERENCES personnel(id_personnel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Antécédents courants (ajoutés seulement s'ils n'existent pas déjà)
INSERT INTO pathologie (libelle, code_cim10, description)
SELECT 'Diabète', 'E14', 'Diabète sucré' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM pathologie WHERE code_cim10 = 'E14');
INSERT INTO pathologie (libelle, code_cim10, description)
SELECT 'HTA', 'I10', 'Hypertension artérielle essentielle' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM pathologie WHERE code_cim10 = 'I10');
INSERT INTO pathologie (libelle, code_cim10, description)
SELECT 'Cardiopathie', 'I51.9', 'Cardiopathie, sans précision' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM pathologie WHERE code_cim10 = 'I51.9');

-- Médicaments fictifs (ajoutés seulement si le référentiel est vide)
INSERT INTO medicament (nom_commercial, dci, forme_pharmacologique, dosage)
SELECT * FROM (
  SELECT 'Ibuprofène' AS n, 'Ibuprofène' AS d, 'Comprimé' AS f, '400 mg' AS g UNION ALL
  SELECT 'Doliprane',   'Paracétamol',          'Comprimé', '1 g'    UNION ALL
  SELECT 'Clamoxyl',    'Amoxicilline',         'Gélule',   '1 g'    UNION ALL
  SELECT 'Glucophage',  'Metformine',           'Comprimé', '850 mg' UNION ALL
  SELECT 'Triatec',     'Ramipril',             'Comprimé', '5 mg'   UNION ALL
  SELECT 'Kardégic',    'Acide acétylsalicylique', 'Sachet', '75 mg' UNION ALL
  SELECT 'Lévothyrox',  'Lévothyroxine',        'Comprimé', '75 µg'
) AS m
WHERE NOT EXISTS (SELECT 1 FROM medicament);

-- Vérification
SELECT 'pathologies' AS referentiel, COUNT(*) AS lignes FROM pathologie
UNION ALL SELECT 'medicaments', COUNT(*) FROM medicament
UNION ALL SELECT 'dossier_medical', COUNT(*) FROM dossier_medical;
