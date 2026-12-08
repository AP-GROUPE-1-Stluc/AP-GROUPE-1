<?php
/**
 * VUE : création d'un compte (fiche Personnel + identifiant + mot de passe + profil).
 * Les mots de passe ne sont jamais réaffichés.
 * @var array $ref
 * @var array $valeurs
 * @var array $erreurs
 */
use App\Modele\Service\ValidationCompte as VC;

$titre = 'Nouveau compte';
require __DIR__ . '/../partials/haut.php';
require __DIR__ . '/../partials/entete.php';
require_once __DIR__ . '/../partials/formulaire.php';
$profils  = array_column($ref['profils'], 'libelle_role', 'code_profil');
$services = array_column($ref['services'], 'nom', 'id');
?>
<main class="large">
  <div class="titre-page">
    <a class="lien-bouton" href="index.php?page=accueil_informaticien">← Comptes</a>
    <h1 class="titre-centre">Nouveau compte</h1>
    <span></span>
  </div>

  <?php if (!empty($erreur)): ?>
    <div class="message erreur" role="alert"><?= e($erreur) ?></div>
  <?php endif; ?>

  <form method="post" action="index.php?page=compte_nouveau" novalidate>
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <div class="colonnes">
      <section class="bloc">
        <h2>Fiche Personnel</h2>
        <div class="ligne">
          <?= champ('nom', 'Nom', $valeurs, $erreurs, ['obligatoire' => true, 'attributs' => ['maxlength' => 100]]) ?>
          <?= champ('prenom', 'Prénom', $valeurs, $erreurs, ['obligatoire' => true, 'attributs' => ['maxlength' => 100]]) ?>
        </div>
        <div class="ligne">
          <?= champ('fonction', 'Fonction', $valeurs, $erreurs, ['attributs' => ['maxlength' => 100, 'placeholder' => 'Chirurgien, Agent administratif...']]) ?>
          <?= liste('id_service', 'Service de rattachement', $services, $valeurs, $erreurs) ?>
        </div>
        <div class="ligne">
          <?= champ('email', 'Adresse e-mail', $valeurs, $erreurs, ['type' => 'email', 'attributs' => ['maxlength' => 100]]) ?>
          <?= champ('telephone', 'Téléphone', $valeurs, $erreurs, ['type' => 'tel']) ?>
        </div>
      </section>

      <section class="bloc">
        <h2>Compte et profil</h2>
        <?= champ('identifiant', 'Identifiant de connexion', $valeurs, $erreurs, ['obligatoire' => true, 'attributs' => ['maxlength' => 50, 'autocomplete' => 'off', 'placeholder' => 'p.nom']]) ?>
        <div class="ligne">
          <?= liste('code_profil', 'Profil', $profils, $valeurs, $erreurs, true) ?>
          <?= champ('date_expiration', 'Expire le (facultatif)', $valeurs, $erreurs, ['type' => 'date', 'attributs' => ['min' => date('Y-m-d')]]) ?>
        </div>
        <div class="ligne">
          <?= champ('mot_de_passe', 'Mot de passe initial', [], $erreurs, ['type' => 'password', 'obligatoire' => true, 'attributs' => ['autocomplete' => 'new-password', 'minlength' => VC::MOT_DE_PASSE_MIN]]) ?>
          <?= champ('mot_de_passe_confirmation', 'Confirmation', [], $erreurs, ['type' => 'password', 'obligatoire' => true, 'attributs' => ['autocomplete' => 'new-password']]) ?>
        </div>
        <p class="note"><?= VC::MOT_DE_PASSE_MIN ?> caractères minimum, avec au moins une lettre et un chiffre. Le mot de passe est enregistré haché et n'est jamais réaffiché.</p>
      </section>
    </div>
    <div class="actions">
      <a class="lien-bouton" href="index.php?page=accueil_informaticien">Annuler</a>
      <button type="submit">Créer le compte</button>
    </div>
  </form>
</main>
<?php require __DIR__ . '/../partials/bas.php'; ?>
