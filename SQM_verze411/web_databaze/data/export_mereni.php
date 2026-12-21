<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/export_csv.php';

// Overeni prihlaseneho uzivatele.
$sessionVyprsela = false;

$userId = overPrihlasenouSession(
    $spojeni,
    $sessionVyprsela
);

if ($userId === null) {
    $cil = 'index.php';

    if ($sessionVyprsela) {
        $cil .= '?stav=expired';
    }

    header('Location: ' . $cil, true, 303);
    exit;
}



 // Overeni administratorskeho opravneni.
$stmt = $spojeni->prepare(
    'SELECT prava
     FROM SQM_uzivatele
     WHERE USER_id = ?'
);

if ($stmt === false) {
    http_response_code(500);
    exit('Nepodarilo se overit opravneni.');
}

$stmt->bind_param('i', $userId);

if (!$stmt->execute()) {
    $stmt->close();
    http_response_code(500);
    exit('Nepodarilo se overit opravneni.');
}

$pravaUzivatele = null;

$stmt->bind_result($pravaUzivatele);
$nalezen = $stmt->fetch();
$stmt->close();

// Pristup je povolen spravci i beznemu uzivateli.
if (
    $nalezen !== true ||
    !in_array((int)$pravaUzivatele, array(1, 2), true)
) {
    http_response_code(403);
    exit('Pristup odepren.');
}

// Omezeni exportu podle vlastnika zarizeni.
// Spravce nema omezeni, bezny uzivatel ano.
$userIdOmezeni = ((int)$pravaUzivatele === 1)
    ? (int)$userId
    : null;




 // Overeni dostupnosti podpory ZIP.
if (!class_exists('ZipArchive')) {
    http_response_code(500);
    exit('Na serveru neni dostupna podpora ZIP.');
}


 // Zpracovani odeslaneho formulare.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Overeni CSRF tokenu.
    $csrfTokenPost = isset($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;

    if (!overCsrfToken($csrfTokenPost)) {
        http_response_code(403);
        exit('Neplatny bezpecnostni token formulare.');
    }



    // Rozliseni pozadovane operace.
    $akce = isset($_POST['akce']) && is_string($_POST['akce'])
        ? $_POST['akce']
        : '';

    if ($akce !== 'pripravit' && $akce !== 'stahnout') {
        http_response_code(400);
        exit('Neplatna operace exportu.');
    }




    // Nacteni dat z formulare.
    $datumOd = isset($_POST['datum_od'])
        && is_string($_POST['datum_od'])
        ? $_POST['datum_od']
        : '';

    $datumDo = isset($_POST['datum_do'])
        && is_string($_POST['datum_do'])
        ? $_POST['datum_do']
        : '';

    // Overeni platneho datumu ve formatu YYYY-MM-DD.
    $overDatum = function ($hodnota) {
        $datum = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $hodnota,
            new DateTimeZone('UTC')
        );

        return $datum !== false
            && $datum->format('Y-m-d') === $hodnota;
    };

    if (!$overDatum($datumOd) || !$overDatum($datumDo)) {
        http_response_code(400);
        exit('Neplatne datum.');
    }

    // Koncove datum muze byt shodne s pocatecnim.
    if ($datumDo < $datumOd) {
        http_response_code(400);
        exit('Koncove datum nesmi predchazet pocatecnimu.');
    }


    // Vypocet casovych hranic exportu v UTC.
    $zonaUtc = new DateTimeZone('UTC');

    $zacatek = new DateTimeImmutable(
        $datumOd . ' 12:00:00',
        $zonaUtc
    );

    $konec = new DateTimeImmutable(
        $datumDo . ' 12:00:00',
        $zonaUtc
    );

    // Konec obdobi je v poledne nasledujiciho dne.
    $konec = $konec->modify('+1 day');

    // Unixove casove znacky pro databazovy dotaz.
    $casOd = $zacatek->getTimestamp();
    $casDo = $konec->getTimestamp();



    // Volba desetinneho oddelovace v CSV.
    $desetinnaCarka = false;

    if (isset($_POST['desetinna_carka'])) {
        if ($_POST['desetinna_carka'] !== '1') {
            http_response_code(400);
            exit('Neplatna volba desetinneho oddelovace.');
        }

        $desetinnaCarka = true;
    }



    // Zjisteni poctu mereni ve vybranem obdobi.
    if ($userIdOmezeni === null) {

        // Spravce: vsechna zarizeni.
        $stmt = $spojeni->prepare(
            'SELECT COUNT(*)
             FROM SQM_data
             WHERE sek_1970 >= ?
               AND sek_1970 < ?'
        );

    } else {

        // Bezny uzivatel: pouze jeho zarizeni.
        $stmt = $spojeni->prepare(
            'SELECT COUNT(*)
             FROM SQM_data AS d
             INNER JOIN SQM_zarizeni AS z
                 ON d.SQM_id = z.SQM_id
             WHERE d.sek_1970 >= ?
               AND d.sek_1970 < ?
               AND z.USER_id = ?'
        );
    }

    if ($stmt === false) {
        http_response_code(500);
        exit('Nepodarilo se pripravit databazovy dotaz.');
    }

    if ($userIdOmezeni === null) {

        $vazano = $stmt->bind_param(
            'ii',
            $casOd,
            $casDo
        );

    } else {

        $vazano = $stmt->bind_param(
            'iii',
            $casOd,
            $casDo,
            $userIdOmezeni
        );
    }

    if (!$vazano) {
        $stmt->close();
        http_response_code(500);
        exit('Nepodarilo se predat parametry dotazu.');
    }

    if (!$stmt->execute()) {
        $stmt->close();
        http_response_code(500);
        exit('Nepodarilo se zjistit pocet mereni.');
    }

    $pocetMereni = 0;
    $stmt->bind_result($pocetMereni);
    $stmt->fetch();
    $stmt->close();

    // Vytvoreni ZIP archivu na zadost administratora.
    if ($akce === 'stahnout') {

        try {
              $vysledekExportu = pripravZipExportMereni(
                  $spojeni,
                  $casOd,
                  $casDo,
                  $desetinnaCarka,
                  $userIdOmezeni
              );
            $cestaZip = $vysledekExportu['cesta_zip'];

            // Zatim pouze overime vytvoreni archivu.
            if (!is_file($cestaZip)) {
                throw new RuntimeException(
                    'ZIP archiv nebyl vytvoren.'
                );
            }

            // Priprava nazvu stahovaneho archivu.
            $nazevZip = 'sqm_export_'
                . $datumOd . '_'
                . $datumDo . '.zip';

            // Odeslani ZIP archivu do prohlizece.
            try {
                if (headers_sent()) {
                    throw new RuntimeException(
                        'HTTP hlavicky jiz byly odeslany.'
                    );
                }

                $velikostZip = filesize($cestaZip);

                if ($velikostZip === false) {
                    throw new RuntimeException(
                        'Nepodarilo se zjistit velikost ZIP.'
                    );
                }

                header('Content-Type: application/zip');
                header(
                    'Content-Disposition: attachment; filename="'
                    . $nazevZip . '"'
                );
                header('Content-Length: ' . $velikostZip);
                header('Cache-Control: no-store');

                $odeslano = readfile($cestaZip);

                if ($odeslano === false ||
                    $odeslano !== $velikostZip) {
                    error_log(
                        'SQM: ZIP archiv nebyl kompletne odeslan.'
                    );
                }

            } finally {
                // Uklid docasneho archivu.
                odstranDocasnyZipSoubor($cestaZip);
            }

            exit;



        } catch (Throwable $e) {

            error_log(
                'SQM: Chyba pri vytvareni exportu: '
                . $e->getMessage()
            );

            http_response_code(500);
            exit('Nepodarilo se vytvorit export.');
        }
    }


}



// Priprava CSRF tokenu pro formular.
$csrfToken = ziskejCsrfToken();
?>




<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $userIdOmezeni === null
        ? 'Administrace – export měření'
        : 'Export měření'; ?></title>

    <link rel="stylesheet"
          href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>

<div class="obsah-920">

      <h1 class="nadpis1">
        <?php echo $userIdOmezeni === null
            ? 'Administrace – export měření'
            : 'Export měření'; ?>
    </h1>

    <p>Vyberte období, za které chcete exportovat naměřená data.</p>

    <form method="post" action="export_mereni.php">
        <input type="hidden" name="csrf_token"
               value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

        <div class="export-datumy">
            <div class="export-pole">
                <label for="datum_od">Datum od:</label>
                <input type="date" id="datum_od" name="datum_od"
                       value="<?php echo htmlspecialchars($datumOd ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                       required>
            </div>
            <div class="export-pole">
                <label for="datum_do">Datum do:</label>
                <input type="date" id="datum_do" name="datum_do"
                       value="<?php echo htmlspecialchars($datumDo ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                       required>
            </div>
        </div>

        <p>
            Výběr zahrnuje měření od 12:00 UTC počátečního dne
            do 12:00 UTC dne následujícího po koncovém datu.
        </p>

        <p>
            <label>
                <input type="checkbox" name="desetinna_carka" value="1"
                    <?php if (!empty($desetinnaCarka)) echo 'checked'; ?>>
                Jako desetinný oddělovač použít čárku
            </label>
        </p>

        <div class="export-potvrzeni">
            <button type="submit" name="akce" value="pripravit"
                    class="tlacitko-formulare">Připravit export</button>
        </div>
    </form>

    <?php if (isset($zacatek, $konec)): ?>
        <h2 class="nadpis2">Vybrané období exportu</h2>

        <p>
            Od: <strong><?php echo $zacatek->format('d.m.Y H:i'); ?> UTC</strong>
        </p>
        <p>
            Do: <strong><?php echo $konec->format('d.m.Y H:i'); ?> UTC</strong>
            (tento okamžik již není zahrnut)
        </p>
        <p>
            Počet nalezených měření:
            <strong><?php echo number_format($pocetMereni, 0, ',', ' '); ?></strong>
        </p>

        <form method="post" action="export_mereni.php">
            <input type="hidden" name="csrf_token"
                   value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="datum_od"
                   value="<?php echo htmlspecialchars($datumOd, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="datum_do"
                   value="<?php echo htmlspecialchars($datumDo, ENT_QUOTES, 'UTF-8'); ?>">

            <?php if ($desetinnaCarka): ?>
                <input type="hidden" name="desetinna_carka" value="1">
            <?php endif; ?>

            <div class="export-potvrzeni">
                <button type="submit" name="akce" value="stahnout"
                        class="tlacitko-formulare">Stáhnout ZIP</button>
            </div>
        </form>
    <?php endif; ?>

    <p>
        <a href="uzivatel.php" class="navrat-menu">Návrat do menu</a>
    </p>

</div>

</body>
</html>

