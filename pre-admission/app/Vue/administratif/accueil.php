<?php
/**
 * VUE : accueil — Département administratif : pré-admissions à traiter et dernières décisions.
 * @var array $aTraiter
 * @var array $decisions
 */
use App\Modele\Service\ValidationPreadmission as V;

$titre = 'Département administratif';
require __DIR__ . '/../partials/haut.php';
require __DIR__ . '/../partials/entete.php';
require_once __DIR__ . '/../partials/formulaire.php';
$nom = fn(array $l) => trim(($l['civilite'] ?? '') . ' ' . $l['prenom'] . ' ' . $l['nom_usage']);
?>
<main class="large">
  <div class="titre-page">
    <div>
      <h1>Département administratif &amp; facturation</h1>
      <p class="sous-titre">Validation de la prise en charge des pré-admissions (données administratives uniquement).</p>
    </div>
    <a class="lien-bouton principal" href="index.php?page=statistiques">Taux d'occupation des chambres</a>
  </div>

  <section class="bloc">
    <h2>À traiter (<?= count($aTraiter) ?>)</h2>
    <?php if ($aTraiter === []): ?>
      <p class="note">Aucune pré-admission en attente de validation.</p>
    <?php else: ?>
      <div class="tableau-defilant">
        <table class="tableau">
          <thead>
            <tr>
              <th scope="col">N°</th><th scope="col">Patient</th><th scope="col">Service</th><th scope="col">Type de séjour</th>
              <th scope="col">Entrée prévue</th><th scope="col">Assurance maladie</th><th scope="col">Mutuelle</th>
              <th scope="col"><span class="visuellement-cache">Action</span></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($aTraiter as $pa): ?>
              <tr>
                <td><?= e((string) $pa['id_preadmission']) ?></td>
                <td><?= e($nom($pa)) ?></td>
                <td><?= e($pa['nom_service']) ?></td>
                <td><?= e(V::TYPES_SEJOUR[$pa['type_sejour']] ?? $pa['type_sejour']) ?></td>
                <td><?= e(date_fr($pa['date_prevue_admission'])) ?> à <?= e(substr((string) $pa['heure_prevue_admission'], 0, 5)) ?></td>
                <td><?= e($pa['nom_organisme'] ?? '—') ?></td>
                <td><?= e($pa['nom_mutuelle'] ?? 'Aucune') ?></td>
                <td><a class="lien-bouton principal" href="index.php?page=prise_en_charge&amp;id=<?= e((string) $pa['id_preadmission']) ?>">Traiter</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="bloc historique">
    <h2>Dernières décisions</h2>
    <?php if ($decisions === []): ?>
      <p class="note">Aucune décision enregistrée.</p>
    <?php else: ?>
      <div class="tableau-defilant">
        <table class="tableau">
          <thead>
            <tr><th scope="col">N°</th><th scope="col">Patient</th><th scope="col">Décision</th><th scope="col">N° PEC / motif</th><th scope="col">Par</th><th scope="col">Le</th></tr>
          </thead>
          <tbody>
            <?php foreach ($decisions as $d): ?>
              <tr>
                <td><a href="index.php?page=prise_en_charge&amp;id=<?= e((string) $d['id_preadmission']) ?>"><?= e((string) $d['id_preadmission']) ?></a></td>
                <td><?= e($nom($d)) ?></td>
                <td><span class="statut statut-<?= $d['decision'] === 'VALIDEE' ? 'validee' : 'rejetee' ?>"><?= $d['decision'] === 'VALIDEE' ? 'Validée' : 'Rejetée' ?></span></td>
                <td><?= e($d['decision'] === 'VALIDEE' ? ($d['numero_pec'] ?? '—') : (string) $d['motif_rejet']) ?></td>
                <td><?= e($d['agent_prenom'] . ' ' . $d['agent_nom']) ?></td>
                <td class="sans-retour"><?= e(date_fr($d['date_validation'])) ?> <?= e(substr((string) $d['date_validation'], 11, 5)) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</main>
<?php require __DIR__ . '/../partials/bas.php'; ?>
