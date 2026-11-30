(function () {
    'use strict';
    // Onglet « Imprimer » des menus : le bouton relance l'impression ; après
    // le formulaire, elle part seule une fois les logos chargés.
    function imprimer() { window.print(); }
    document.querySelectorAll('[data-psc-print]').forEach(function (button) {
        button.addEventListener('click', imprimer);
    });
    if (document.querySelector('[data-psc-auto-print]')) {
        if (document.readyState === 'complete') imprimer();
        else window.addEventListener('load', imprimer);
    }
}());
