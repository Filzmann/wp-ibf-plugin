/* Notiz-Tag-Badges: Beim Fokus eines Notiz-Feldes werden vorhandene Tags
   (Datalist) plus Standard-Vorschläge als klickbare Badges angezeigt;
   Klick hängt den Tag kommagetrennt an den Feldwert an. Kein Build-Schritt. */
(function () {
  'use strict';

  var DEFAULT_TAGS = [
    'mehrfach teilgenommen',
    'zu wenig Arbeitsvolumen',
    'kurzfristig abgesagt',
    'Nachweis ausstehend'
  ];

  function collectSuggestions() {
    var seen = {};
    var out = [];
    DEFAULT_TAGS.concat(datalistValues()).forEach(function (tag) {
      var key = tag.toLowerCase();
      if (tag && !seen[key]) {
        seen[key] = true;
        out.push(tag);
      }
    });
    return out;
  }

  function datalistValues() {
    var list = document.getElementById('flzibf-notiz-datalist');
    var values = [];
    if (list) {
      Array.prototype.forEach.call(list.options, function (option) {
        if (option.value) {
          values.push(option.value);
        }
      });
    }
    return values;
  }

  function appendTag(input, tag) {
    var current = input.value.replace(/\s+$/, '');
    var tags = current ? current.split(',').map(function (t) { return t.trim(); }) : [];
    if (tags.map(function (t) { return t.toLowerCase(); }).indexOf(tag.toLowerCase()) !== -1) {
      return;
    }
    input.value = current ? current + (current.charAt(current.length - 1) === ',' ? ' ' : ', ') + tag : tag;
    input.focus();
  }

  document.addEventListener('DOMContentLoaded', function () {
    // "Als krank entfernen": optionaler Hinweis wird als Notiz-Tag angehängt.
    document.querySelectorAll('.flzibf-aktion-krank').forEach(function (link) {
      link.addEventListener('click', function (event) {
        var hinweis = window.prompt('Hinweis zur Krankmeldung (optional, z. B. "Grippe"):', '');
        if (hinweis === null) {
          return; // abgebrochen
        }
        event.preventDefault();
        var url = link.getAttribute('href');
        if (hinweis.trim() !== '') {
          url += '&flzibf_hinweis=' + encodeURIComponent(hinweis.trim());
        }
        window.location.href = url;
      });
    });

    var suggestions = collectSuggestions();
    var popup = document.createElement('div');
    popup.className = 'flzibf-notiz-badges';
    popup.setAttribute('role', 'listbox');
    popup.setAttribute('aria-label', 'Notiz-Tags');
    popup.style.display = 'none';

    suggestions.forEach(function (tag) {
      var badge = document.createElement('button');
      badge.type = 'button';
      badge.className = 'flzibf-notiz-badge';
      badge.setAttribute('role', 'option');
      badge.textContent = tag;
      badge.addEventListener('mousedown', function (event) {
        event.preventDefault(); // Fokus bleibt im Input
        appendTag(popup._target, tag);
      });
      popup.appendChild(badge);
    });

    document.querySelectorAll('.flzibf-notiz-input').forEach(function (input) {
      input.addEventListener('focus', function () {
        popup._target = input;
        if (input.parentNode) {
          input.parentNode.insertBefore(popup, input.nextSibling);
        }
        popup.style.display = '';
      });
      input.addEventListener('blur', function () {
        window.setTimeout(function () {
          popup.style.display = 'none';
        }, 150);
      });
    });
  });
})();
