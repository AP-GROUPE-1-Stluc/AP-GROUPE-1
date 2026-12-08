<?php
/**
 * VUE : accueil — Informaticien admin : personnel et état des comptes.
 * Aucune donnée patient n'est transmise à cette vue.
 * @var array $personnel
 */
$titre = 'Gestion des comptes';
require __DIR__ . '/../partials/haut.php';
require __DIR__ . '/../partials/entete.php';
require_once __DIR__ . '/../partials/formulaire.php';
$etats = ['ACTIF' => 'Actif', 'SUSPENDU' => 'Suspendu', 'REVOQUE' => 'Révoqué'];
?>
<main class="large">
  <div class="titre-page">
    <div>
      <h1>Gestion des comptes &amp; habilitations</h1>
      <p class="sous-titre">Comptes du personnel, profils et accès. Aucun accès aux données des patients.</p>
    </div>
    <a class="lien-bouton principal" href="index.php?page=compte_nouveau">Nouveau compte</a>
  </div>

  <section class="bloc">
    <h2>Personnel (<?= count($personnel) ?>)</h2>
    <div class="tableau-defilant">
      <table class="tableau">
        <thead>
          <tr>
            <th scope="col">Nom</th><th scope="col">Fonction</th><th scope="col">Service</th><th scope="col">Identifiant</th>
            <th scope="col">Profil</th><th scope="col">Expire le</th><th scope="col">État</th><th scope="col">Dernière connexion</th>
            <th scope="col"><span class="visuellement-cache">Action</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($personnel as $p): ?>
            <tr>
              <td><?= e($p['prenom'] . ' ' . $p['nom']) ?></td>
              <td><?= e($p['fonction'] ?? '—') ?></td>
              <td><?= e($p['nom_service'] ?? '—') ?></td>
              <td><code><?= e($p['identifiant']) ?></code></td>
              <td><?= e($p['libelle_role'] ?? '—') ?></td>
              <td><?= e($p['date_expiration'] ? date_fr($p['date_expiration']) : '—') ?></td>
              <td><span class="statut etat-<?= e(strtolower($p['etat'])) ?>"><?= e($etats[$p['etat']]) ?></span></td>
              <td class="sans-retour"><?= e($p['derniere_connexion'] ? date_fr($p['derniere_connexion']) . ' ' . substr($p['derniere_connexion'], 11, 5) : 'Jamais') ?></td>
              <td><a class="lien-bouton" href="index.php?page=compte&amp;id=<?= e((string) $p['id_personnel']) ?>">Gérer</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</main>
<?php require __DIR__ . '/../partials/bas.php'; ?>
