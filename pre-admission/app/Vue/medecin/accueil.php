<?php
/**
 * VUE : accueil — Espace médecin : pré-admissions dont il est le praticien responsable.
 * @var array $preadmissions
 */
use App\Modele\Service\ValidationPreadmission as V;
use App\Modele\Service\ValidationVoletMedical as VM;

$titre = 'Espace médecin';
require __DIR__ . '/../partials/haut.php';
require __DIR__ . '/../partials/entete.php';
require_once __DIR__ . '/../partials/formulaire.php';
?>
<main class="large">
  <div class="titre-page">
    <div>
      <h1>Espace médecin</h1>
      <p class="sous-titre">Pré-admissions dont vous êtes le praticien responsable : consultation et complément du volet médical.</p>
    </div>
    <span class="badge-restreint">Accès restreint médecin</span>
  </div>

  <section class="bloc">
    <h2>Mes pré-admissions (<?= count($preadmissions) ?>)</h2>
    <?php if ($preadmissions === []): ?>
      <p class="note">Aucune pré-admission ne vous est attribuée pour l'instant.</p>
    <?php else: ?>
      <div class="tableau-defilant">
        <table class="tableau">
          <thead>
            <tr>
              <th scope="col">N°</th>
              <th scope="col">Patient</th>
              <th scope="col">Né(e) le</th>
              <th scope="col">Motif</th>
              <th scope="col">Service</th>
              <th scope="col">Type de séjour</th>
              <th scope="col">Entrée prévue</th>
              <th scope="col">Avis pré-opératoire</th>
              <th scope="col"><span class="visuellement-cache">Action</span></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($preadmissions as $pa): ?>
              <tr>
                <td><?= e((string) $pa['id_preadmission']) ?></td>
                <td><?= e(trim(($pa['civilite'] ?? '') . ' ' . $pa['prenom'] . ' ' . $pa['nom_usage'])) ?></td>
                <td><?= e(date_fr($pa['date_naissance'])) ?></td>
                <td><?= e($pa['motif_hospitalisation']) ?></td>
                <td><?= e($pa['nom_service']) ?></td>
                <td><?= e(V::TYPES_SEJOUR[$pa['type_sejour']] ?? $pa['type_sejour']) ?></td>
                <td><?= e(date_fr($pa['date_prevue_admission'])) ?> à <?= e(substr((string) $pa['heure_prevue_admission'], 0, 5)) ?></td>
                <td>
                  <?php if ($pa['avis_global'] === null): ?>
                    <span class="statut statut-brouillon">À donner</span>
                  <?php else: ?>
                    <span class="statut statut-avis-<?= e(strtolower($pa['avis_global'])) ?>"><?= e(VM::AVIS[$pa['avis_global']] ?? $pa['avis_global']) ?></span>
                  <?php endif; ?>
                </td>
                <td><a class="lien-bouton" href="index.php?page=volet_medical&amp;id=<?= e((string) $pa['id_preadmission']) ?>">Ouvrir le dossier</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <?php if ($servicesDuChef !== []): ?>
    <!-- Chef de service : toutes les pré-admissions de son service, volet médical en lecture seule -->
    <section class="bloc historique">
      <h2>Pré-admissions de mon service — <?= e(implode(', ', $servicesDuChef)) ?> (<?= count($duService) ?>)</h2>
      <p class="note">En tant que chef de service, vous consultez ces dossiers en lecture seule ; seul le médecin responsable les modifie.</p>
      <?php if ($duService === []): ?>
        <p class="note">Aucune pré-admission dans votre service pour l'instant.</p>
      <?php else: ?>
        <div class="tableau-defilant">
          <table class="tableau">
            <thead>
              <tr>
                <th scope="col">N°</th><th scope="col">Patient</th><th scope="col">Motif</th><th scope="col">Médecin responsable</th>
                <th scope="col">Entrée prévue</th><th scope="col">Avis pré-opératoire</th>
                <th scope="col"><span class="visuellement-cache">Action</span></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($duService as $pa): $responsable = (int) $pa['id_personnel_responsable'] === $utilisateur->id; ?>
                <tr>
                  <td><?= e((string) $pa['id_preadmission']) ?></td>
                  <td><?= e(trim(($pa['civilite'] ?? '') . ' ' . $pa['prenom'] . ' ' . $pa['nom_usage'])) ?></td>
                  <td><?= e($pa['motif_hospitalisation']) ?></td>
                  <td>Dr <?= e($pa['medecin_prenom'] . ' ' . $pa['medecin_nom']) ?><?= $responsable ? ' (vous)' : '' ?></td>
                  <td><?= e(date_fr($pa['date_prevue_admission'])) ?> à <?= e(substr((string) $pa['heure_prevue_admission'], 0, 5)) ?></td>
                  <td>
                    <?php if ($pa['avis_global'] === null): ?>
                      <span class="statut statut-brouillon">Non donné</span>
                    <?php else: ?>
                      <span class="statut statut-avis-<?= e(strtolower($pa['avis_global'])) ?>"><?= e(VM::AVIS[$pa['avis_global']] ?? $pa['avis_global']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td><a class="lien-bouton" href="index.php?page=volet_medical&amp;id=<?= e((string) $pa['id_preadmission']) ?>"><?= $responsable ? 'Ouvrir le dossier' : 'Consulter' ?></a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/../partials/bas.php'; ?>
