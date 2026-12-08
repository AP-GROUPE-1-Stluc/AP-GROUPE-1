<?php
/**
 * VUE : volet médical d'une pré-admission (consultation et complément par le médecin responsable).
 * Conforme à la maquette « Consultation & Complément Médical ». Affichage uniquement, aucune requête SQL.
 *
 * @var array $entete  pré-admission + résumé patient + praticien responsable
 * @var array $ref     antécédents courants et médicaments
 * @var array $valeurs valeurs à afficher
 * @var array $erreurs [champ => message]
 */
use App\Modele\Service\ValidationVoletMedical as VM;

$titre = 'Volet médical';
require __DIR__ . '/../partials/haut.php';
require __DIR__ . '/../partials/entete.php';
require_once __DIR__ . '/../partials/formulaire.php';

// N° de sécurité sociale masqué (minimisation RGPD) : sexe, année et mois de naissance seulement
$nir = (string) $entete['numero_securite_sociale'];
$nirMasque = substr($nir, 0, 1) . ' ' . substr($nir, 1, 2) . ' ' . substr($nir, 3, 2) . ' •• ••• •••';

$pathologiesCochees = array_map('intval', (array) ($valeurs['pathologies'] ?? []));
$aSupprimer = (array) ($valeurs['supprimer_traitement'] ?? []);
$texte = fn(string $cle) => is_scalar($valeurs[$cle] ?? null) ? (string) $valeurs[$cle] : '';
$confidentiel = '<p class="confidentiel">* Données confidentielles — accès réservé au médecin responsable et au chef de service.</p>';
$lecture = !empty($entete['lecture_seule']);   // chef de service : consultation sans modification
?>
<main class="large">
  <div class="titre-page">
    <a class="lien-bouton" href="index.php?page=accueil_medecin">← Mes pré-admissions</a>
    <h1 class="titre-centre"><?= $lecture ? 'Consultation médicale' : 'Consultation &amp; complément médical' ?> — <?= e($entete['nom_usage'] . ', ' . $entete['prenom']) ?></h1>
    <span class="badge-restreint"><?= $lecture ? 'Lecture seule — chef de service' : 'Accès restreint médecin' ?></span>
  </div>

  <?php if ($lecture): ?>
    <p class="message info">Vous consultez ce dossier en tant que chef du service <?= e($entete['nom_service']) ?> :
      seul le médecin responsable (Dr <?= e($entete['medecin_prenom'] . ' ' . $entete['medecin_nom']) ?>) peut le modifier.</p>
  <?php endif; ?>

  <?php if (!empty($erreur)): ?>
    <div class="message erreur" role="alert"><?= e($erreur) ?></div>
  <?php elseif (!empty($info)): ?>
    <div class="message info" role="status"><?= e($info) ?></div>
  <?php endif; ?>

  <section class="bloc resume-patient">
    <div class="resume-titre">
      <h2>Résumé patient</h2>
      <span>Dr <?= e($entete['medecin_prenom'] . ' ' . $entete['medecin_nom']) ?></span>
    </div>
    <dl class="resume-grille">
      <div><dt>Nom</dt><dd><?= e($entete['nom_usage']) ?></dd></div>
      <div><dt>Prénom(s)</dt><dd><?= e($entete['prenom']) ?></dd></div>
      <div><dt>Sexe</dt><dd><?= e($entete['sexe']) ?></dd></div>
      <div><dt>Date de naissance</dt><dd><?= e(date_fr($entete['date_naissance'])) ?></dd></div>
      <div><dt>N° Sécu</dt><dd><?= e($nirMasque) ?></dd></div>
      <div><dt>Motif</dt><dd><?= e($entete['motif_hospitalisation']) ?></dd></div>
      <div><dt>Service</dt><dd><?= e($entete['nom_service']) ?></dd></div>
      <div><dt>Entrée prévue</dt><dd><?= e(date_fr($entete['date_prevue_admission'])) ?> à <?= e(substr((string) $entete['heure_prevue_admission'], 0, 5)) ?></dd></div>
    </dl>
  </section>

  <form method="post" action="index.php?page=volet_medical&amp;id=<?= e((string) $entete['id_preadmission']) ?>" novalidate>
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <!-- Chef de service : tous les champs sont désactivés (le serveur refuse aussi tout enregistrement) -->
    <fieldset class="sans-cadre"<?= $lecture ? ' disabled' : '' ?>>

    <div class="colonnes">
      <!-- 4. Antécédents -->
      <section class="bloc bloc-medical">
        <h2>4. Antécédents médicaux &amp; chirurgicaux</h2>
        <div class="champ<?= isset($erreurs['antecedents_detail']) ? ' en-erreur' : '' ?>">
          <label for="antecedents_detail" class="visuellement-cache">Antécédents détaillés</label>
          <textarea id="antecedents_detail" name="antecedents_detail" rows="6" maxlength="<?= VM::TEXTE_LONG_MAX ?>"
                    placeholder="Saisir les antécédents détaillés..."><?= e($texte('antecedents_detail')) ?></textarea>
          <?= message_erreur('antecedents_detail', $erreurs) ?>
        </div>
        <fieldset class="interrupteurs<?= isset($erreurs['pathologies']) ? ' en-erreur' : '' ?>">
          <legend class="visuellement-cache">Antécédents courants</legend>
          <?php foreach ($ref['pathologies'] as $p): ?>
            <label class="interrupteur">
              <span><?= e($p['libelle']) ?></span>
              <input type="checkbox" name="pathologies[]" value="<?= e((string) $p['id']) ?>"
                     <?= in_array((int) $p['id'], $pathologiesCochees, true) ? 'checked' : '' ?>>
              <span class="curseur" aria-hidden="true"></span>
            </label>
          <?php endforeach; ?>
          <?= message_erreur('pathologies', $erreurs) ?>
        </fieldset>
        <?= $confidentiel ?>
      </section>

      <!-- 5. Allergies -->
      <section class="bloc bloc-medical">
        <h2>5. Allergies &amp; intolérances</h2>
        <div class="champ<?= isset($erreurs['allergies_detail']) ? ' en-erreur' : '' ?>">
          <label for="allergies_detail" class="visuellement-cache">Allergies connues</label>
          <textarea id="allergies_detail" name="allergies_detail" rows="6" maxlength="<?= VM::TEXTE_LONG_MAX ?>"
                    placeholder="Saisir les allergies connues..."><?= e($texte('allergies_detail')) ?></textarea>
          <?= message_erreur('allergies_detail', $erreurs) ?>
        </div>
        <div class="interrupteurs">
          <label class="interrupteur">
            <input type="checkbox" name="aucune_allergie_connue" value="1" <?= !empty($valeurs['aucune_allergie_connue']) ? 'checked' : '' ?>>
            <span class="curseur" aria-hidden="true"></span>
            <strong>Aucune allergie connue</strong>
          </label>
        </div>
        <?= $confidentiel ?>
      </section>

      <!-- 6. Traitements -->
      <section class="bloc bloc-medical">
        <h2>6. Traitements médicamenteux en cours</h2>
        <div class="tableau-defilant">
          <table class="tableau">
            <thead>
              <tr><th scope="col">Médicament</th><th scope="col">Dosage</th><th scope="col">Fréquence</th><th scope="col">Voie</th><th scope="col">Supprimer</th></tr>
            </thead>
            <tbody>
              <?php if (($valeurs['traitements'] ?? []) === []): ?>
                <tr><td colspan="5" class="note">Aucun traitement en cours enregistré.</td></tr>
              <?php endif; ?>
              <?php foreach ($valeurs['traitements'] ?? [] as $t): $cle = VM::cleTraitement($t); ?>
                <tr>
                  <td><?= e($t['nom_commercial']) ?><?= $t['dci'] && $t['dci'] !== $t['nom_commercial'] ? ' <span class="note">(' . e($t['dci']) . ')</span>' : '' ?></td>
                  <td><?= e($t['posologie']) ?></td>
                  <td><?= e($t['frequence']) ?></td>
                  <td><?= e($t['voie']) ?></td>
                  <td>
                    <label class="case case-supprimer">
                      <input type="checkbox" name="supprimer_traitement[]" value="<?= e($cle) ?>" <?= in_array($cle, $aSupprimer, true) ? 'checked' : '' ?>>
                      <span class="visuellement-cache">Supprimer <?= e($t['nom_commercial']) ?></span>
                    </label>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?= message_erreur('traitements', $erreurs) ?>

        <?php if (!$lecture): ?>
        <h3 class="sous-bloc">+ Ajouter un traitement</h3>
        <?php
        $medicaments = [];
        foreach ($ref['medicaments'] as $m) {
            $medicaments[$m['id']] = $m['nom_commercial'] . ($m['dosage'] ? ' — ' . $m['dosage'] : '');
        }
        ?>
        <div class="ligne">
          <?= liste('nouveau_medicament', 'Médicament', $medicaments, $valeurs, $erreurs) ?>
          <?= champ('nouveau_dosage', 'Dosage', $valeurs, $erreurs, ['attributs' => ['maxlength' => 100, 'placeholder' => '400 mg']]) ?>
        </div>
        <div class="ligne">
          <?= champ('nouveau_frequence', 'Fréquence', $valeurs, $erreurs, ['attributs' => ['maxlength' => 50, 'placeholder' => '3x/j']]) ?>
          <?= liste('nouveau_voie', 'Voie', choix_simples(VM::VOIES), $valeurs, $erreurs) ?>
        </div>
        <?php endif; ?>
        <?= $confidentiel ?>
      </section>

      <!-- 7. Avis pré-opératoire -->
      <section class="bloc bloc-medical">
        <h2>7. Avis pré-opératoire</h2>
        <div class="champ<?= isset($erreurs['avis_detaille']) ? ' en-erreur' : '' ?>">
          <label for="avis_detaille" class="visuellement-cache">Avis détaillé</label>
          <textarea id="avis_detaille" name="avis_detaille" rows="6" maxlength="<?= VM::TEXTE_LONG_MAX ?>"
                    placeholder="Avis détaillé..."><?= e($texte('avis_detaille')) ?></textarea>
          <?= message_erreur('avis_detaille', $erreurs) ?>
        </div>
        <?= liste('avis_global', 'Avis global', VM::AVIS, $valeurs, $erreurs) ?>
        <?php if (!empty($valeurs['date_avis'])): ?>
          <p class="note">Dernier avis enregistré le <?= e(date_fr($valeurs['date_avis'])) ?> à <?= e(substr((string) $valeurs['date_avis'], 11, 5)) ?>.</p>
        <?php endif; ?>
        <?= $confidentiel ?>
      </section>
    </div>

    </fieldset>

    <div class="actions">
      <?php if ($lecture): ?>
        <a class="lien-bouton" href="index.php?page=accueil_medecin">Retour</a>
      <?php else: ?>
        <a class="lien-bouton" href="index.php?page=accueil_medecin">Annuler</a>
        <button type="submit">Enregistrer les données médicales</button>
      <?php endif; ?>
    </div>
  </form>

  <!-- Traçabilité : qui a changé quoi, et quand -->
  <section class="bloc bloc-medical historique">
    <h2>Historique des modifications</h2>
    <?php if ($historique === []): ?>
      <p class="note">Aucune modification enregistrée pour ce patient.</p>
    <?php else: ?>
      <div class="tableau-defilant">
        <table class="tableau">
          <thead>
            <tr>
              <th scope="col">Date</th><th scope="col">Auteur</th><th scope="col">Pré-adm.</th>
              <th scope="col">Rubrique</th><th scope="col">Action</th><th scope="col">Avant</th><th scope="col">Après</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($historique as $h): ?>
              <tr>
                <td class="sans-retour"><?= e(date_fr($h['date_action'])) ?> <?= e(substr((string) $h['date_action'], 11, 5)) ?></td>
                <td>Dr <?= e($h['auteur_prenom'] . ' ' . $h['auteur_nom']) ?></td>
                <td>n° <?= e((string) $h['id_preadmission']) ?></td>
                <td><?= e($h['rubrique']) ?></td>
                <td><span class="statut action-<?= e(strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $h['action']) ?: $h['action'])) ?>"><?= e($h['action']) ?></span></td>
                <td class="valeur-historique"><?= $h['ancienne_valeur'] === null ? '—' : nl2br(e($h['ancienne_valeur'])) ?></td>
                <td class="valeur-historique"><?= $h['nouvelle_valeur'] === null ? '—' : nl2br(e($h['nouvelle_valeur'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?= $confidentiel ?>
  </section>
</main>
<?php require __DIR__ . '/../partials/bas.php'; ?>
