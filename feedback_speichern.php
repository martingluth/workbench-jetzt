<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JETZT. Performance Tool</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        body { font-family: 'Inter', sans-serif; background-color: #F1F1F1; color: #162126; }
        .group-headline { color: #334155; font-size: 1.4rem; font-weight: 600; letter-spacing: -0.01em; margin-bottom: 0.75rem; } 
        .section-spacing { margin-top: 1.5rem; }
        .premium-card { background: white; border-radius: 1rem; box-shadow: 0 4px 16px rgba(22,33,38,0.04); padding: 0.75rem 1.5rem 1rem; margin-bottom: 0.75rem; border: 1px solid #f0f0f0; }
        .radio-container { display: inline-flex; align-items: center; position: relative; padding-left: 28px; margin-right: 24px; cursor: pointer; font-size: 20px; font-weight: 500; user-select: none; }
        .radio-container input { position: absolute; opacity: 0; }
        .checkmark { position: absolute; top: 50%; left: 0; transform: translateY(-50%); height: 18px; width: 18px; background-color: #fff; border: 2px solid #e2e8f0; border-radius: 50%; }
        .radio-container input:checked ~ .checkmark { background-color: #fff; border-color: #CEB290; border-width: 5px; }
        .btn-giant { background-color: #162126; color: white; width: 100%; max-width: 36rem; padding: 30px; border-radius: 9999px; font-weight: 700; font-size: 1.5rem; transition: all 0.5s; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); text-transform: uppercase; letter-spacing: 0.25em; display: block; cursor: pointer; border: none; }
        .btn-giant:hover { background-color: #CEB290; transform: translateY(-3px) scale(1.02); box-shadow: 0 30px 60px rgba(206,178,144,0.3); }
        .massnahmen-card { background: white; border-radius: 1.5rem; box-shadow: 0 4px 24px rgba(22,33,38,0.04); padding: 1.25rem 1.75rem; margin-bottom: 0.75rem; border: 1px solid #f1f5f9; display: flex; align-items: center; gap: 2rem; flex-wrap: wrap; }
        .massnahmen-label { font-size: 15px; font-weight: 600; color: #334155; min-width: 200px; flex: 1; }
        .massnahmen-radios { display: flex; gap: 8px; flex-wrap: wrap; }
        .m-radio-btn { position: relative; }
        .m-radio-btn input { position: absolute; opacity: 0; width: 0; height: 0; }
        .m-radio-btn label { display: inline-block; padding: 7px 18px; border-radius: 9999px; border: 2px solid #e2e8f0; font-size: 13px; font-weight: 700; cursor: pointer; transition: all 0.2s; color: #94a3b8; letter-spacing: 0.05em; }
        .m-radio-btn input:checked + label { border-color: #CEB290; color: #162126; background-color: #fdf8f3; }
    </style>
</head>
<body class="pb-40">

<div class="max-w-5xl mx-auto px-6 pt-8">

<a id="back-btn" href="/Kundenuebersicht_JP.php" 
   style="display:inline-flex;align-items:center;gap:6px;color:#162126;font-size:13px;font-weight:600;text-decoration:none;background:#fff;border:1px solid #e2e8f0;border-radius:9999px;padding:8px 18px;margin-bottom:24px;">
   ← Zurück zur Kundenübersicht
</a>

    <!-- ── HEADER – nur Kundenauswahl hinzugefügt, alles andere original ── -->
    <header class="mb-6 flex flex-col md:flex-row justify-between items-center gap-4">
    <div>
        <span class="text-[13px] font-bold uppercase tracking-widest text-slate-400">JETZT Performance</span>
        <h1 class="text-xl font-700 text-[#162126]">Wochenrückblick erstellen</h1>
    </div>
    <div class="flex flex-col gap-1">
        <span class="text-[11px] font-bold uppercase tracking-widest text-slate-400">Kunde</span>
        <select id="clientSelect"
            class="bg-white border-none rounded-xl p-3 shadow-sm outline-none focus:ring-2 focus:ring-[#CEB290] font-semibold min-w-[220px]">
            <option value="">– Kunde wählen –</option>
        </select>
    </div>
</header>

    <div id="form-container"></div>

    <h2 class="group-headline section-spacing">Maßnahmen</h2>
    <div class="premium-card" style="padding: 1.75rem 2rem;">
        <div id="massnahmen-container"></div>
    </div>

    <!-- Original Button + Result – UNVERÄNDERT -->
    <div class="mt-24 flex flex-col items-center">
        <button onclick="generateReport()" class="btn-giant">Bericht erstellen</button>

        <div id="text-result-area" class="mt-20 hidden text-left premium-card bg-[#F8FAFC] border-slate-200 w-full max-w-4xl">
            <div class="flex justify-between items-center mb-6 pb-4 border-b">
                <h3 class="text-[10px] font-bold uppercase tracking-[0.3em] text-slate-400"></h3>
                <button onclick="copyToClipboard()" class="text-[#CEB290] font-800 text-xs uppercase hover:underline">Kopieren</button>
            </div>
            <div id="live-text" class="text-slate-700 leading-relaxed whitespace-pre-line font-medium text-lg italic"></div>
            <div id="video-links-container" class="flex flex-wrap"></div>

            <!-- NEU: Speichern-Button erscheint unter dem generierten Text -->
            <div id="save-area" class="hidden mt-8 pt-6 border-t border-slate-100 flex items-center gap-4">
                <span class="text-slate-400 text-sm">Bericht für <span id="saveClientName" class="font-semibold text-slate-600"></span></span>
                
            </div>
        </div>
    </div>
</div>

<script>
// ── Datenbank ueber den Server (feedback_api.php), kein Schluessel im Browser (KADENZ 29.11.2026, Trello #34)
async function api(aktion, daten) {
    const r = await fetch('feedback_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign({ aktion: aktion }, daten || {}))
    });
    return r.json();
}

// Kunden laden
async function loadClients() {
    const clients = await api('kunden');
    if (!Array.isArray(clients)) { alert('Die Kundenliste konnte nicht geladen werden.'); return; }
    const sel = document.getElementById('clientSelect');
    clients.forEach(c => {
        const o = document.createElement('option');
        o.value = c.id;
        o.textContent = c.full_name;
        sel.appendChild(o);
    });
    // Vorauswahl aus URL
    const params = new URLSearchParams(location.search);
    if (params.get('client')) sel.value = params.get('client');
}
loadClients();

// Zurück-Button mit client ID updaten
const backBtn = document.getElementById('back-btn');
const clientParam = new URLSearchParams(location.search).get('client');
if (clientParam) backBtn.href = '/Kundenuebersicht_JP.php?client=' + clientParam;

// Auch beim Dropdown-Wechsel updaten
document.getElementById('clientSelect').addEventListener('change', function() {
    if (this.value) backBtn.href = '/Kundenuebersicht_JP.php?client=' + this.value;
    massnahmenIds = {};
    loadLastMassnahmen();
});



// ── ORIGINAL CONFIG – UNVERÄNDERT ──────────────────────────
const config = [
    { "g": "Allgemeine Daten", "t": "CheckIn ausgefüllt?", "o": ["ja", "nein"], "f": ["Danke für deinen Check-In.", "Bitte fülle den CheckIn aus"] },
    { "g": "Allgemeine Daten", "t": "Blutdruck-Werte?", "o": ["ja", "nein"], "f": ["Blutdruckwerte sind eingetragen.", "Bitte miss deinen Blutdruck zum nächsten CheckIn"] },
    { "g": "Allgemeine Daten", "t": "Aktuelle BZ Daten?", "o": ["ja", "nein"], "f": ["Sensor-Daten sind verfügbar.", "Bitte setze einen Blutzuckersensor"] },
    { "g": "Allgemeine Daten", "t": "Oura Ring getragen?", "o": ["ja", "nein"], "f": ["Ring-Daten sind vollständig da.", "Bitte trage regelmäßig deinen Oura Ring"] },
    { "g": "Stress & Erholung", "t": "HRV Trend", "o": ["gestiegen", "konstant", "inkonstant", "gesunken"], "f": ["Starker Trend nach oben.", "Dein Nervensystem ist stabil.", "Deine Erholung schwankt aktuell.", "Vorsicht, deine Erholung sinkt."], "l": ["", "", "https://jetzt-performance.de/hrv-inkonstant", "https://jetzt-performance.de/hrv-gesunken"] },
    { "g": "Stress & Erholung", "t": "Infekt/Erkrankung", "o": ["nein", "ja"], "f": ["Immunsystem hält gut stand.", "Fokus jetzt voll auf Genesung."], "l": ["", "https://jetzt-performance.de/infekt"] },
    { "g": "Schlaf", "t": "Schlafdauer", "o": ["gut", "inkonstant", "zu wenig"], "f": ["Deine Schlaflänge passt perfekt.", "Dauer der Nachtruhe schwankt.", "Gesamtschlafzeit ist zu kurz."], "l": ["", "https://jetzt-performance.de/schlafdauer-inkonstant", "https://jetzt-performance.de/schlafdauer-zu-kurz"] },
    { "g": "Schlaf", "t": "Tiefschlaf", "o": ["gut", "inkonstant", "zu wenig"], "f": ["Körperliche Regeneration läuft super.", "Tiefschlaf-Anteil ist wechselhaft.", "Körper tankt zu wenig auf."], "l": ["", "https://jetzt-performance.de/Tiefschlaf-inkonstant", "https://jetzt-performance.de/Tiefschlaf-zu-wenig"] },
    { "g": "Schlaf", "t": "REM Schlaf", "o": ["gut", "inkonstant", "zu wenig"], "f": ["Mentale Erholung sieht gut aus.", "Traumschlaf-Phasen sind unruhig.", "Kopf-Erholung kommt zu kurz."], "l": ["", "https://jetzt-performance.de/REM-inkonstant", "https://jetzt-performance.de/REM-zu-wenig"] },
    { "g": "Schlaf", "t": "Schlafenszeit", "o": ["konstant", "inkonstant", "zu spät"], "f": ["Rhythmus hast du im Griff.", "Bettgehzeit variiert noch zu stark.", "Geh bitte etwas früher schlafen."], "l": ["", "https://jetzt-performance.de/schlafenszeit-inkonstant", "https://jetzt-performance.de/schlafenszeit-zu-spaet"] },
    { "g": "Schlaf", "t": "Einschlafschwierigkeiten", "o": ["nein", "ja"], "f": ["Einschlafen läuft bei dir problemlos.", "Wir erkennen Tage mit Einschlafschwierigkeiten"], "l": ["", "https://jetzt-performance.de/Einschlafschwierigkeiten"] },
    { "g": "Schlaf", "t": "Durchschlafschwierigkeiten", "o": ["nein", "ja"], "f": ["Deine Nächte sind schön ruhig.", "Wir erkennen Tage mit Durchschlafschwierigkeiten"], "l": ["", "https://jetzt-performance.de/Durchschlafschwierigkeiten"] },
    { "g": "Bewegung", "t": "Medium Aktivität", "o": ["gut", "zu wenig"], "f": ["Trainingsreize sind gut gesetzt.", "Training bitte wieder aufnehmen."], "l": ["", "https://jetzt-performance.de/medium-aktivitaet-zu-gering"] },
    { "g": "Bewegung", "t": "Schritte", "o": ["gut", "zu wenig"], "f": ["Dein Schrittziel sicher erreicht.", "Bewegungsvolumen darf noch hoch."], "l": ["", "https://jetzt-performance.de/schritte-zu-gering"] },
    { "g": "Bewegung", "t": "Inaktivitätszeit", "o": ["gut", "inkonstant", "zu hoch"], "f": ["Schön viel Alltagsbewegung eingebaut.", "Bewegung im Alltag schwankt.", "Zu viel Sitzzeit im Alltag."], "l": ["", "https://jetzt-performance.de/Inaktivitaetszeit-inkonstant", "https://jetzt-performance.de/Inaktivitaetszeit-zu-hoch"] },
    { "g": "Gesundheit", "t": "Blutdruck", "o": ["normal", "zu hoch"], "f": ["Herz-Kreislauf ist im Soll.", "Du hast einen hohen Blutdruck"], "l": ["", "https://jetzt-performance.de/erhoehter-blutdruck"] },
    { "g": "Gesundheit", "t": "Gewichtsverlauf", "o": ["okay", "sinkt nicht"], "f": ["Trend geht in richtige Richtung.", "Dein Gewicht sinkt nicht"], "l": ["", "https://jetzt-performance.de/gewicht-sinkt-nicht"] },
    { "g": "Gesundheit", "t": "Muskelmasse", "o": ["steigt", "steigt nicht"], "f": ["Muskulatur baut sich auf.", "Deine Muskelmasse steigt nicht"], "l": ["", "https://jetzt-performance.de/muskelmasse-steigt-nicht"] }
];


    const massnahmenConfig = [
    { t: "1. Blutentnahme", f: [
        "Die erste Blutabnahme steht an. Wir geben dir eine Liste mit Blutwerten mit, die abgenommen werden sollen, sowie eine Liste mit Laboren in allen großen Städten. Alternativ kannst du die Abnahme auch beim Hausarzt durchführen lassen. Bitte schicke uns frühere Blutwerte (soweit vorhanden) und teile uns mit, wenn du neue Werte hast. Eine Übersicht zum Ablauf findest du hier: VIDEO",
        "Hier eine kurze Erinnerung an die Blutabnahme. Gib gerne Bescheid, wenn du Fragen hast. Hier noch einmal der Link zum Kurs, zu den Blutwerten und den Laboren.",
        "Es ist sehr wichtig, dass wir aktuelle Blutwerte von dir bekommen, damit wir die nächsten Schritte im Coaching gehen können. Bitte gib uns Bescheid, wenn du Fragen hast."
    ]},
    { t: "NEM Allgemein", f: [
        "Hier unsere generelle Empfehlung für Nahrungsergänzungsmittel. Nach der Blutabnahme passen wir diese Empfehlungen noch einmal genau an. Schicke uns gerne, welche du nehmen möchtest und ggf. auch welche du zusätzlich einnimmst: https://form.typeform.com/to/CRMoymss",
        "Hier eine kurze Erinnerung an die Nahrungsergänzungsmittel. Fülle bitte diesen Fragebogen aus: https://form.typeform.com/to/CRMoymss",
        "Es ist sehr wichtig, dass wir wissen, welche Nahrungsergänzungsmittel du nimmst. Fülle bitte diesen Fragebogen aus: https://form.typeform.com/to/CRMoymss"
    ]},
    { t: "NEM spezifisch", f: [
        "Hier unsere neue Empfehlung für deine Nahrungsergänzungsmittel basierend auf der Blutabnahme. Schicke uns gerne, welche Empfehlungen du übernehmen möchtest: https://form.typeform.com/to/CRMoymss",
        "Hier eine kurze Erinnerung an die Nahrungsergänzungsmittel. Fülle bitte diesen Fragebogen aus: https://form.typeform.com/to/CRMoymss",
        "Hier eine kurze Erinnerung an die Nahrungsergänzungsmittel. Fülle bitte diesen Fragebogen aus: https://form.typeform.com/to/CRMoymss"
    ]},
    { t: "Stabi-Trainingsplan", f: [
        "Wir möchten dir gerne einen Trainingsplan für funktionelles Training erstellen. Bitte fülle uns dazu folgenden Fragebogen aus: https://form.typeform.com/to/NZFspi3b",
        "Hier eine kurze Erinnerung an den Fragebogen für deinen persönlichen Trainingsplan: https://form.typeform.com/to/NZFspi3b",
        "Hier eine kurze Erinnerung an den Fragebogen für deinen persönlichen Trainingsplan: https://form.typeform.com/to/NZFspi3b"
    ]},
    { t: "Präventionsplan zuschicken", f: [
        "Hier findest du unseren Präventionsplan. Melde dich gerne, wenn du Fragen dazu hast: https://jetztperformance.learningsuite.io/admin/editor/rYCmvDpP/ZKbh8WSf/H8mbPz9p/2bBqVvt8?view=preview",
        "Hier eine kurze Erinnerung: Dein Präventionsplan wartet auf dich. Hast du ihn bereits angeschaut? https://jetztperformance.learningsuite.io/admin/editor/rYCmvDpP/ZKbh8WSf/H8mbPz9p/2bBqVvt8?view=preview",
        "Es ist wichtig, dass du deinen Präventionsplan kennst und in deinen Alltag integrierst. https://jetztperformance.learningsuite.io/admin/editor/rYCmvDpP/ZKbh8WSf/H8mbPz9p/2bBqVvt8?view=preview"
    ]},
    { t: "Mobility-Trainingsplan", f: [
        "Wir möchten dir einen individuellen Mobility-Trainingsplan zusammenstellen. Bitte fülle dazu diesen kurzen Fragebogen aus: https://form.typeform.com/to/NZFspi3b",
        "Hier eine kurze Erinnerung an den Fragebogen für deinen Mobility-Plan: https://form.typeform.com/to/NZFspi3b",
        "Bitte denk daran, den Fragebogen für deinen Mobility-Trainingsplan auszufüllen: https://form.typeform.com/to/NZFspi3b"
    ]},
    { t: "Kraft-Trainingsplan", f: [
        "Wir möchten dir einen individuellen Kraft-Trainingsplan erstellen. Bitte fülle diesen Fragebogen aus: https://form.typeform.com/to/NZFspi3b",
        "Hier eine kurze Erinnerung an den Fragebogen für deinen Kraft-Trainingsplan: https://form.typeform.com/to/NZFspi3b",
        "Dein Kraft-Trainingsplan ist ein zentraler Baustein deiner Entwicklung. Bitte nimm dir kurz Zeit für den Fragebogen: https://form.typeform.com/to/NZFspi3b"
    ]},
    { t: "Ausdauer-Trainingsplan", f: [
        "Wir möchten dir einen individuellen Ausdauer-Trainingsplan erstellen. Bitte fülle dazu diesen Fragebogen aus: https://form.typeform.com/to/NZFspi3b",
        "Kurze Erinnerung an den Fragebogen für deinen Ausdauer-Trainingsplan: https://form.typeform.com/to/NZFspi3b",
        "Ausdauer ist ein wichtiger Pfeiler deiner Gesundheit. Bitte fülle den Fragebogen aus: https://form.typeform.com/to/NZFspi3b"
    ]},
    { t: "HIIT-Trainingsplan", f: [
        "Wir möchten dir einen HIIT-Trainingsplan erstellen, der genau zu deinem aktuellen Fitnesslevel passt. Bitte fülle dazu diesen Fragebogen aus: https://form.typeform.com/to/NZFspi3b",
        "Kurze Erinnerung an den Fragebogen für deinen HIIT-Trainingsplan: https://form.typeform.com/to/NZFspi3b",
        "HIIT kann sehr effektiv sein, wenn es richtig dosiert ist. Bitte fülle den Fragebogen aus: https://form.typeform.com/to/NZFspi3b"
    ]},
    { t: "2. Blutentnahme", f: [
        "Die zweite Blutabnahme steht an. Bitte schicke uns Bescheid, wenn du neue Werte hast. Hier noch einmal der Link zum Kurs, zu den Blutwerten und den Laboren.",
        "Hier eine kurze Erinnerung an die zweite Blutabnahme. Gib gerne Bescheid, wenn du Fragen hast.",
        "Es ist sehr wichtig, dass wir aktuelle Blutwerte von dir bekommen. Bitte gib uns Bescheid, wenn du Fragen hast."
    ]},
    { t: "NEM verfeinern", f: [
        "Basierend auf deiner neuen Blutanalyse haben wir deine NEM-Empfehlung angepasst. Schicke uns gerne, welche Empfehlungen du übernehmen möchtest: https://form.typeform.com/to/CRMoymss",
        "Hier eine kurze Erinnerung an die angepassten NEM-Empfehlungen. Fülle bitte den Fragebogen aus: https://form.typeform.com/to/CRMoymss",
        "Es ist wichtig, dass deine Supplementierung auf dem aktuellen Stand deiner Blutwerte basiert: https://form.typeform.com/to/CRMoymss"
    ]},
    { t: "Stufe 3 Präventionsplan", f: [
        "Du bist jetzt bereit für Stufe 3 deines Präventionsplans: https://jetztperformance.learningsuite.io/admin/editor/rYCmvDpP/ZKbh8WSf/7GLSZqJV/qPbKT89r?view=preview",
        "Hier eine kurze Erinnerung: Hast du dir bereits Stufe 3 angeschaut? https://jetztperformance.learningsuite.io/admin/editor/rYCmvDpP/ZKbh8WSf/7GLSZqJV/qPbKT89r?view=preview",
        "Stufe 3 deines Präventionsplans ist ein wichtiger Schritt. Bitte gib uns Bescheid, wenn du Unterstützung brauchst. https://jetztperformance.learningsuite.io/admin/editor/rYCmvDpP/ZKbh8WSf/7GLSZqJV/qPbKT89r?view=preview"
    ]},
    { t: "Mobility 2", f: [
        "Es ist Zeit für deinen aktualisierten Mobility-Plan. Bitte fülle den Fragebogen aus: https://form.typeform.com/to/NZFspi3b",
        "Kurze Erinnerung an den Fragebogen für deinen neuen Mobility-Plan: https://form.typeform.com/to/NZFspi3b",
        "Dein Mobility-Plan sollte regelmäßig angepasst werden. Bitte nimm dir kurz Zeit für den Fragebogen: https://form.typeform.com/to/NZFspi3b"
    ]},
    { t: "Kraft 2", f: [
        "Es ist Zeit für deinen aktualisierten Kraft-Trainingsplan. Bitte fülle den Fragebogen aus: https://form.typeform.com/to/NZFspi3b",
        "Kurze Erinnerung an den Fragebogen für deinen neuen Kraft-Trainingsplan: https://form.typeform.com/to/NZFspi3b",
        "Dein Kraftniveau hat sich weiterentwickelt – Zeit für einen neuen Plan. Bitte fülle den Fragebogen aus: https://form.typeform.com/to/NZFspi3b"
    ]},
    { t: "Ausdauer 2", f: [
        "Es ist Zeit für deinen aktualisierten Ausdauer-Trainingsplan. Bitte fülle den Fragebogen aus: https://form.typeform.com/to/NZFspi3b",
        "Kurze Erinnerung an den Fragebogen für deinen neuen Ausdauer-Plan: https://form.typeform.com/to/NZFspi3b",
        "Deine Ausdauer hat sich weiterentwickelt – Zeit für einen neuen Plan. Bitte fülle den Fragebogen aus: https://form.typeform.com/to/NZFspi3b"
    ]},
    { t: "Stufe 4 Präventionsplan", f: [
        "Du bist jetzt bereit für Stufe 4 deines Präventionsplans: https://jetztperformance.learningsuite.io/admin/editor/rYCmvDpP/ZKbh8WSf/7GLSZqJV/qPbKT89r?view=preview",
        "Hier eine kurze Erinnerung: Hast du dir bereits Stufe 4 angeschaut? https://jetztperformance.learningsuite.io/admin/editor/rYCmvDpP/ZKbh8WSf/7GLSZqJV/qPbKT89r?view=preview",
        "Stufe 4 deines Präventionsplans ist ein wichtiger Schritt. Bitte gib uns Bescheid, wenn du Unterstützung brauchst. https://jetztperformance.learningsuite.io/admin/editor/rYCmvDpP/ZKbh8WSf/7GLSZqJV/qPbKT89r?view=preview"
    ]},
    { t: "3. Blutentnahme", f: [
        "Die dritte Blutabnahme steht an. Bitte schicke uns Bescheid, wenn du neue Werte hast.",
        "Hier eine kurze Erinnerung an die dritte Blutabnahme. Gib gerne Bescheid, wenn du Fragen hast.",
        "Es ist sehr wichtig, dass wir aktuelle Blutwerte von dir bekommen. Bitte gib uns Bescheid."
    ]},
    { t: "NEM Spezifisch 3", f: [
        "Hier unsere neue Empfehlung für deine Nahrungsergänzungsmittel basierend auf der dritten Blutabnahme. Schicke uns gerne, welche Empfehlungen du übernehmen möchtest: https://form.typeform.com/to/CRMoymss",
        "Hier eine kurze Erinnerung an die angepassten NEM-Empfehlungen nach der dritten Blutabnahme: https://form.typeform.com/to/CRMoymss",
        "Bitte melde dich, wenn du Fragen zu deinen NEM-Empfehlungen hast: https://form.typeform.com/to/CRMoymss"
    ]}
];

const M_OPTIONS = ["Info", "Erinnerung 1", "Erinnerung 2"];

// ── ORIGINAL Formular aufbauen – UNVERÄNDERT ────────────────
const container = document.getElementById('form-container');
let currentG = "";
config.forEach((item, i) => {
    if (item.g !== currentG) {
        currentG = item.g;
        const h = document.createElement('h2');
        h.className = "group-headline section-spacing";
        h.innerText = currentG;
        container.appendChild(h);
    }
    const card = document.createElement('div');
    card.className = "premium-card";
    card.innerHTML = `
        <div class="mb-1 mt-2" style="display:flex;align-items:center;justify-content:space-between">
            <span class="text-[13px] font-bold uppercase tracking-[0.25em] text-slate-400 italic">${item.t}</span>
            <button type="button" onclick="clearTopic(${i})"
                style="padding:3px 10px;border-radius:20px;border:1px solid #e2e8f0;font-size:11px;font-weight:600;cursor:pointer;background:#fff;color:#94a3b8;white-space:nowrap">
                ✕ löschen
            </button>
        </div>
        <div class="flex flex-wrap" style="align-items:center">
            ${item.o.map((opt, optIdx) => `
                <label class="radio-container">${opt}
                    <input type="radio" name="topic-${i}" value="${optIdx}">
                    <span class="checkmark"></span>
                </label>
            `).join('')}
            <input type="text" id="kommentar-${i}" class="kommentar-feld" placeholder="Kommentar (optional)"
                style="flex:1;min-width:220px;margin-top:4px;padding:6px 12px;border:1px solid #e2e8f0;border-radius:9999px;font-size:14px;color:#334155">
        </div>`;
    container.appendChild(card);
});

const STATUS_OPTIONS = {
    'zu_besprechen': { label: 'Zu besprechen', color: '#E24B4A', bg: '#FCEBEB' },
    'besprochen':    { label: 'Besprochen',    color: '#BA7517', bg: '#FFF3CD' },
    'geplant':       { label: 'Geplant',       color: '#185FA5', bg: '#EEF4FF' },
    'erinnert_1':    { label: 'Erinnert 1',    color: '#993556', bg: '#FDF0F5' },
    'erinnert_2':    { label: 'Erinnert 2',    color: '#534AB7', bg: '#F0EEFF' },
    'erledigt':      { label: 'Erledigt ✓',   color: '#0F6E56', bg: '#E1F5EE' },
};

const mContainer = document.getElementById('massnahmen-container');
massnahmenConfig.forEach((item, i) => {
    const row = document.createElement('div');
    row.className = "massnahmen-card";
    row.id = `mrow-${i}`;
    row.innerHTML = `
    <div class="massnahmen-label">${item.t}</div>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <div class="massnahmen-radios" id="mradios-${i}">
            ${M_OPTIONS.map((opt, oi) => `
                <div class="m-radio-btn">
                    <input type="radio" name="massnahme-${i}" id="m-${i}-${oi}" value="${oi}">
                    <label for="m-${i}-${oi}">${opt}</label>
                </div>
            `).join('')}
        </div>
        <button type="button" onclick="clearRadio(${i})"
            style="padding:4px 10px;border-radius:20px;border:1px solid #e2e8f0;font-size:11px;font-weight:600;cursor:pointer;background:#fff;color:#94a3b8;white-space:nowrap">
            ✕ löschen
        </button>
    </div>
    <div class="massnahmen-status" id="mstatus-${i}" style="display:flex;gap:4px;flex-wrap:wrap;margin-top:6px;width:100%">
        ${Object.entries(STATUS_OPTIONS).map(([key, s]) => `
            <button type="button"
                onclick="updateMassnahmeStatus(${i}, '${key}')"
                id="msbtn-${i}-${key}"
                style="padding:3px 10px;border-radius:20px;border:1px solid ${s.color}40;font-size:11px;font-weight:600;cursor:pointer;background:#fff;color:${s.color};transition:all .15s">
                ${s.label}
            </button>
        `).join('')}
    </div>`;

 
    mContainer.appendChild(row);
});


function clearTopic(i) {
    document.querySelectorAll(`input[name="topic-${i}"]`).forEach(r => {
        r.checked = false;
    });
    const k = document.getElementById(`kommentar-${i}`);
    if (k) k.value = '';
}
// Kommentar zum Wert (Trello #34)
function kommentarZu(i) {
    const k = document.getElementById(`kommentar-${i}`);
    return k ? k.value.trim() : '';
}


// Klick auf bereits gewählten Radio → abwählen
function handleRadioClick(i, oi) {
    const radio = document.getElementById(`m-${i}-${oi}`);
    setTimeout(() => {
        if (radio._wasChecked) {
            radio.checked = false;
            radio._wasChecked = false;
        } else {
            document.querySelectorAll(`input[name="massnahme-${i}"]`).forEach(r => r._wasChecked = false);
            radio._wasChecked = true;
        }
    }, 0);
}

// Alle Radios tracken
document.addEventListener('change', e => {
    if (e.target.type === 'radio') e.target._wasChecked = true;
});


function clearRadio(i) {
    document.querySelectorAll(`input[name="massnahme-${i}"]`).forEach(r => {
        r.checked = false;
        r._wasChecked = false;
    });
}


// Status-Button aktivieren
function setStatusBtn(i, status) {
    if (!status) return;
    const s = STATUS_OPTIONS[status];
    if (!s) return;
    Object.keys(STATUS_OPTIONS).forEach(key => {
        const btn = document.getElementById(`msbtn-${i}-${key}`);
        if (!btn) return;
        if (key === status) {
            btn.style.background = s.bg;
            btn.style.borderColor = s.color;
            btn.style.fontWeight = '700';
        } else {
            btn.style.background = '#fff';
            btn.style.borderColor = STATUS_OPTIONS[key].color + '40';
            btn.style.fontWeight = '600';
        }
    });
}

// Status in Supabase speichern
let massnahmenIds = {}; // report_massnahme id pro index

async function updateMassnahmeStatus(i, status) {
    const clientId = document.getElementById('clientSelect').value;
    if (!clientId) return;
    setStatusBtn(i, status);
    const id = massnahmenIds[i];
    if (!id) return;

    await api('massnahme_status', { id: id, status: status });
}


async function loadLastMassnahmen() {
    const params = new URLSearchParams(location.search);
    const clientId = params.get('client') || document.getElementById('clientSelect').value;
    if (!clientId) return;

    const massnahmen = await api('massnahmen', { client_id: clientId });
    if (!Array.isArray(massnahmen)) return;


        
massnahmen.forEach(m => {
    const idx = massnahmenConfig.findIndex(mc => mc.t === m.massnahme);
        if (idx === -1) return;
        if (m.stufe !== null && m.stufe > 0) {
    const radio = document.getElementById(`m-${idx}-${m.stufe - 1}`);
    if (radio) { radio.checked = true; radio._wasChecked = true; }
}
      
    if (m.status) setStatusBtn(idx, m.status);
    massnahmenIds[idx] = m.id;

    // Fälligkeitsdatum anzeigen
    if (m.due_date) {
        const label = document.querySelector(`#mrow-${idx} .massnahmen-label`);
        if (label) {
            const due = new Date(m.due_date);
            const today = new Date();
            const diff = Math.ceil((due - today) / (1000 * 60 * 60 * 24));
            const dateStr = due.toLocaleDateString('de-DE', { day:'2-digit', month:'2-digit', year:'numeric' });
            const color = diff < 0 ? '#E24B4A' : diff < 14 ? '#BA7517' : '#94a3b8';
            label.innerHTML += `<br><span style="font-size:11px;font-weight:500;color:${color}">${dateStr}${diff < 0 ? ' · überfällig' : diff < 14 ? ' · bald fällig' : ''}</span>`;
        }
    }
});
}
loadLastMassnahmen();


// ── ORIGINAL copyToClipboard – UNVERÄNDERT ──────────────────
function copyToClipboard() {
    let copyText = document.getElementById('live-text').innerText.trim();
    let videoPart = "";
    config.forEach((item, i) => {
        const checked = document.querySelector(`input[name="topic-${i}"]:checked`);
        if (checked) {
            const idx = checked.value;
            const link = (item.l && item.l[idx]) ? item.l[idx] : "";
            if (link && link.trim() !== "") videoPart += `• ${item.t}: ${link.trim()}\n`;
        }
    });
    if (videoPart !== "") {
        copyText += "\n\nHier die Video-Links zu den aktuell wichtigsten Maßnahmen:\n" + videoPart + "\nLass uns wissen, wie wir dich am besten unterstützen können. Anschließend erstellen wir dir ein detailliertes Feedback zu deinen Themen.\n\nViele Grüße";
    }
    const ta = document.createElement("textarea");
    ta.value = copyText;
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); alert("Text & Links kopiert!"); }
    catch (err) { alert("Fehler beim Kopieren."); }
    document.body.removeChild(ta);
}

// ── ORIGINAL generateReport – UNVERÄNDERT + Speichern vorbereiten ──
let lastReportData = null;

async function generateReport() {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF();

    // Kundenname aus Dropdown holen
    const sel = document.getElementById('clientSelect');
    const clientId   = sel.value;
    const clientName = sel.selectedOptions[0]?.text || '';
    const firstName  = clientName.split(' ')[0] || 'dort';

    const date = new Date().toLocaleDateString('de-DE');

    let liveTxt = `Hallo ${firstName},\nhier dein Wochenrückblick:\n`;

    const videoContainer = document.getElementById('video-links-container');
    if (videoContainer) { videoContainer.innerHTML = ''; videoContainer.className = "mt-6 space-y-2 pt-4 border-t border-slate-100"; }

    // Daten für Speicherung
    const reportItems = [];
    const reportMassnahmen = [];

    // PDF Header
    doc.setTextColor(22, 33, 38); doc.setFont("helvetica", "bold"); doc.setFontSize(28);
    doc.text("PERFORMANCE REPORT.", 20, 35);
    doc.setFontSize(10); doc.setTextColor(206, 178, 144);
    doc.text(`${clientName.toUpperCase()} | ${date}`, 20, 42);
    doc.setDrawColor(206, 178, 144); doc.line(20, 46, 190, 46);

    let y = 60;
    let currentGroup = "";

    // 1. Hauptkategorien (ohne Allgemeine Daten)
    config.forEach((item, i) => {
        const checked = document.querySelector(`input[name="topic-${i}"]:checked`);
        if (checked && item.g !== "Allgemeine Daten") {
            const idx = checked.value;
            const optionText = item.o[idx];
            const feedback = item.f[idx];
            const link = (item.l && item.l[idx]) ? item.l[idx] : "";

            const kommentar = kommentarZu(i);
            reportItems.push({ category: item.g, topic: item.t, option_value: optionText, feedback, video_link: link || null, kommentar: kommentar || null });

            if (item.g !== currentGroup) {
                currentGroup = item.g;
                y += 8;
                doc.setFontSize(14); doc.setFont("helvetica", "bold"); doc.setTextColor(206, 178, 144);
                doc.text(currentGroup.toUpperCase(), 20, y);
                liveTxt += `\n[ ${currentGroup.toUpperCase()} ]\n`;
                y += 12;
            }
            liveTxt += `• ${item.t}: ${optionText}\n`;
            if (kommentar) liveTxt += `  ${kommentar}\n`;
            if (link && link.trim() !== "" && videoContainer) {
                const linkWrap = document.createElement('div');
                linkWrap.className = "text-sm text-[#CEB290] font-mono break-all mb-2";
                linkWrap.innerHTML = `<span class="text-slate-400 uppercase text-[9px] font-bold block">${item.t}:</span>${link}`;
                videoContainer.appendChild(linkWrap);
            }
            doc.setFontSize(10); doc.setTextColor(22, 33, 38); doc.setFont("helvetica", "bold");
            doc.text(`${item.t}`, 20, y);
            doc.setFont("helvetica", "normal"); doc.setTextColor(80, 80, 80);
            doc.text(feedback, 75, y);
            if (link) { y += 5; doc.setFontSize(8); doc.setTextColor(206, 178, 144); doc.text(link, 75, y); }
            if (kommentar) {
                doc.setFontSize(9); doc.setFont("helvetica", "italic"); doc.setTextColor(100, 100, 100);
                doc.splitTextToSize(kommentar, 115).forEach(line => { y += 5; if (y > 280) { doc.addPage(); y = 30; } doc.text(line, 75, y); });
                doc.setFont("helvetica", "normal");
            }
            y += 10;
            if (y > 275) { doc.addPage(); y = 30; }
        }
    });

    // 2. Allgemeine Daten
    let generalHeaderAdded = false;
    config.forEach((item, i) => {
        const checked = document.querySelector(`input[name="topic-${i}"]:checked`);
        if (checked && item.g === "Allgemeine Daten") {
            const idx = checked.value;
            const feedback = item.f[idx];
            const kommentar = kommentarZu(i);
            reportItems.push({ category: 'Allgemeine Daten', topic: item.t, option_value: item.o[idx], feedback, video_link: null, kommentar: kommentar || null });
            if (!generalHeaderAdded) {
                liveTxt += `\nFür die nächste Woche bitte beachten:\n`;
                generalHeaderAdded = true;
                y += 12;
                doc.setFontSize(14); doc.setTextColor(206, 178, 144); doc.setFont("helvetica", "bold");
                doc.text("FÜR DIE NÄCHSTE WOCHE BITTE BEACHTEN", 20, y);
                y += 10;
            }
            liveTxt += `• ${feedback}\n`;
            if (kommentar) liveTxt += `  ${kommentar}\n`;
            doc.setFont("helvetica", "normal"); doc.setFontSize(10); doc.setTextColor(80, 80, 80);
            doc.text(feedback, 20, y);
            if (kommentar) {
                doc.setFontSize(9); doc.setFont("helvetica", "italic"); doc.setTextColor(100, 100, 100);
                doc.splitTextToSize(kommentar, 165).forEach(line => { y += 5; if (y > 280) { doc.addPage(); y = 30; } doc.text(line, 20, y); });
                doc.setFont("helvetica", "normal");
            }
            y += 8;
            if (y > 280) { doc.addPage(); y = 30; }
        }
    });

    // 3. Maßnahmen
    let massnahmenHeaderAdded = false;
    massnahmenConfig.forEach((item, i) => {
        const checked = document.querySelector(`input[name="massnahme-${i}"]:checked`);
        if (checked) {
            const idx = parseInt(checked.value);
            const fullText = item.f[idx];
            reportMassnahmen.push({ massnahme: item.t, stufe: idx, text: fullText });
            if (!massnahmenHeaderAdded) {
                liveTxt += `\n[ MAßNAHMEN ]\n`;
                massnahmenHeaderAdded = true;
                y += 12;
                if (y > 260) { doc.addPage(); y = 30; }
                doc.setFontSize(14); doc.setFont("helvetica", "bold"); doc.setTextColor(206, 178, 144);
                doc.text("MAßNAHMEN", 20, y);
                y += 14;
            }
            liveTxt += `\n${item.t}:\n${fullText}\n`;
            if (y > 265) { doc.addPage(); y = 30; }
            doc.setFontSize(10); doc.setFont("helvetica", "bold"); doc.setTextColor(22, 33, 38);
            doc.text(item.t, 20, y);
            y += 6;
            doc.setFont("helvetica", "normal"); doc.setTextColor(80, 80, 80); doc.setFontSize(9);
            const lines = doc.splitTextToSize(fullText, 165);
            lines.forEach(line => {
                if (y > 278) { doc.addPage(); y = 30; }
                doc.text(line, 20, y);
                y += 5;
            });
            y += 5;
        }
    });

    // Original Anzeige
    const liveTextElement = document.getElementById('live-text');
    const resultArea = document.getElementById('text-result-area');
    if (liveTextElement && resultArea) {
        liveTextElement.innerText = liveTxt;
        resultArea.classList.remove('hidden');
    }
    doc.save(`Performance_Report_${clientName.replace(' ','_')}_${date}.pdf`);

    
   // Automatisch speichern
   if (clientId) {
        const erg = await api('report_speichern', {
            client_id:   clientId,
            report_text: liveTxt,
            items:       reportItems,
            massnahmen:  reportMassnahmen
        }).catch(function () { return { ok: false }; });
        if (!erg || !erg.ok) alert('Der Bericht wurde erstellt, aber nicht vollständig gespeichert. Bitte Martin Bescheid geben.');
        document.getElementById('saveClientName').textContent = clientName;
        document.getElementById('save-area').classList.remove('hidden');
    }
}



</script>
</body>
</html>