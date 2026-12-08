// Pré-admission, étape 2 : la liste « Praticien responsable » ne propose que les médecins du service choisi.
// Confort d'affichage uniquement : le serveur refuse de toute façon un médecin d'un autre service.
(function () {
  var service = document.getElementById('id_service');
  var medecin = document.getElementById('id_personnel_responsable');
  var aucun = document.getElementById('aucun-medecin');
  if (!service || !medecin) {
    return;
  }

  function filtrer() {
    var choisi = service.value;
    var visibles = 0;
    Array.prototype.forEach.call(medecin.options, function (option) {
      if (option.value === '') {
        return;                                   // « — Choisir — » toujours proposé
      }
      var duService = choisi !== '' && option.getAttribute('data-service') === choisi;
      option.hidden = !duService;
      option.disabled = !duService;
      if (duService) {
        visibles++;
      }
    });
    // Le médecin sélectionné n'est pas du service : on vide le choix
    var selection = medecin.options[medecin.selectedIndex];
    if (selection && selection.disabled) {
      medecin.value = '';
    }
    medecin.disabled = choisi === '';
    if (aucun) {
      aucun.hidden = choisi === '' || visibles > 0;
    }
  }

  service.addEventListener('change', filtrer);
  filtrer();
})();
