<?php
/**
 * system_hinweise.php - Betriebshinweise, die sichtbar bleiben (A19)
 *
 * Hintergrund: Am 22.09.2026 fiel der PDF-Import aus, weil das Guthaben des
 * KI-Zugangs aufgebraucht war. Die Meldung sah nur, wer gerade importierte.
 * Danach war der Ausfall wieder unsichtbar und niemand hat aufgeladen.
 * Ein Hinweis bleibt deshalb oben auf der Seite stehen, bis jemand ihn quittiert.
 *
 * Eingebunden in Blutwerte_JP.php (meldet) und Kundenuebersicht_JP.php (zeigt).
 */

require_once __DIR__ . '/config.php';

function shRequest($methode, $pfad, $body = null, $prefer = 'return=minimal') {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $pfad);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $methode);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
        'Prefer: ' . $prefer
    ));
    $antwort = curl_exec($ch);
    $code    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr    = curl_error($ch);
    curl_close($ch);
    if ($antwort === false || $cerr !== '') return array('ok' => false, 'daten' => null);
    return array('ok' => ($code < 400), 'daten' => json_decode($antwort, true));
}

/**
 * Meldet einen Betriebshinweis. Besteht bereits ein offener Hinweis derselben
 * Art, wird nur der Zaehler und der Zeitpunkt der letzten Meldung erhoeht.
 * Schlaegt das fehl, laeuft die aufrufende Seite normal weiter.
 */
function hinweisMelden($art, $text) {
    $offen = shRequest('GET', 'system_hinweise?art=eq.' . rawurlencode($art)
        . '&quittiert_am=is.null&select=id,anzahl', null, 'count=none');

    if ($offen['ok'] && is_array($offen['daten']) && count($offen['daten']) > 0) {
        $satz = $offen['daten'][0];
        shRequest('PATCH', 'system_hinweise?id=eq.' . rawurlencode($satz['id']), array(
            'anzahl'         => ((int)$satz['anzahl']) + 1,
            'letzte_meldung' => gmdate('c'),
            'text'           => $text
        ));
        return;
    }

    shRequest('POST', 'system_hinweise', array(array(
        'art'  => $art,
        'text' => $text
    )));
}

/** Liefert den offenen Hinweis einer Art oder null. */
function hinweisOffen($art) {
    $r = shRequest('GET', 'system_hinweise?art=eq.' . rawurlencode($art)
        . '&quittiert_am=is.null&select=id,text,erkannt_am,letzte_meldung,anzahl',
        null, 'count=none');
    if (!$r['ok'] || !is_array($r['daten']) || count($r['daten']) === 0) return null;
    return $r['daten'][0];
}

/** Gibt das Banner aus, wenn ein Hinweis offen ist. */
function hinweisBanner($art) {
    $h = hinweisOffen($art);
    if (!$h) return;

    $seit = '';
    if (!empty($h['erkannt_am'])) {
        $dt = new DateTime($h['erkannt_am']);
        $dt->setTimezone(new DateTimeZone('Europe/Berlin'));
        $seit = $dt->format('d.m.Y H:i');
    }
    $wdh = ((int)$h['anzahl'] > 1) ? ', seitdem ' . (int)$h['anzahl'] . ' mal aufgetreten' : '';
    ?>
    <div id="sysHinweis" style="background:#FFF3CD;border:1px solid #F0D48A;border-radius:6px;padding:12px 14px;margin-bottom:16px">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:14px">
        <div style="font-size:13px;color:#7A5200">
          <strong style="display:block;margin-bottom:2px">Der PDF-Import steht still</strong>
          <?= htmlspecialchars($h['text']) ?>
          <div style="font-size:12px;margin-top:4px;color:#9a7430">
            Erstmals aufgefallen am <?= htmlspecialchars($seit) ?><?= htmlspecialchars($wdh) ?>.
          </div>
        </div>
        <button type="button" class="btn btn-o" style="font-size:12px;white-space:nowrap"
                onclick="hinweisQuittieren('<?= $h['id'] ?>')">Erledigt</button>
      </div>
    </div>
    <script>
    function hinweisQuittieren(id) {
      if (!confirm('Hinweis als erledigt markieren? Er erscheint erneut, wenn der Import wieder ausfällt.')) return;
      fetch('quittiere_hinweis.php', {
        method:  'POST',
        headers: {'Content-Type': 'application/json'},
        body:    JSON.stringify({id: id})
      })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.ok) { location.reload(); return; }
        alert('Der Hinweis konnte nicht quittiert werden.');
      })
      .catch(function () { alert('Verbindung zur Datenbank fehlgeschlagen.'); });
    }
    </script>
    <?php
}