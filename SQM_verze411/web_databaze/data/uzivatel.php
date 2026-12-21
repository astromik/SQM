<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/stanoviste_sprava.php';
require_once __DIR__ . '/_neverejne/sprava_zarizeni.php';

// Overime prihlaseni uzivatele.

// Overime prihlaseni uzivatele.
$sessionVyprsela = false;

$userId = overPrihlasenouSession(
    $spojeni,
    $sessionVyprsela
);

if ($userId === null) {

    if ($sessionVyprsela) {
        header(
            'Location: index.php?stav=expired',
            true,
            303
        );
    } else {
        header(
            'Location: index.php',
            true,
            303
        );
    }

    exit;
}


$csrfToken = ziskejCsrfToken();


/**
 * Kontrola nedokoncenych prepoc tu stanovist.
 *
 * Pri chybe prepocetu zustane pozadavek
 * v databazi pro dalsi pokus.
 * Chyba nesmi zabranit zobrazeni uzivatelske stranky.
 */
try {
    $pozadavek = nactiPozadavekPrepocetStanovist(
        $spojeni,
        $userId
    );

    if ($pozadavek !== null) {
        zpracujPozadavekPrepocetStanovist(
            $spojeni,
            $userId
        );
    }

} catch (Throwable $e) {
    error_log(
        'SQM: Chyba automatickeho prepocetu stanovist '
        . 'uzivatele ' . $userId . ': '
        . $e->getMessage()
    );
}



// Nacteme stanoviste prihlaseneho uzivatele.
$stanoviste = nactiStanovisteUzivatele(
    $spojeni,
    $userId
);

 // Pocet stanovist zalozenych prihlasenym uzivatelem.
$pocetStanovist = count($stanoviste);


 // Pocet mereni nahranych prihlasenym uzivatelem.
$pocetMereni = 0;

$stmt = $spojeni->prepare(
    'SELECT COUNT(*) FROM SQM_data WHERE USER_id = ?'
);

if ($stmt === false) {
    http_response_code(500);
    exit('Nepodarilo se pripravit statistiku mereni.');
}

$stmt->bind_param('i', $userId);

if (!$stmt->execute()) {
    $stmt->close();
    http_response_code(500);
    exit('Nepodarilo se nacist statistiku mereni.');
}

$stmt->bind_result($pocetMereni);
$stmt->fetch();
$stmt->close();


 // Pocet vsech zarizeni prihlaseneho uzivatele.
$zarizeni = nactiZarizeniUzivatele(
    $spojeni,
    $userId
);

$pocetZarizeni = count($zarizeni);




 // Datum registrace prihlaseneho uzivatele.
$datumRegistrace = null;

$stmt = $spojeni->prepare(
    'SELECT DATE_FORMAT(cas_registrace, "%d.%m.%Y")
     FROM SQM_uzivatele
     WHERE USER_id = ?'
);

if ($stmt === false) {
    http_response_code(500);
    exit('Nepodarilo se pripravit datum registrace.');
}

$stmt->bind_param('i', $userId);

if (!$stmt->execute()) {
    $stmt->close();
    http_response_code(500);
    exit('Nepodarilo se nacist datum registrace.');
}

$stmt->bind_result($datumRegistrace);
$stmt->fetch();
$stmt->close();



 // Opravneni prihlaseneho uzivatele.
$pravaUzivatele = 1;

$stmt = $spojeni->prepare(
    'SELECT prava
     FROM SQM_uzivatele
     WHERE USER_id = ?'
);

if ($stmt === false) {
    http_response_code(500);
    exit('Nepodarilo se nacist opravneni uzivatele.');
}

$stmt->bind_param('i', $userId);

if (!$stmt->execute()) {
    $stmt->close();
    http_response_code(500);
    exit('Nepodarilo se nacist opravneni uzivatele.');
}

$stmt->bind_result($pravaUzivatele);
$stmt->fetch();
$stmt->close();



header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');


?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Uživatelská stránka SQM</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>

<!-- pro zobrazení se bude používat jen střední část obrazovky o šířce 920px. Okraje zůstanou prázdné   -->
<div class="obsah-920">

    <h1 class="nadpis1">Uživatelská stránka SQM</h1>

    <h2 class="nadpis2">Moje statistiky</h2>
    <div class="sqm-statistiky">
        <div>
            <p>Nahraná měření: <strong><?php echo (int)$pocetMereni; ?></strong></p>
            <p>Registrovaná zařízení: <strong><?php echo (int)$pocetZarizeni; ?></strong></p>
        </div>
        <div>
            <p>Založená stanoviště: <strong><?php echo (int)$pocetStanovist; ?></strong></p>
            <p>Datum registrace: <strong><?php echo htmlspecialchars($datumRegistrace ?? '', ENT_QUOTES, 'UTF-8'); ?></strong></p>
        </div>
    </div>
<hr>
    <h2 class="nadpis2">Hlavní menu</h2>
    <nav class="sqm-menu" aria-label="Hlavní menu">
        <a href="import_csv.php"><img src="pic/import_csv.svg" alt="">Import měření z CSV</a>
        <a href="mereni.php"><img src="pic/mereni.svg" alt="">Prohlížení měření</a>
        <a href="skupiny_viditelnost.php"><img src="pic/zverejneni.svg" alt="">Zveřejnění grafických výstupů měření</a>
        <a href="graf_nastaveni.php"><img src="pic/graf_nastaveni.svg" alt="">Parametry grafických výstupů</a>
        <a href="stanoviste.php"><img src="pic/stanoviste.svg" alt="">Správa stanovišť</a>
        <a href="zarizeni.php"><img src="pic/zarizeni.svg" alt="">Správa zařízení</a>
        <a href="export_mereni.php"><img src="pic/export_mereni.svg" alt="">Export měření</a>
        <a href="export_gpx.php"><img src="pic/export_gpx.svg" alt="">Export GPX pro nepřiřazená stanoviště</a>
        <a href="email.php"><img src="pic/email.svg" alt="">Odeslat e-mail administrátorovi</a>
        <a href="moje_udaje.php"><img src="pic/moje_udaje.svg" alt="">Moje údaje (kvůli GDPR)</a>
    </nav>
<hr>
    <form action="odhlaseni.php" method="post" class="sqm-odhlaseni">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
        <button type="submit" class="tlacitko-formulare">Odhlásit se</button>
    </form>
</div>

<br><br><br><br>
<hr>
<p align='right'><small><font color="grey">Vytvořeno za značného přispění ChatGPT Plus (2026)</small></p>


</body>
</html>