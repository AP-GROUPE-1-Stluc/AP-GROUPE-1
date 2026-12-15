-- =====================================================================
-- Jeu de données de recette du Sprint 4 (base clinique_lfph) — données FICTIVES
--
-- 1. Nettoyage : supprime les pré-admissions incohérentes, c'est-à-dire celles dont le
--    médecin responsable n'appartient pas au service de la pré-admission (créées avant le
--    filtre « seuls les médecins du service choisi sont proposés »), avec tout ce qui leur
--    est rattaché. Les patients sont conservés.
-- 2. Dossiers de recette, un par étape à capturer :
--      MOREAU Lucie    Cardiologie          Dr BERNARD  en attente, volet médical vide   -> fiche volet médical
--      GARNIER Hugo    Orthopédie           Dr FAURE    en attente, volet médical rempli -> chef de service en lecture,
--                                                                                          validation de la prise en charge
--      FONTAINE Inès   Chirurgie digestive  Dr LEROY    en attente, droits AMO expirés   -> rejet de la prise en charge
--      LAMBERT Théo    Orthopédie           Dr PETIT    déjà validée                     -> décision déjà prise
--    Dr FAURE (identifiant medecin_faure) est un 2e médecin d'Orthopédie : Dr PETIT, chef du
--    service, voit ses dossiers en lecture seule. Même mot de passe que le compte « medecin ».
--
-- À exécuter en root après les évolutions 01 à 06. Le script peut être relancé sans doublon.
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1. Nettoyage des pré-admissions incohérentes
-- ---------------------------------------------------------------------
DROP TEMPORARY TABLE IF EXISTS preadmission_a_supprimer;
CREATE TEMPORARY TABLE preadmission_a_supprimer AS
SELECT p.id_preadmission
FROM preadmission p
JOIN personnel r ON r.id_personnel = p.id_personnel_responsable
WHERE r.id_service IS NULL OR r.id_service <> p.id_service;

DROP TEMPORARY TABLE IF EXISTS contact_a_supprimer;
CREATE TEMPORARY TABLE contact_a_supprimer AS
SELECT d.id_contact FROM designe d WHERE d.id_preadmission IN (SELECT id_preadmission FROM preadmission_a_supprimer);

DELETE FROM historique_volet_medical WHERE id_preadmission IN (SELECT id_preadmission FROM preadmission_a_supprimer);
DELETE FROM avis_preop               WHERE id_preadmission IN (SELECT id_preadmission FROM preadmission_a_supprimer);
DELETE FROM valide                   WHERE id_preadmission IN (SELECT id_preadmission FROM preadmission_a_supprimer);
DELETE FROM document                 WHERE id_preadmission IN (SELECT id_preadmission FROM preadmission_a_supprimer);
DELETE FROM rendez_vous              WHERE id_preadmission IN (SELECT id_preadmission FROM preadmission_a_supprimer);
UPDATE occupation SET id_preadmission = NULL WHERE id_preadmission IN (SELECT id_preadmission FROM preadmission_a_supprimer);
DELETE FROM designe                  WHERE id_preadmission IN (SELECT id_preadmission FROM preadmission_a_supprimer);
DELETE FROM personne_contact
WHERE id_contact IN (SELECT id_contact FROM contact_a_supprimer)
  AND NOT EXISTS (SELECT 1 FROM designe d WHERE d.id_contact = personne_contact.id_contact);
DELETE FROM preadmission             WHERE id_preadmission IN (SELECT id_preadmission FROM preadmission_a_supprimer);

DROP TEMPORARY TABLE preadmission_a_supprimer;
DROP TEMPORARY TABLE contact_a_supprimer;

-- ---------------------------------------------------------------------
-- 2. Deuxième médecin d'Orthopédie (Dr FAURE)
-- ---------------------------------------------------------------------
INSERT INTO personnel (nom, prenom, email, telephone, fonction, identifiant, mot_de_passe_hash, id_service)
SELECT 'FAURE', 'Nicolas', 'n.faure@clinique-lfph.fr', '0400000008', 'Chirurgien orthopédiste', 'medecin_faure',
       ref.mot_de_passe_hash, 3
FROM personnel ref
WHERE ref.identifiant = 'medecin'
  AND NOT EXISTS (SELECT 1 FROM personnel p WHERE p.identifiant = 'medecin_faure');

INSERT INTO possede (id_personnel, id_habilitation, date_attribution)
SELECT p.id_personnel, h.id_habilitation, '2026-09-01'
FROM personnel p JOIN habilitation h ON h.code_profil = 'MEDECIN'
WHERE p.identifiant = 'medecin_faure'
  AND NOT EXISTS (SELECT 1 FROM possede po WHERE po.id_personnel = p.id_personnel AND po.id_habilitation = h.id_habilitation);

-- ---------------------------------------------------------------------
-- 3. Patients fictifs et couverture sociale
-- ---------------------------------------------------------------------
INSERT INTO patient (civilite, nom_naissance, nom_usage, prenom, date_naissance, sexe, lieu_naissance, nationalite,
                     numero_securite_sociale, cle_nir, adresse, code_postal, ville, tel_portable, email,
                     situation_familiale, profession, langue, consentement_sms)
SELECT * FROM (
  SELECT 'Mme' AS c, 'MOREAU' AS nn, 'MOREAU' AS nu, 'Lucie' AS pr, DATE('1985-03-14') AS dn, 'F' AS s, 'Paris (75)' AS ln,
         'Française' AS na, '2850375999601' AS nir, '47' AS cle, '12 rue des Lilas' AS ad, '69003' AS cp, 'Lyon' AS v,
         '0611223344' AS t, 'lucie.moreau@exemple.fr' AS em, 'Mariée' AS sf, 'Comptable' AS pf, 'Français' AS lg, 1 AS sms UNION ALL
  SELECT 'M.', 'GARNIER', 'GARNIER', 'Hugo', DATE('1972-07-22'), 'M', 'Lyon (69)', 'Française', '1720769999602', '86',
         '5 avenue Jean Jaurès', '69007', 'Lyon', '0622334455', 'hugo.garnier@exemple.fr', 'Marié', 'Électricien', 'Français', 1 UNION ALL
  SELECT 'Mme', 'FONTAINE', 'FONTAINE', 'Inès', DATE('1990-11-05'), 'F', 'Paris (75)', 'Française', '2901175999603', '25',
         '8 place Bellecour', '69002', 'Lyon', '0633445566', 'ines.fontaine@exemple.fr', 'Célibataire', 'Enseignante', 'Français', 0 UNION ALL
  SELECT 'M.', 'LAMBERT', 'LAMBERT', 'Théo', DATE('1968-01-30'), 'M', 'Lyon (69)', 'Française', '1680169999604', '87',
         '21 rue Garibaldi', '69006', 'Lyon', '0644556677', NULL, 'Divorcé', 'Retraité', 'Français', 0
) n
WHERE NOT EXISTS (SELECT 1 FROM patient p WHERE p.numero_securite_sociale = n.nir);

INSERT INTO est_couvert_par (id_patient, id_organisme, regime, date_fin_droits, date_lecture_vitale)
SELECT p.id_patient, 1, 'Régime général', n.fin, DATE('2026-12-10')
FROM (
  SELECT '2850375999601' AS nir, DATE('2027-12-31') AS fin UNION ALL
  SELECT '1720769999602', DATE('2027-12-31') UNION ALL
  SELECT '2901175999603', DATE('2026-10-31') UNION ALL      -- droits expirés : motif du rejet
  SELECT '1680169999604', DATE('2027-06-30')
) n
JOIN patient p ON p.numero_securite_sociale = n.nir
WHERE NOT EXISTS (SELECT 1 FROM est_couvert_par c WHERE c.id_patient = p.id_patient);

INSERT INTO est_affilie (id_patient, id_mutuelle, numero_adherent)
SELECT p.id_patient, n.mutuelle, n.adherent
FROM (
  SELECT '2850375999601' AS nir, 1 AS mutuelle, 'HM-458712' AS adherent UNION ALL
  SELECT '1720769999602', 2, 'MG-993184' UNION ALL
  SELECT '1680169999604', 3, 'MH-220547'
) n
JOIN patient p ON p.numero_securite_sociale = n.nir
WHERE NOT EXISTS (SELECT 1 FROM est_affilie a WHERE a.id_patient = p.id_patient);

-- ---------------------------------------------------------------------
-- 4. Pré-admissions (saisies par la secrétaire, créées seulement si elles n'existent pas)
-- ---------------------------------------------------------------------
INSERT INTO preadmission (date_saisie, motif_hospitalisation, type_sejour, date_prevue_admission, heure_prevue_admission,
                          duree_prevue_nuits, chambre_particuliere, statut_accord_mutuelle, statut,
                          id_patient, id_personnel_saisie, id_personnel_responsable, id_service)
SELECT n.saisie, n.motif, n.type_sejour, n.entree, n.heure, n.nuits, n.particuliere, n.accord, n.statut,
       pa.id_patient, sec.id_personnel, med.id_personnel, med.id_service
FROM (
  SELECT '2850375999601' AS nir, 'medecin_cardio' AS medecin, TIMESTAMP('2026-12-14 09:10:00') AS saisie,
         'Pose d''un stimulateur cardiaque' AS motif, 'HOSPITALISATION_COMPLETE' AS type_sejour, DATE('2027-01-11') AS entree,
         TIME('08:30:00') AS heure, 3 AS nuits, 1 AS particuliere, 'EN_ATTENTE' AS accord, 'EN_ATTENTE_VALIDATION' AS statut UNION ALL
  SELECT '1720769999602', 'medecin_faure', TIMESTAMP('2026-12-14 09:40:00'), 'Prothèse totale de hanche gauche',
         'HOSPITALISATION_COMPLETE', DATE('2027-01-06'), TIME('07:30:00'), 5, 0, 'EN_ATTENTE', 'EN_ATTENTE_VALIDATION' UNION ALL
  SELECT '2901175999603', 'medecin', TIMESTAMP('2026-12-14 10:15:00'), 'Cholécystectomie sous cœlioscopie',
         'AMBULATOIRE', DATE('2027-01-08'), TIME('09:00:00'), NULL, 0, 'EN_ATTENTE', 'EN_ATTENTE_VALIDATION' UNION ALL
  SELECT '1680169999604', 'medecin_ortho', TIMESTAMP('2026-12-10 14:20:00'), 'Arthroscopie de l''épaule droite',
         'AMBULATOIRE', DATE('2026-12-21'), TIME('08:00:00'), NULL, 0, 'ACCORDE', 'VALIDEE'
) n
JOIN patient pa    ON pa.numero_securite_sociale = n.nir
JOIN personnel med ON med.identifiant = n.medecin
JOIN personnel sec ON sec.identifiant = 'secretaire'
WHERE NOT EXISTS (SELECT 1 FROM preadmission x WHERE x.id_patient = pa.id_patient AND x.motif_hospitalisation = n.motif);

-- Personne de confiance de chaque dossier
INSERT INTO personne_contact (nom, prenom, telephone)
SELECT n.nom, n.prenom, n.tel
FROM (
  SELECT 'MOREAU' AS nom, 'Julien' AS prenom, '0655667788' AS tel UNION ALL
  SELECT 'GARNIER', 'Sophie', '0666778899' UNION ALL
  SELECT 'FONTAINE', 'Marc', '0677889900' UNION ALL
  SELECT 'LAMBERT', 'Chloé', '0688990011'
) n
WHERE NOT EXISTS (SELECT 1 FROM personne_contact c WHERE c.nom = n.nom AND c.prenom = n.prenom AND c.telephone = n.tel);

INSERT INTO designe (id_preadmission, id_contact, lien_patient, est_personne_confiance, est_personne_a_prevenir, formulaire_signe)
SELECT pr.id_preadmission, c.id_contact, n.lien, 1, 1, 0
FROM (
  SELECT '2850375999601' AS nir, 'Julien' AS prenom, '0655667788' AS tel, 'Conjoint' AS lien UNION ALL
  SELECT '1720769999602', 'Sophie', '0666778899', 'Conjoint' UNION ALL
  SELECT '2901175999603', 'Marc', '0677889900', 'Frère' UNION ALL
  SELECT '1680169999604', 'Chloé', '0688990011', 'Fille'
) n
JOIN patient pa          ON pa.numero_securite_sociale = n.nir
JOIN preadmission pr     ON pr.id_patient = pa.id_patient
JOIN personne_contact c  ON c.nom = pa.nom_usage AND c.prenom = n.prenom AND c.telephone = n.tel
WHERE NOT EXISTS (SELECT 1 FROM designe d WHERE d.id_preadmission = pr.id_preadmission);

-- ---------------------------------------------------------------------
-- 5. Volet médical déjà rempli par Dr FAURE pour GARNIER (consulté en lecture par le chef de service)
-- ---------------------------------------------------------------------
INSERT INTO dossier_medical (id_patient, antecedents_detail, allergies_detail, aucune_allergie_connue, date_mise_a_jour, id_personnel_mise_a_jour)
SELECT pa.id_patient, 'Coxarthrose gauche évoluée. Appendicectomie en 1990.', NULL, 1, TIMESTAMP('2026-12-14 16:05:00'), med.id_personnel
FROM patient pa JOIN personnel med ON med.identifiant = 'medecin_faure'
WHERE pa.numero_securite_sociale = '1720769999602'
  AND NOT EXISTS (SELECT 1 FROM dossier_medical d WHERE d.id_patient = pa.id_patient);

INSERT INTO atteint_de (id_patient, id_pathologie)
SELECT pa.id_patient, pat.id_pathologie
FROM patient pa JOIN pathologie pat ON pat.code_cim10 = 'I10'
WHERE pa.numero_securite_sociale = '1720769999602'
  AND NOT EXISTS (SELECT 1 FROM atteint_de a WHERE a.id_patient = pa.id_patient AND a.id_pathologie = pat.id_pathologie);

INSERT INTO prescrit (id_personnel, id_patient, id_medicament, date_prescription, posologie, frequence, voie)
SELECT med.id_personnel, pa.id_patient, m.id_medicament, TIMESTAMP('2026-12-14 16:05:00'), '5 mg', '1 fois par jour', 'Orale'
FROM patient pa
JOIN personnel med ON med.identifiant = 'medecin_faure'
JOIN medicament m  ON m.nom_commercial = 'Triatec'
WHERE pa.numero_securite_sociale = '1720769999602'
  AND NOT EXISTS (SELECT 1 FROM prescrit x WHERE x.id_patient = pa.id_patient AND x.id_medicament = m.id_medicament);

INSERT INTO avis_preop (id_preadmission, id_personnel, avis_global, avis_detaille, date_avis)
SELECT pr.id_preadmission, med.id_personnel, 'FAVORABLE', 'Patient apte. Hypertension équilibrée sous traitement.', TIMESTAMP('2026-12-14 16:05:00')
FROM preadmission pr
JOIN patient pa    ON pa.id_patient = pr.id_patient
JOIN personnel med ON med.identifiant = 'medecin_faure'
WHERE pa.numero_securite_sociale = '1720769999602'
  AND NOT EXISTS (SELECT 1 FROM avis_preop a WHERE a.id_preadmission = pr.id_preadmission);

-- ---------------------------------------------------------------------
-- 6. Décision déjà prise sur le dossier LAMBERT
-- ---------------------------------------------------------------------
INSERT INTO valide (id_preadmission, id_personnel, date_validation, decision, numero_pec, motif_rejet)
SELECT pr.id_preadmission, adm.id_personnel, TIMESTAMP('2026-12-11 11:30:00'), 'VALIDEE', 'PEC-2026-0142', NULL
FROM preadmission pr
JOIN patient pa    ON pa.id_patient = pr.id_patient
JOIN personnel adm ON adm.identifiant = 'administratif'
WHERE pa.numero_securite_sociale = '1680169999604'
  AND NOT EXISTS (SELECT 1 FROM valide v WHERE v.id_preadmission = pr.id_preadmission);

-- Vérification : 4 dossiers de recette, chacun avec un médecin de son service
-- SELECT pr.id_preadmission, pa.nom_usage, s.nom_service, m.nom AS medecin, pr.statut
-- FROM preadmission pr JOIN patient pa USING (id_patient) JOIN service s ON s.id_service = pr.id_service
-- JOIN personnel m ON m.id_personnel = pr.id_personnel_responsable ORDER BY pr.date_prevue_admission;
