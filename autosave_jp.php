<?php
/**
 * autosave_jp.php - Automatisches Speichern fuer Textfelder der Workbench (Trello #32).
 * Aufruf am Seitenende: autosaveJP($client_id, $felder, $entwuerfe, $bearbeiten);
 *
 * $felder     Felder mit festem Speicherort, speichern 2,5 s nach dem letzten Tippen,
 *             beim Verlassen des Feldes und beim Schliessen der Seite (sendBeacon).
 *             Eintrag: ['ta' => id, 'btn' => id des Speichern-Knopfs, 'url' => Endpunkt,
 *                       'wert' => Name des Werts im JSON, 'extra' => weitere JSON-Felder]
 * $entwuerfe  ids von Feldern fuer NEUE Notizen. Kein automatisches Anlegen (Doppel-Eintraege),
 *             sondern Entwurf im Browser (14 Tage), Wiederherstellung beim naechsten Oeffnen.
 *             Nach erfolgreichem Speichern wbEntwurfLoeschen(id) aufrufen.
 * $bearbeiten Felder zum Bearbeiten bestehender Notizen, die per JS erzeugt werden.
 *             Eintrag: ['prefix' => 'cnedit-', 'url' => 'edit_coaching_note.php']
 *             Speichert wie $felder, JSON {note_id, note_text}, leerer Text wird nicht gespeichert.
 * KADENZ, 29.11.2026
 */

if (!function_exists('autosaveJP')) {
function autosaveJP(string $clientId, array $felder = [], array $entwuerfe = [], array $bearbeiten = []): void {
    $cfg = json_encode([
        'client'     => $clientId,
        'felder'     => array_values($felder),
        'entwuerfe'  => array_values($entwuerfe),
        'bearbeiten' => array_values($bearbeiten),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
?>
<script>
(function (CFG) {
  if (!CFG.client) return;
  var WARTEN = 2500, ENTWURF_TAGE = 14;
  var offen = [];

  function uhrzeit() { return new Date().toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }); }
  function setz(el, text, farbe) { if (el) { el.textContent = text; el.style.color = farbe; } }
  function statusEl(nachElement) {
    var s = document.createElement('span');
    s.style.cssText = 'font-size:11px;color:#aaa;margin-left:10px';
    if (nachElement && nachElement.parentNode) nachElement.parentNode.insertBefore(s, nachElement.nextSibling);
    return s;
  }

  // Ein Feld mit automatischem Speichern verbinden
  function verbinde(ta, url, bodyFn, statusNach, leerNichtSpeichern) {
    if (!ta || ta.dataset.wbAuto) return;
    ta.dataset.wbAuto = '1';
    var f = { el: ta, url: url, body: bodyFn, gespeichert: ta.value, timer: null, leer: !!leerNichtSpeichern };
    f.status = statusEl(statusNach || ta);
    f.speichern = function () {
      clearTimeout(f.timer); f.timer = null;
      var wert = ta.value;
      if (wert === f.gespeichert || (f.leer && !wert.trim())) return;
      setz(f.status, 'speichert…', '#aaa');
      fetch(f.url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(f.body(wert)) })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d && d.ok) { f.gespeichert = wert; setz(f.status, 'automatisch gespeichert ' + uhrzeit(), '#1D9E75'); }
          else setz(f.status, 'nicht gespeichert, bitte auf Speichern klicken', '#A32D2D');
        })
        .catch(function () { setz(f.status, 'nicht gespeichert, bitte auf Speichern klicken', '#A32D2D'); });
    };
    ta.addEventListener('input', function () {
      setz(f.status, 'Änderung noch nicht gespeichert', '#BA7517');
      clearTimeout(f.timer); f.timer = setTimeout(f.speichern, WARTEN);
    });
    ta.addEventListener('blur', function () { if (ta.value !== f.gespeichert) f.speichern(); });
    offen.push(f);
    return f;
  }

  CFG.felder.forEach(function (c) {
    var ta = document.getElementById(c.ta);
    if (!ta) return;
    var btn = c.btn ? document.getElementById(c.btn) : null;
    var f = verbinde(ta, c.url, function (v) {
      var b = { client_id: CFG.client };
      for (var k in (c.extra || {})) b[k] = c.extra[k];
      b[c.wert] = v;
      return b;
    }, btn || ta, false);
    // Manuelles Speichern: kein doppelter Auto-Aufruf
    if (btn && f) btn.addEventListener('click', function () {
      clearTimeout(f.timer); f.timer = null; f.gespeichert = ta.value; setz(f.status, '', '#aaa');
    });
  });

  // Bearbeiten bestehender Notizen: Felder entstehen erst beim Klick auf "Bearbeiten"
  if (CFG.bearbeiten.length) {
    var pruefe = function () {
      CFG.bearbeiten.forEach(function (c) {
        document.querySelectorAll('textarea[id^="' + c.prefix + '"]').forEach(function (ta) {
          if (ta.dataset.wbAuto) return;
          var id = ta.id.substring(c.prefix.length);
          var original = ta.value;
          var body = function (v) { return { note_id: id, note_text: v.trim() }; };
          var f = verbinde(ta, c.url, body, ta, true);
          // "Abbrechen" stellt den urspruenglichen Text wieder her, auch wenn schon automatisch gespeichert wurde
          var knoepfe = ta.parentNode ? ta.parentNode.querySelectorAll('button') : [];
          knoepfe.forEach(function (b) {
            if (b.textContent.trim() !== 'Abbrechen' || b.dataset.wbAbbrechen) return;
            b.dataset.wbAbbrechen = '1';
            b.addEventListener('click', function () {
              if (!f) return;
              clearTimeout(f.timer); f.timer = null;
              if (f.gespeichert !== original && original.trim()) {
                try { navigator.sendBeacon(c.url, new Blob([JSON.stringify(body(original))], { type: 'application/json' })); } catch (e) {}
              }
              ta.value = original; f.gespeichert = original;
            }, true);
          });
        });
      });
    };
    new MutationObserver(pruefe).observe(document.body, { childList: true, subtree: true });
    pruefe();
  }

  // Beim Verlassen der Seite Ausstehendes noch abschicken
  function ausstehendAbschicken() {
    offen.forEach(function (f) {
      if (!f.el.isConnected || f.el.value === f.gespeichert || (f.leer && !f.el.value.trim())) return;
      try {
        var blob = new Blob([JSON.stringify(f.body(f.el.value))], { type: 'application/json' });
        if (navigator.sendBeacon(f.url, blob)) f.gespeichert = f.el.value;
      } catch (e) {}
    });
  }
  window.addEventListener('pagehide', ausstehendAbschicken);
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') ausstehendAbschicken(); });

  // Entwuerfe fuer neue Notizen
  function schluessel(id) { return 'wb_entwurf_' + CFG.client + '_' + id; }
  window.wbEntwurfLoeschen = function (id) { try { localStorage.removeItem(schluessel(id)); } catch (e) {} };

  CFG.entwuerfe.forEach(function (id) {
    var ta = document.getElementById(id);
    if (!ta) return;
    var hinweis = document.createElement('div');
    hinweis.style.cssText = 'font-size:11px;color:#aaa;margin-top:4px';
    ta.parentNode.insertBefore(hinweis, ta.nextSibling);
    try {
      var roh = localStorage.getItem(schluessel(id));
      if (roh) {
        var e = JSON.parse(roh);
        if (!e.t || (Date.now() - (e.ts || 0)) > ENTWURF_TAGE * 864e5) {
          localStorage.removeItem(schluessel(id));
        } else if (!ta.value.trim()) {
          ta.value = e.t;
          var dt = new Date(e.ts);
          hinweis.innerHTML = 'Nicht gespeicherter Entwurf vom ' + dt.toLocaleDateString('de-DE') + ' ' +
            dt.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) +
            ' wiederhergestellt. Mit Speichern übernehmen oder <a href="#" style="color:#A32D2D">verwerfen</a>.';
          hinweis.style.color = '#BA7517';
          hinweis.querySelector('a').addEventListener('click', function (ev) {
            ev.preventDefault(); ta.value = ''; window.wbEntwurfLoeschen(id); hinweis.textContent = '';
          });
        }
      }
    } catch (e) {}
    var t = null;
    ta.addEventListener('input', function () {
      clearTimeout(t);
      t = setTimeout(function () {
        try {
          if (ta.value.trim()) {
            localStorage.setItem(schluessel(id), JSON.stringify({ t: ta.value, ts: Date.now() }));
            setz(hinweis, 'Entwurf in diesem Browser gesichert ' + uhrzeit() + ', noch nicht gespeichert', '#aaa');
          } else {
            window.wbEntwurfLoeschen(id); hinweis.textContent = '';
          }
        } catch (e) {}
      }, 800);
    });
  });
})(<?= $cfg ?>);
</script>
<?php
}
}
