/* Onglet « Imprimer » des menus : la fin de la période ne peut pas précéder
   son début. Le sélecteur de fin est borné au début choisi, et une fin
   devenue antérieure est ramenée au début pour que le calendrier s'y ouvre.
   Le serveur refait le contrôle (cf. Psc_Menu_Affiche::erreur_periode()). */
(function () {
    'use strict';
    var debut = document.getElementById('psc-print-debut');
    var fin = document.getElementById('psc-print-fin');
    if (!debut || !fin) return;
    function borner() {
        // Une date en cours de frappe (année incomplète) est valide mais lointaine dans le passé : on attend le format complet.
        if (!/^\d{4}-\d{2}-\d{2}$/.test(debut.value) || debut.value < '1000') { return; }
        fin.min = debut.value;
        if (fin.value === '' || fin.value < debut.value) fin.value = debut.value;
    }
    debut.addEventListener('change', borner);
    debut.addEventListener('input', borner);
}());
