-- =====================================================================
-- Évolution n° 5 de la base clinique_lfph (Sprint 4) : occupations fictives des chambres
--
-- Jeu de données FICTIF pour les statistiques du taux d'occupation (US27), conçu pour être
-- vérifié à la main sur novembre 2026 (30 nuits ; 3 lits par service, soit 90 nuits possibles) :
--
--   Chirurgie digestive : 10 + 20 + 2 (séjour commencé en octobre) = 32 nuits -> 35,6 %
--   Cardiologie         : 30 + 10 + 6 (séjour qui finit en décembre) = 46 nuits -> 51,1 %
--   Orthopédie          : 3 nuits                                     ->  3,3 %
--   Anesthésie          : aucune chambre                               ->  sans objet
--   Tous les services   : 81 nuits sur 270                             -> 30,0 %
--
-- Règle de calcul proposée (à valider par le Product Owner) : par lit, en nuits ;
-- le jour d'entrée compte, le jour de sortie ne compte pas.
--
-- Les patients sont fictifs (nom FICTIF-STAT). Le script peut être relancé sans créer de doublon.
-- À exécuter en root dans phpMyAdmin, base clinique_lfph sélectionnée.
-- =====================================================================

-- Patients fictifs (créés seulement s'ils n'existent pas)
INSERT INTO patient (civilite, nom_naissance, nom_usage, prenom, date_naissance, sexe, numero_securite_sociale, cle_nir, tel_portable)
SELECT * FROM (
  SELECT 'M.' AS c, 'FICTIF-STAT' AS nn, 'FICTIF-STAT' AS nu, 'Alain' AS p, DATE('1960-01-10') AS d, 'M' AS s, '1600175999501' AS nir, '01' AS cle, '0600000001' AS t UNION ALL
  SELECT 'Mme', 'FICTIF-STAT', 'FICTIF-STAT', 'Brigitte', DATE('1965-02-11'), 'F', '2650275999502', '02', '0600000002' UNION ALL
  SELECT 'M.',  'FICTIF-STAT', 'FICTIF-STAT', 'Claude',   DATE('1970-03-12'), 'M', '1700375999503', '03', '0600000003' UNION ALL
  SELECT 'Mme', 'FICTIF-STAT', 'FICTIF-STAT', 'Denise',   DATE('1975-04-13'), 'F', '2750475999504', '04', '0600000004' UNION ALL
  SELECT 'M.',  'FICTIF-STAT', 'FICTIF-STAT', 'Émile',    DATE('1980-05-14'), 'M', '1800575999505', '05', '0600000005' UNION ALL
  SELECT 'Mme', 'FICTIF-STAT', 'FICTIF-STAT', 'Fanny',    DATE('1985-06-15'), 'F', '2850675999506', '06', '0600000006' UNION ALL
  SELECT 'M.',  'FICTIF-STAT', 'FICTIF-STAT', 'Gérard',   DATE('1990-07-16'), 'M', '1900775999507', '07', '0600000007'
) AS f
WHERE NOT EXISTS (SELECT 1 FROM patient p WHERE p.numero_securite_sociale = f.nir);

-- Occupations fictives (créées seulement si le même lit n'est pas déjà occupé à la même date d'entrée)
INSERT INTO occupation (date_entree, date_sortie, numero_lit, id_patient, numero_chambre)
SELECT o.entree, o.sortie, o.lit, p.id_patient, o.chambre
FROM (
  -- Chirurgie digestive (A101 : 1 lit, A102 : 2 lits)
  SELECT '1600175999501' AS nir, 'A101' AS chambre, 1 AS lit, TIMESTAMP('2026-11-01 14:00:00') AS entree, TIMESTAMP('2026-11-11 10:00:00') AS sortie UNION ALL
  SELECT '2650275999502', 'A102', 1, TIMESTAMP('2026-11-05 14:00:00'), TIMESTAMP('2026-11-25 10:00:00') UNION ALL
  SELECT '1700375999503', 'A102', 2, TIMESTAMP('2026-10-28 14:00:00'), TIMESTAMP('2026-11-03 10:00:00') UNION ALL
  -- Cardiologie (A201 : 1 lit, A202 : 2 lits)
  SELECT '2750475999504', 'A201', 1, TIMESTAMP('2026-11-01 14:00:00'), TIMESTAMP('2026-12-01 10:00:00') UNION ALL
  SELECT '1800575999505', 'A202', 1, TIMESTAMP('2026-11-10 14:00:00'), TIMESTAMP('2026-11-20 10:00:00') UNION ALL
  SELECT '2850675999506', 'A202', 2, TIMESTAMP('2026-11-25 14:00:00'), TIMESTAMP('2026-12-05 10:00:00') UNION ALL
  -- Orthopédie (B101 : 1 lit, B102 : 2 lits)
  SELECT '1900775999507', 'B101', 1, TIMESTAMP('2026-11-15 14:00:00'), TIMESTAMP('2026-11-18 10:00:00')
) AS o
JOIN patient p ON p.numero_securite_sociale = o.nir
WHERE NOT EXISTS (SELECT 1 FROM occupation x WHERE x.numero_chambre = o.chambre AND x.numero_lit = o.lit AND x.date_entree = o.entree);

-- Vérification : 7 occupations fictives
SELECT COUNT(*) AS occupations_fictives
FROM occupation x JOIN patient p ON p.id_patient = x.id_patient
WHERE p.nom_usage = 'FICTIF-STAT';
