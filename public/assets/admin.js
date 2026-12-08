// Verwaltung: Tabellen sortieren (Klick auf Spaltenkopf) und filtern (Suchfeld). Ohne Bibliothek.
(function () {
  'use strict';

  function wert(zelle, typ) {
    var v = zelle.getAttribute('data-sort');
    if (v === null) { v = zelle.textContent.trim(); }
    if (typ === 'zahl') {
      var n = parseFloat(v.replace(',', '.'));
      return isNaN(n) ? Number.MAX_VALUE : n;
    }
    return v.toLocaleLowerCase('de');
  }

  document.querySelectorAll('table.sortierbar').forEach(function (tabelle) {
    var koepfe = tabelle.querySelectorAll('thead th');
    koepfe.forEach(function (th, spalte) {
      var typ = th.getAttribute('data-typ');
      if (!typ) { return; }
      th.setAttribute('tabindex', '0');
      function sortieren() {
        var auf = th.getAttribute('aria-sort') !== 'ascending';
        koepfe.forEach(function (k) { k.removeAttribute('aria-sort'); });
        th.setAttribute('aria-sort', auf ? 'ascending' : 'descending');
        var body = tabelle.tBodies[0];
        var zeilen = Array.prototype.slice.call(body.rows);
        zeilen.sort(function (a, b) {
          var x = wert(a.cells[spalte], typ), y = wert(b.cells[spalte], typ);
          var r = typ === 'zahl' ? x - y : x.localeCompare(y, 'de');
          return auf ? r : -r;
        });
        zeilen.forEach(function (z) { body.appendChild(z); });
      }
      th.addEventListener('click', sortieren);
      th.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sortieren(); }
      });
    });
  });

  document.querySelectorAll('input[data-filter]').forEach(function (feld) {
    var tabelle = document.getElementById(feld.getAttribute('data-filter'));
    var anzeige = document.querySelector('[data-treffer="' + feld.getAttribute('data-filter') + '"]');
    if (!tabelle) { return; }
    feld.addEventListener('input', function () {
      var suche = feld.value.trim().toLocaleLowerCase('de');
      var sichtbar = 0, alle = tabelle.tBodies[0].rows.length;
      Array.prototype.forEach.call(tabelle.tBodies[0].rows, function (z) {
        var treffer = suche === '' || z.textContent.toLocaleLowerCase('de').indexOf(suche) !== -1;
        z.hidden = !treffer;
        if (treffer) { sichtbar++; }
      });
      if (anzeige) { anzeige.textContent = suche === '' ? '' : sichtbar + ' von ' + alle + ' angezeigt'; }
    });
  });
})();
