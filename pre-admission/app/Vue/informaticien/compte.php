<?php
/**
 * VUE : gestion d'un compte et matrice des habilitations (maquette « Gestion du compte & matrice des habilitations »).
 * @var array $fiche
 * @var array $ref
 * @var array $matrice  droits par module hérités du profil (lecture seule)
 * @var bool  $soiMeme  le compte affiché est celui de l'informaticien connecté
 */
use App\Modele\Service\ValidationCompte as VC;

$titre = 'Gestion du compte';
require __DIR__ . '/../partials/haut.php';
require __DIR__ . '/../partials/entete.php';
require_once __DIR__ . '/../partials/formulaire.php';

$f = $fiche;
$etats = ['ACTIF' => 'Compte actif', 'SUSPENDU' => 'Compte suspendu', 'REVOQUE' => 'Compte révoqué'];
$profils = array_column($ref['profils'], 'libelle_role', 'code_profil');
$valeursProfil = $valeurs + ['code_profil' => $f['code_profil'] ?? '', 'date_expiration' => $f['date_expiration'] ?? ''];
$case = fn($v) => (int) $v === 1 ? '<span class="droit oui" aria-label="Oui">✓</span>' : '<span class="droit non" aria-label="Non">—</span>';
?>
<main class="large">
  <div class="titre-page">
    <a class="lien-bouton" href="index.php?page=accueil_informaticien">← Comptes</a>
  </div>

  <?php if (!empty($erreur)): ?>
    <div class="message erreur" role="alert"><?= e($erreur) ?></div>
  <?php elseif (!empty($info)): ?>
    <div class="message info" role="status"><?= e($info) ?></div>
  <?php endif; ?>

  <section class="bloc bandeau-dossier">
    <div>
      <h1 class="titre-dossier">Gestion du compte &amp; matrice des habilitations</h1>
      <p class="note">Utilisateur : <?= e($f['prenom'] . ' ' . $f['nom']) ?>
        <?= $f['email'] ? '· ' . e($f['email']) : '' ?> · Identifiant : <code><?= e($f['identifiant']) ?></code>
        · ID : #<?= e((string) $f['id_personnel']) ?><?= $f['nom_service'] ? ' · ' . e($f['nom_service']) : '' ?></p>
    </div>
    <span class="statut etat-<?= e(strtolower($f['etat'])) ?>"><?= e($etats[$f['etat']]) ?></span>
  </section>

  <?php if ($soiMeme): ?>
    <p class="message info">C'est votre propre compte : vous ne pouvez ni le suspendre, ni le révoquer, ni changer son profil.</p>
  <?php endif; ?>

  <div class="colonnes">
    <section class="bloc">
      <h2>1. Profil &amp; paramètres d'accès</h2>
      <form method="post" action="index.php?page=compte&amp;id=<?= e((string) $f['id_personnel']) ?>" novalidate>
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <div class="ligne">
          <?= liste('code_profil', 'Profil principal', $profils, $valeursProfil, $erreurs, true) ?>
          <?= champ('date_expiration', 'Expire le (facultatif)', $valeursProfil, $erreurs, ['type' => 'date', 'attributs' => ['min' => date('Y-m-d')]]) ?>
        </div>
        <div class="actions"><button type="submit" name="action" value="profil" <?= $soiMeme ? 'disabled' : '' ?>>Enregistrer le profil</button></div>
      </form>

      <h3 class="sous-bloc">État du compte</h3>
      <form method="post" action="index.php?page=compte&amp;id=<?= e((string) $f['id_personnel']) ?>" novalidate>
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <div class="actions actions-gauche">
          <?php if ($f['etat'] === 'ACTIF'): ?>
            <button type="submit" name="action" value="suspendre" class="bouton-secondaire" <?= $soiMeme ? 'disabled' : '' ?>>Suspendre</button>
          <?php elseif ($f['etat'] === 'SUSPENDU'): ?>
            <button type="submit" name="action" value="reactiver">Réactiver</button>
          <?php else: ?>
            <span class="note">Révoqué : attribuez un profil, puis réactivez le compte pour lui rendre l'accès.</span>
          <?php endif; ?>
        </div>
        <?php if ($f['etat'] !== 'REVOQUE'): ?>
          <div class="champ<?= isset($erreurs['confirmer_revocation']) ? ' en-erreur' : '' ?>">
            <?= case_a_cocher('confirmer_revocation', 'Je confirme la révocation (fin des habilitations, fiche conservée)', []) ?>
            <?= message_erreur('confirmer_revocation', $erreurs) ?>
          </div>
          <div class="actions actions-gauche">
            <button type="submit" name="action" value="revoquer" class="bouton-danger" <?= $soiMeme ? 'disabled' : '' ?>>Révoquer</button>
          </div>
        <?php endif; ?>
      </form>
    </section>

    <section class="bloc">
      <?php if ($f['code_profil'] === 'MEDECIN' && $f['nom_service'] !== null && (int) $f['est_medical'] === 1): ?>
        <?php $estChef = $f['id_chef_service'] !== null && (int) $f['id_chef_service'] === (int) $f['id_personnel']; ?>
        <h2>Chef de service</h2>
        <p class="note">
          <?php if ($estChef): ?>
            Chef du service <?= e($f['nom_service']) ?> : voit toutes les pré-admissions du service (volet médical en lecture seule).
          <?php elseif ($f['id_chef_service'] !== null): ?>
            Chef actuel du service <?= e($f['nom_service']) ?> : Dr <?= e($f['chef_prenom'] . ' ' . $f['chef_nom']) ?>. Le désigner remplacera ce chef.
          <?php else: ?>
            Le service <?= e($f['nom_service']) ?> n'a pas de chef.
          <?php endif; ?>
        </p>
        <form method="post" action="index.php?page=compte&amp;id=<?= e((string) $f['id_personnel']) ?>" novalidate>
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <div class="actions actions-gauche">
            <?php if ($estChef): ?>
              <button type="submit" name="action" value="chef_retirer" class="bouton-secondaire">Retirer le rôle de chef</button>
            <?php else: ?>
              <button type="submit" name="action" value="chef_designer" <?= $f['etat'] !== 'ACTIF' ? 'disabled' : '' ?>>Désigner chef de <?= e($f['nom_service']) ?></button>
            <?php endif; ?>
          </div>
        </form>
        <hr class="separateur">
      <?php endif; ?>

      <h2>Réinitialiser le mot de passe</h2>
      <form method="post" action="index.php?page=compte&amp;id=<?= e((string) $f['id_personnel']) ?>" novalidate>
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <?= champ('mot_de_passe', 'Nouveau mot de passe', [], $erreurs, ['type' => 'password', 'obligatoire' => true, 'attributs' => ['autocomplete' => 'new-password', 'minlength' => VC::MOT_DE_PASSE_MIN]]) ?>
        <?= champ('mot_de_passe_confirmation', 'Confirmation', [], $erreurs, ['type' => 'password', 'obligatoire' => true, 'attributs' => ['autocomplete' => 'new-password']]) ?>
        <p class="note"><?= VC::MOT_DE_PASSE_MIN ?> caractères minimum, une lettre et un chiffre. Enregistré haché, jamais réaffiché.</p>
        <div class="actions actions-gauche"><button type="submit" name="action" value="mot_de_passe">Réinitialiser</button></div>
      </form>
    </section>
  </div>

  <section class="bloc historique">
    <h2>2. Matrice des habilitations par module</h2>
    <p class="note"><?= $f['libelle_role'] ? 'Droits hérités du profil « ' . e($f['libelle_role']) . ' » (lecture seule).' : 'Aucun profil valide : aucun droit.' ?></p>
    <div class="tableau-defilant">
      <table class="tableau matrice">
        <thead><tr><th scope="col">Module</th><th scope="col">Lecture</th><th scope="col">Écriture</th><th scope="col">Administration</th></tr></thead>
        <tbody>
          <?php foreach ($matrice as $m): ?>
            <tr><td><?= e($m['libelle']) ?></td><td><?= $case($m['lecture']) ?></td><td><?= $case($m['ecriture']) ?></td><td><?= $case($m['administration']) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="note">Dernière connexion : <?= e($f['derniere_connexion'] ? date_fr($f['derniere_connexion']) . ' à ' . substr($f['derniere_connexion'], 11, 5) : 'jamais') ?>
      <?= $f['date_attribution'] ? ' · Profil attribué le ' . e(date_fr($f['date_attribution'])) : '' ?></p>
  </section>
</main>
<?php require __DIR__ . '/../partials/bas.php'; ?>
