<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/export_gpx_db.php';
require_once __DIR__ . '/_neverejne/export_gpx_xml.php';

// Overeni prihlaseni.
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

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Vychozi rok podle UTC.
$aktualniRok = (int) gmdate('Y');

// Rok muze byt zadan formularem.
$vybranyRok = filter_var(
    $_GET['rok'] ?? $aktualniRok,
    FILTER_VALIDATE_INT,
    array(
        'options' => array(
            'min_range' => 2000,
            'max_range' => 2100
        )
    )
);

if ($vybranyRok === false || $vybranyRok === null) {
    http_response_code(400);
    exit('Neplatny rok.');
}

// Stazeni GPX na vyzadani.
if (isset($_GET['stahnout'])) {

    try {


        $skupiny = nactiSkupinyProGpx(
            $spojeni,
            $userId,
            $vybranyRok
        );

        // Pokud nejsou zadne vhodne skupiny,
        // nebudeme vytvaret prazdny GPX soubor.
        if (empty($skupiny)) {

            header('Content-Type: text/html; charset=UTF-8');

            echo '<!DOCTYPE html>';
            echo '<html lang="cs">';
            echo '<head><meta charset="UTF-8">';
            echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
            echo '<title>GPX export</title>';
            echo '<link rel="stylesheet" href="styl.css?v=' . filemtime(__DIR__ . '/styl.css') . '">';
            echo '</head><body><div class="obsah-920">';
            echo '<h1 class="nadpis1">GPX export</h1>';
            echo '<p>Pro rok ' . (int) $vybranyRok
               . ' nebyly nalezeny žádné měřicí skupiny '
               . 'vhodné pro export.</p>';
            echo '<p><a class="navrat-menu" href="export_gpx.php?rok='
               . (int) $vybranyRok
               . '">Zpět na export</a></p>';
            echo '</div></body></html>';
            exit;
        }

        $gpx = vytvorGpxXml($skupiny);

    } catch (Throwable $e) {

        error_log('SQM GPX export: ' . $e->getMessage());

        http_response_code(500);
        exit('Nepodarilo se vytvorit GPX soubor.');
    }

    $nazevSouboru = 'SQM_skupiny_' . $vybranyRok . '.gpx';

    header('Content-Type: application/gpx+xml; charset=UTF-8');
    header(
        'Content-Disposition: attachment; filename="' .
        $nazevSouboru . '"'
    );
    header('X-Content-Type-Options: nosniff');

    echo $gpx;
    exit;
}

?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Export GPX pro nepřiřazená stanoviště</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>
<div class="obsah-920">

    <h1 class="nadpis1">Export GPX pro nepřiřazená stanoviště</h1>

    <p>
        Stažení GPS souřadnic měřicích skupin,
        které nemají přiřazené stálé pozorovací stanoviště.
    </p>
    <p>
        Každá skupina je v GPX souboru zastoupena jedním bodem.<br>
        Soubor lze následně importovat do Mapy.com.<br>
        V místech s hustším výskytem bodů je pak možné založit nové pozorovací stanoviště.
    </p>

    <form action="export_gpx.php" method="get" class="gpx-formular">
        <div class="gpx-pole">
            <label for="rok">Rok měření:</label>
            <input type="number" id="rok" name="rok"
                   min="2000" max="2100" step="1"
                   value="<?php echo (int) $vybranyRok; ?>" required>
        </div>
        <button type="submit" name="stahnout" value="1"
                class="tlacitko-formulare">Stáhnout GPX</button>
    </form>

    <p><a href="uzivatel.php" class="navrat-menu">Návrat do menu</a></p>

</div>
</body>
</html>
