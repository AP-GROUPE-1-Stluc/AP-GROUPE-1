<?php /** @var string $titre */ ?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($titre) ?> — Pré-admission LPFH</title>
  <?php // ?v= change à chaque modification du fichier : le navigateur recharge alors la nouvelle feuille de style ?>
  <link rel="stylesheet" href="css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../../../public/css/style.css') ?>">
</head>
<body>
