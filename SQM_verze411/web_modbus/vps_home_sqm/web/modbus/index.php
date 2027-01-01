<?php declare(strict_types=1); ?>
<!doctype html>
<html lang="cs"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="dark"><title>Modbus – ovládací panel</title>
<link rel="stylesheet" href="style.css"><script src="app.js" defer></script>
</head><body>
<header class="topbar"><div><div class="eyebrow">SQM AstroMiK · RS485 · NB114 · WireGuard</div><h1>Modbus terminál</h1><p class="subtitle">Ovládání zařízení a archiv měření</p></div>
<div class="connection" id="connection"><span class="dot"></span><span id="connectionText">Ověřuji spojení…</span></div></header>
<main class="page">
<section class="panel common"><div><h2>Komunikační nastavení</h2><p>Adresa zařízení platí pro všechny operace.</p></div>
<label class="field compact"><span>Modbus slave ID</span><input id="slave" type="number" min="1" max="15" value="1"></label></section>
<div class="operations">
<section class="panel"><div class="card-title"><span class="number">01</span><div><h2>Čtení EEPROM</h2><p>Přečtení hodnoty parametru.</p></div><button type="button" class="quiet small help-button" data-help="eepromHelp">Nápověda</button></div>
<form id="readForm" class="operation-form"><label class="field"><span>Adresa parametru</span><input name="parameter" type="number" min="0" max="699" value="660" required></label><button type="submit">Přečíst parametr</button></form><div class="result" id="readResult"></div></section>
<section class="panel"><div class="card-title"><span class="number">02</span><div><h2>Zápis EEPROM</h2><p>Změna hodnoty parametru.</p></div><button type="button" class="quiet small help-button" data-help="eepromHelp">Nápověda</button></div>
<form id="writeForm" class="operation-form"><label class="field"><span>Adresa parametru</span><input name="parameter" type="number" min="0" max="699" value="660" required></label><label class="field"><span>Nová hodnota (0–255)</span><input name="value" type="number" min="0" max="255" value="0" required></label><button type="submit" class="operation-action">Zapsat parametr</button></form><div class="result" id="writeResult"></div></section>
<section class="panel"><div class="card-title"><span class="number">03</span><div><h2>Stažení záznamu</h2><p>Stažení existujícího měření podle indexu.</p></div></div>
<form id="recordForm" class="operation-form"><label class="field"><span>Index záznamu</span><input name="index" type="number" min="0" max="65535" value="1" required></label><button type="submit">Stáhnout záznam</button></form><div class="result" id="recordResult"></div></section>
<section class="panel"><div class="card-title"><span class="number">04</span><div><h2>Nové měření</h2><p>Průběžný stav a automatické stažení výsledku.</p></div></div>
<div class="measure-actions"><button id="measureButton" type="button">Spustit měření</button><button id="cancelButton" type="button" class="danger" disabled>Konec</button></div><div class="result" id="measureResult"></div></section>
<section class="panel"><div class="card-title"><span class="number">05</span><div><h2>Zobrazení z databáze</h2><p>Načtení uloženého záznamu bez komunikace se zařízením.</p></div></div><form id="databaseForm" class="operation-form"><label class="field"><span>Index záznamu</span><input name="index" type="number" min="0" max="65535" required></label><button type="submit">Zobrazit z databáze</button></form><div class="result" id="databaseResult"></div></section>
<section class="panel"><div class="card-title"><span class="number">06</span><div><h2>Časová zóna</h2><p>Přepnutí časové zóny v zařízení.</p></div></div><div class="measure-actions"><button type="button" class="operation-action" id="winterButton">Zimní čas</button><button type="button" class="operation-action" id="summerButton">Letní čas</button></div><div class="result" id="timezoneResult"></div></section>
<section class="panel"><div class="card-title"><span class="number">07</span><div><h2>Poslední záznam</h2><p>Přečtení indexu posledního záznamu z registru 30040.</p></div></div><button type="button" class="operation-action" id="lastIndexButton">Přečíst poslední index</button><div class="result" id="lastIndexResult"></div></section>
<section class="panel"><div class="card-title"><span class="number">08</span><div><h2>Aktuální čas zařízení</h2><p>Čtení registrů 30033 až 30039 a porovnání s časem serveru.</p></div></div><button type="button" class="operation-action" id="readDeviceTimeButton">Přečíst čas zařízení</button><div class="result" id="deviceTimeResult"></div></section>
<section class="panel"><div class="card-title"><span class="number">09</span><div><h2>Nastavení času zařízení</h2><p>Nastavení podle času VPS se zachováním aktuální časové zóny zařízení.</p></div></div><button type="button" class="operation-action" id="setDeviceTimeButton">Nastavit čas podle serveru</button><div class="result" id="setDeviceTimeResult"></div></section>
</div>
<br>
<section class="panel raw-panel"><div class="card-title"><span class="number">10</span><div><h2>Ruční Modbus terminál</h2><p>Vlastní požadavek s automatickým výpočtem CRC. Komunikace se neukládá do databáze.</p></div></div>
<form id="rawForm" class="operation-form raw-form">
<label class="field"><span>Funkce</span><select name="function" id="rawFunction"><option value="3">03 – Čtení holding registrů</option><option value="4">04 – Čtení input registrů</option><option value="6">06 – Zápis jednoho registru</option><option value="16">10 – Zápis více registrů</option></select></label>
<label class="field"><span class="address-label"><span>Počáteční adresa (0–65535)</span><strong id="rawRegisterLabel" aria-live="polite"></strong></span><input name="address" id="rawAddress" type="number" min="0" max="65535" value="0" required></label>
<label class="field raw-count-field"><span>Počet registrů</span><input name="count" id="rawCount" type="number" min="1" max="40" value="1" required></label>
<label class="field raw-values-field" id="rawValuesField"><span id="rawValuesLabel">Hodnota registru (0–65535)</span><textarea name="values" id="rawValues" rows="3" placeholder="Např. 123 nebo 10, 20, 30"></textarea></label>
<button type="submit" id="rawSendButton">Odeslat Modbus požadavek</button>
</form><div class="result" id="rawResult"></div></section>
<section class="panel communication"><div class="section-heading"><div><h2>Komunikace</h2><p>Rámce aktuální operace; historie se trvale neukládá.</p></div><button type="button" class="quiet small" id="clearFrames">Vymazat zobrazení</button></div><div id="frames" class="frames empty">Zatím nebyla provedena žádná operace.</div></section>
<section class="panel data-panel" id="dataPanel" hidden><div class="section-heading"><div><h2>Výsledek stažení</h2><p id="dataSummary"></p></div><span class="save-state" id="saveState"></span></div>
<div class="decoded-panel" id="decodedPanel">
<div class="decoded-heading"><h3>Informace o záznamu</h3><span class="record-type" id="recordType"></span></div>
<div class="decoded-grid">
<div class="decoded-item"><span>Místní datum a čas záznamu</span><strong id="recordLocalTime">—</strong></div>
<div class="decoded-item"><span>Unix timestamp (UTC)</span><strong id="recordUnixTime">—</strong></div>
<div class="decoded-item"><span>Rozdíl</span><strong id="diff_zona">—</strong></div><br>
</div>
<div class="decoded-grid">
<div class="decoded-item"><span>Stav paměťového bloku</span><strong id="blockState">—</strong></div>
<div class="decoded-item"><span>Index světelného čidla</span><strong id="sensorIndex">—</strong></div>
<div class="decoded-item"><span>Časová zóna</span><strong id="timeZone">—</strong></div>
<div class="decoded-item"><span>Slave adresa v záznamu</span><strong id="recordSlave">—</strong></div>
<div class="decoded-item"><span>Stabilita měření</span><strong id="stability">—</strong></div>
<div class="decoded-item"><span>Příčina / akce</span><strong id="trigger">—</strong></div>
</div>
<p class="decoded-note" id="recordTypeNote"></p>
</div>
<div class="physical-panel" id="physicalPanel">
<div class="decoded-heading"><h3>Fyzikální veličiny</h3></div>
<div class="decoded-grid">
<div class="decoded-item"><span>Jas</span><strong id="brightness">—</strong></div>
<div class="decoded-item"><span>Zesílení světelného čidla</span><strong id="lightGain">—</strong></div>
<div class="decoded-item"><span>Doba měření světla</span><strong id="lightTime">—</strong></div>
<div class="decoded-item"><span>Kanál světla 1 – infra (registr 30012)</span><strong id="lightChannel1">—</strong></div>
<div class="decoded-item"><span>Kanál světla 2 – full (registr 30013)</span><strong id="lightChannel2">—</strong></div>
<div class="decoded-item"><span>Teplota</span><strong id="temperature">—</strong></div>
<div class="decoded-item"><span>Vlhkost</span><strong id="humidity">—</strong></div>
<div class="decoded-item"><span>Absolutní tlak</span><strong id="pressure">—</strong></div>
<div class="decoded-item"><span>Přednastavené stanoviště</span><strong id="station">—</strong></div>
<div class="decoded-item"><span>Zeměpisná šířka</span><strong id="latitude">—</strong></div>
<div class="decoded-item"><span>Zeměpisná délka</span><strong id="longitude">—</strong></div>
<div class="decoded-item"><span>Nadmořská výška</span><strong id="altitude">—</strong></div>
<div class="decoded-item"><span>Náklon</span><strong id="tilt">—</strong></div>
<div class="decoded-item"><span>Azimut</span><strong id="azimuth">—</strong></div>
<div class="decoded-item"><span>Elevace Slunce</span><strong id="sunElevation">—</strong></div>
<div class="decoded-item"><span>Elevace Měsíce</span><strong id="moonElevation">—</strong></div>
<div class="decoded-item"><span>Osvětlení Měsíce</span><strong id="moonIllumination">—</strong></div>
</div>
</div>
<div class="table-wrap"><table><thead><tr><th>Registr</th><th>Hodnota</th><th>Hex</th></tr></thead><tbody id="registerRows"></tbody></table></div></section>
<dialog id="eepromHelp" class="help-dialog"><div class="section-heading"><div><h2>Nápověda – EEPROM</h2><p>Adresy a délky parametrů v interní EEPROM zařízení.</p></div><button type="button" class="quiet small" id="closeHelp">Zavřít</button></div><div class="table-wrap"><table><thead><tr><th>Název</th><th>Adresa</th><th>Velikost</th><th>Popis</th></tr></thead><tbody id="helpRows"></tbody></table></div></dialog>
<footer>Soukromý Modbus terminál · ve spolupráci s ChatGPT (OpenAI)</footer></main></body></html>
