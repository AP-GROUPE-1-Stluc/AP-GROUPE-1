<?php
/**
 * VUE : validation de la prise en charge d'une pré-admission (département administratif).
 * Conforme aux parties 1 (AMO) et 2 (AMC) de la maquette. Données administratives uniquement :
 * aucune donnée du volet médical n'est transmise à cette vue.
 *
 * @var array $dossier
 * @var array $valeurs
 * @var array $erreurs
 */
use App\Modele\Service\ValidationPreadmission as V;
use App\Modele\Service\ValidationPriseEnCharge as P;

$titre = 'Prise en charge';
require __DIR__ . '/../partials/haut.php';
require __DIR__ . '/../partials/entete.php';
require_once __DIR__ . '/../partials/formulaire.php';

$d = $dossier;
$enAttente = $d['statut'] === 'EN_ATTENTE_VALIDATION';
$statuts = ['EN_ATTENTE_VALIDATION' => 'En attente de validation', 'VALIDEE' => 'Validée', 'REJETEE' => 'Rejetée'];
$nomComplet = trim(($d['civilite'] ?? '') . ' ' . $d['prenom'] . ' ' . $d['nom_usage']);
if (!empty($d['nom_naissance']) && $d['nom_naissance'] !== $d['nom_usage']) {
    $nomComplet .= ' (né(e) ' . $d['nom_naissance'] . ')';
}
$nir = (string) $d['numero_securite_sociale'];
$nirLisible = trim(substr($nir, 0, 1) . ' ' . substr($nir, 1, 2) . ' ' . substr($nir, 3, 2) . ' ' . substr($nir, 5, 2) . ' '
    . substr($nir, 7, 3) . ' ' . substr($nir, 10, 3) . ' ' . $d['cle_nir']);

// Droits de l'assurance maladie : ouverts à la date d'entrée prévue ?
$droitsOk = $d['date_fin_droits'] !== null && $d['date_fin_droits'] >= $d['date_prevue_admission'];
?>
<main class="large">
  <div class="titre-page">
    <a class="lien-bouton" href="index.php?page=accueil_administratif">← Pré-admissions à traiter</a>
  </div>

  <?php if (!empty($erreur)): ?>
    <div class="message erreur" role="alert"><?= e($erreur) ?></div>
  <?php elseif (!empty($info)): ?>
    <div class="message info" role="status"><?= e($info) ?></div>
  <?php endif; ?>

  <section class="bloc bandeau-dossier">
    <div>
      <h1 class="titre-dossier">Dossier n° <?= e((string) $d['id_preadmission']) ?> — <?= e($nomComplet) ?></h1>
      <p class="note">NIR : <?= e($nirLisible) ?> · Né(e) le <?= e(date_fr($d['date_naissance'])) ?>
        · <?= e($d['nom_service']) ?> · <?= e(V::TYPES_SEJOUR[$d['type_sejour']] ?? $d['type_sejour']) ?>
        · Entrée le <?= e(date_fr($d['date_prevue_admission'])) ?> à <?= e(substr((string) $d['heure_prevue_admission'], 0, 5)) ?>
        <?= $d['chambre_particuliere'] ? '· Chambre particulière souhaitée' : '' ?></p>
    </div>
    <span class="statut statut-<?= e(strtolower($d['statut'])) ?>"><?= e($statuts[$d['statut']] ?? $d['statut']) ?></span>
  </section>

  <div class="colonnes">
    <section class="bloc">
      <h2>1. Vérification AMO (Assurance Maladie Obligatoire)</h2>
      <dl class="resume">
        <dt>Caisse de rattachement</dt>
        <dd><?= e($d['nom_organisme'] ? $d['nom_organisme'] . ($d['code_caisse'] ? ' (' . $d['code_caisse'] . ')' : '') : 'Non renseignée') ?></dd>
        <dt>Contrôle des droits</dt>
        <dd>
          <?php if ($d['date_fin_droits'] === null): ?>
            <span class="statut statut-brouillon">Date de fin de droits non renseignée</span>
          <?php elseif ($droitsOk): ?>
            <span class="statut statut-validee">Droits ouverts jusqu'au <?= e(date_fr($d['date_fin_droits'])) ?></span>
          <?php else: ?>
            <span class="statut statut-rejetee">Droits expirés le <?= e(date_fr($d['date_fin_droits'])) ?>, avant l'entrée</span>
          <?php endif; ?>
        </dd>
        <dt>Régime</dt>
        <dd><?= e($d['regime'] ?? 'Non renseigné') ?></dd>
        <dt>Exonération / ALD</dt>
        <dd><?= e($d['exoneration_ald'] ?: 'Aucune ALD déclarée') ?></dd>
        <dt>Carte Vitale lue le</dt>
        <dd><?= e($d['date_lecture_vitale'] ? date_fr($d['date_lecture_vitale']) : 'Non renseigné') ?></dd>
      </dl>
    </section>

    <section class="bloc">
      <h2>2. Validation AMC (Mutuelle)</h2>
      <dl class="resume">
        <dt>Organisme</dt>
        <dd><?= e($d['nom_mutuelle'] ?? 'Aucune mutuelle déclarée') ?></dd>
        <dt>N° d'adhérent</dt>
        <dd><?= e($d['numero_adherent'] ?? '—') ?></dd>
        <dt>Accord de prise en charge</dt>
        <dd>
          <?php if ($d['decision'] === P::VALIDER && $d['numero_pec']): ?>
            <span class="statut statut-validee">Reçu — PEC n° <?= e($d['numero_pec']) ?></span>
          <?php elseif ($d['nom_mutuelle'] === null): ?>
            Sans objet (pas de mutuelle)
          <?php else: ?>
            <span class="statut statut-brouillon">En attente</span>
          <?php endif; ?>
        </dd>
      </dl>
    </section>
  </div>

  <?php if ($enAttente): ?>
    <form method="post" action="index.php?page=prise_en_charge&amp;id=<?= e((string) $d['id_preadmission']) ?>" novalidate>
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <div class="colonnes decision">
        <section class="bloc">
          <h2>Valider la prise en charge</h2>
          <?= champ('numero_pec', 'N° de prise en charge (accord mutuelle)', $valeurs, $erreurs, [
              'obligatoire' => $d['nom_mutuelle'] !== null, 'attributs' => ['maxlength' => 50, 'placeholder' => 'PEC-123456', 'autocomplete' => 'off']]) ?>
          <div class="actions">
            <button type="submit" name="action" value="valider">Valider la prise en charge</button>
          </div>
        </section>
        <section class="bloc">
          <h2>Rejeter au secrétariat</h2>
          <div class="champ<?= isset($erreurs['motif_rejet']) ? ' en-erreur' : '' ?>">
            <label for="motif_rejet">Motif du rejet <span class="etoile">*</span></label>
            <textarea id="motif_rejet" name="motif_rejet" rows="3" maxlength="<?= P::MOTIF_MAX ?>"
                      placeholder="Ex. : droits AMO expirés, carte de mutuelle manquante..."><?= e(is_string($valeurs['motif_rejet'] ?? null) ? $valeurs['motif_rejet'] : '') ?></textarea>
            <?= message_erreur('motif_rejet', $erreurs) ?>
          </div>
          <div class="actions">
            <button type="submit" name="action" value="rejeter" class="bouton-danger">Rejeter au secrétariat</button>
          </div>
        </section>
      </div>
      <?= message_erreur('action', $erreurs) ?>
    </form>
  <?php else: ?>
    <section class="bloc">
      <h2>Décision</h2>
      <dl class="resume">
        <dt>Décision</dt><dd><?= e($statuts[$d['statut']] ?? $d['statut']) ?></dd>
        <?php if ($d['decision'] === P::VALIDER): ?>
          <dt>N° de prise en charge</dt><dd><?= e($d['numero_pec'] ?? '—') ?></dd>
        <?php else: ?>
          <dt>Motif du rejet</dt><dd><?= e((string) $d['motif_rejet']) ?></dd>
        <?php endif; ?>
        <dt>Par</dt><dd><?= e(trim(($d['agent_prenom'] ?? '') . ' ' . ($d['agent_nom'] ?? ''))) ?></dd>
        <dt>Le</dt><dd><?= e(date_fr($d['date_validation'])) ?> à <?= e(substr((string) $d['date_validation'], 11, 5)) ?></dd>
      </dl>
    </section>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/../partials/bas.php'; ?>
