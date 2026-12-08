<?php
/**
 * VUE : statistiques du taux d'occupation des chambres (maquette « Tableau de bord »).
 * Chiffres agrégés uniquement, jamais l'identité des patients.
 *
 * @var array      $services  services médicaux (filtre)
 * @var array      $valeurs   paramètres de la période
 * @var array      $periode   période validée (libellé, dates)
 * @var array      $erreurs
 * @var array|null $resultat  calcul de TauxOccupation
 */
use App\Modele\Service\ValidationPeriode as VP;

$titre = 'Taux d\'occupation';
require __DIR__ . '/../partials/haut.php';
require __DIR__ . '/../partials/entete.php';
require_once __DIR__ . '/../partials/formulaire.php';

$type = is_string($valeurs['type'] ?? null) ? $valeurs['type'] : VP::MOIS;
$v = $valeurs + [
    'mois'      => $periode['debut'] instanceof DateTimeImmutable && $type === VP::MOIS ? $periode['debut']->format('Y-m') : date('Y-m'),
    'annee'     => date('Y'),
    'trimestre' => (string) intdiv((int) date('n') + 2, 3),
];
$pourcent = fn(?float $t) => $t === null ? 'Sans objet' : number_format($t, 1, ',', ' ') . ' %';
$nombre = fn($n) => number_format((float) $n, 0, ',', ' ');
?>
<main class="large">
  <div class="titre-page">
    <a class="lien-bouton" href="index.php?page=accueil_administratif">← Prises en charge</a>
    <h1 class="titre-centre">Taux d'occupation<?= $resultat ? ' — ' . e($periode['libelle']) : '' ?></h1>
    <span></span>
  </div>

  <form class="bloc filtres" method="get" action="index.php" novalidate>
    <input type="hidden" name="page" value="statistiques">
    <fieldset class="champ">
      <legend>Période</legend>
      <div class="radios">
        <?php foreach ([VP::MOIS => 'Mois', VP::TRIMESTRE => 'Trimestre', VP::LIBRE => 'Dates libres'] as $cle => $texte): ?>
          <label class="radio"><input type="radio" name="type" value="<?= $cle ?>" <?= $type === $cle ? 'checked' : '' ?>> <?= $texte ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <div class="ligne ligne-filtres">
      <?= champ('mois', 'Mois', $v, $erreurs, ['type' => 'month']) ?>
      <div class="ligne">
        <?= liste('trimestre', 'Trimestre', ['1' => '1er', '2' => '2e', '3' => '3e', '4' => '4e'], $v, $erreurs) ?>
        <?= champ('annee', 'Année', $v, $erreurs, ['type' => 'number', 'attributs' => ['min' => 2000, 'max' => 2100]]) ?>
      </div>
      <div class="ligne">
        <?= champ('date_debut', 'Du', $v, $erreurs, ['type' => 'date']) ?>
        <?= champ('date_fin', 'Au', $v, $erreurs, ['type' => 'date']) ?>
      </div>
      <?= liste('id_service', 'Service', array_column($services, 'nom', 'id'), $v, $erreurs) ?>
    </div>
    <p class="note">Le champ utilisé dépend du type de période choisi. Service vide = tous les services.</p>
    <div class="actions actions-gauche"><button type="submit">Calculer</button></div>
  </form>

  <?php if ($erreurs !== []): ?>
    <div class="message erreur" role="alert">La période est invalide : corrigez les champs signalés.</div>
  <?php elseif ($resultat !== null): ?>
    <div class="indicateurs">
      <div class="bloc indicateur">
        <span class="indicateur-libelle">Lits</span>
        <strong class="indicateur-valeur"><?= $nombre($resultat['total']['lits']) ?></strong>
        <span class="note"><?= $nombre($resultat['periode']['nuits']) ?> nuits sur la période</span>
      </div>
      <div class="bloc indicateur">
        <span class="indicateur-libelle">Taux d'occupation</span>
        <strong class="indicateur-valeur"><?= e($pourcent($resultat['total']['taux'])) ?></strong>
        <span class="note"><?= $nombre($resultat['total']['nuits_occupees']) ?> nuits occupées sur <?= $nombre($resultat['total']['nuits_possibles']) ?></span>
      </div>
      <div class="bloc indicateur">
        <span class="indicateur-libelle">Durée moyenne de séjour</span>
        <strong class="indicateur-valeur"><?= $resultat['duree_moyenne'] === null ? '—' : e(number_format($resultat['duree_moyenne'], 1, ',', ' ')) . ' nuits' ?></strong>
        <span class="note">Séjours terminés qui touchent la période</span>
      </div>
    </div>

    <section class="bloc">
      <h2>Taux par service</h2>
      <div class="tableau-defilant">
        <table class="tableau">
          <thead>
            <tr><th scope="col">Service</th><th scope="col">Lits</th><th scope="col">Nuits occupées</th><th scope="col">Nuits possibles</th><th scope="col">Taux</th></tr>
          </thead>
          <tbody>
            <?php foreach ($resultat['services'] as $s): ?>
              <tr>
                <td><?= e($s['nom']) ?></td>
                <td><?= $nombre($s['lits']) ?></td>
                <td><?= $nombre($s['nuits_occupees']) ?></td>
                <td><?= $nombre($s['nuits_possibles']) ?></td>
                <td class="cellule-taux">
                  <?php if ($s['taux'] === null): ?>
                    <span class="note">Sans objet (aucune chambre)</span>
                  <?php else: ?>
                    <div class="barre-taux" role="img" aria-label="<?= e($pourcent($s['taux'])) ?>">
                      <span style="width: <?= e((string) min(100, $s['taux'])) ?>%"></span>
                    </div>
                    <strong><?= e($pourcent($s['taux'])) ?></strong>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="note">Calcul : nuits occupées ÷ (lits × nuits de la période). Le jour d'entrée compte, le jour de sortie ne compte pas ;
        un séjour qui déborde de la période n'est compté que pour ses nuits dans la période. Aucune donnée de patient n'est affichée.</p>
    </section>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/../partials/bas.php'; ?>
