(function () {
    'use strict';
    var PSC_MENU = window.PSC_MENU;
    var rules = PSC_MENU.rules;
    // Expressions et mots-clés fournis par Psc_Menus::label_rules(), aucune règle dupliquée ici.
    // Retire les accents pour comparer les mots-clés #… : NFD isole les
    // diacritiques, que la classe (U+0300 à U+036F, caractères combinants
    // écrits tels quels, souvent invisibles à l'écran) supprime.
    function tagKey(word) {
        return word.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }
    function parse(raw) {
        return raw.split(/\r\n|\r|\n/).map(function (line) {
            var found = {};
            line = line.trim().replace(new RegExp(rules.tag, 'gu'), function (match, before, word) {
                var key = tagKey(word);
                if (!Object.prototype.hasOwnProperty.call(rules.tags, key)) return match;
                found[rules.tags[key]] = true;
                return before;
            }).trim();
            Object.keys(rules.suffixes).some(function (key) {
                if (new RegExp(rules.suffixes[key], 'u').test(line)) { found[key] = true; return true; }
                return false;
            });
            rules.cleanup.forEach(function (pattern) { line = line.replace(new RegExp(pattern, 'gu'), ''); });
            return { name: line.replace(/\s{2,}/gu, ' ').trim(), labels: rules.order.filter(function (key) { return found[key]; }) };
        }).filter(function (dish) { return dish.name !== ''; });
    }
    function render() {
        var total = 0, bio = 0, durable = 0, labellises = 0;
        document.querySelectorAll('[data-menu-input]').forEach(function (input) {
            var preview = input.parentElement.querySelector('[data-menu-preview]');
            preview.replaceChildren();
            parse(input.value).forEach(function (dish) {
                var estBio = dish.labels.indexOf('bio') !== -1, estDurable = dish.labels.indexOf('durable') !== -1;
                total++;
                if (estBio) bio++;
                if (estDurable) durable++;
                if (estBio || estDurable) labellises++;
                var chip = document.createElement('span');
                chip.className = 'psc-menu-dish';
                chip.textContent = dish.name;
                dish.labels.forEach(function (key) {
                    var label = PSC_MENU.labels[key];
                    var img = document.createElement('img');
                    img.src = label.url;
                    img.alt = img.title = label.alt;
                    img.dataset.label = key;
                    img.height = 16;
                    img.style.cssText = 'height:16px;width:auto;flex:none;border:0;';
                    chip.appendChild(img);
                });
                preview.appendChild(chip);
            });
        });
        var summary = document.getElementById('psc-menu-summary');
        if (summary) summary.textContent = PSC_MENU.summary.replace('%n', total).replace('%b', bio).replace('%r', durable).replace('%p', total ? Math.round(labellises * 100 / total) : 0);
    }
    document.querySelectorAll('[data-menu-input]').forEach(function (input) { input.addEventListener('input', render); });
    render();
})();
