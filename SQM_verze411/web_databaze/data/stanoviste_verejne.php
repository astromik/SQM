
<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';

// Overeni cisla verejne skupiny mereni.
$skupina = filter_input(
    INPUT_GET,
    'skupina',
    FILTER_VALIDATE_INT,
    array(
        'options' => array(
            'min_range' => 1
        )
    )
);

if ($skupina === false || $skupina === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    exit('404 Not Found');
}

// Nacteni stanoviste pouze pro verejnou skupinu.
// Soucasne overime shodu zarizeni, uzivatele
// a aktualniho vlastnictvi zarizeni.

$sql = "
    SELECT
        s.stanoviste_nazev,
        s.geo_lat,
        s.geo_lon,
        s.geo_alt,
        s.fotografie,
        s.html_popis

    FROM SQM_data AS d

    INNER JOIN SQM_povoleni_skupin AS p
        ON p.mereni_skupina = d.mereni_skupina
       AND p.SQM_id = d.SQM_id
       AND p.USER_id = d.USER_id
       AND p.verejna = 1

    INNER JOIN SQM_stanoviste AS s
        ON s.stanoviste_skupina = d.stanoviste_skupina
       AND s.SQM_id = d.SQM_id
       AND s.USER_id = d.USER_id

    WHERE d.mereni_skupina = ?
      AND d.stanoviste_skupina IS NOT NULL

    ORDER BY d.sek_1970 ASC
    LIMIT 1
";


$stmt = $spojeni->prepare($sql);

if ($stmt === false) {
    throw new RuntimeException(
        'Nepodarilo se pripravit dotaz na verejne stanoviste.'
    );
}

$stmt->bind_param('i', $skupina);
$stmt->execute();

$stmt->bind_result(
    $nazev,
    $lat,
    $lon,
    $alt,
    $fotografie,
    $popis
);

$nalezeno = $stmt->fetch();
$stmt->close();

// Neexistujici, neverejne nebo neprirazene stanoviste.
if (!$nalezeno) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    exit('404 Not Found');
}

// Priprava dat pro budouci HTML vystup.
$stanoviste = array(
    'stanoviste_nazev' => $nazev,
    'geo_lat' => $lat,
    'geo_lon' => $lon,
    'geo_alt' => $alt,
    'fotografie' => $fotografie,
    'html_popis' => $popis
);

// Overeni URL fotografie.
require_once __DIR__ . '/_neverejne/stanoviste_sprava.php';

$fotografie = trim(
    (string) ($stanoviste['fotografie'] ?? '')
);

$platnaFotografie = overUrlFotografie($fotografie);

// Zakaz ukladani stranky do cache.
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

?>

<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail stanoviště</title>
    <link rel="stylesheet" href="styl.css?v=<?php
        echo filemtime(__DIR__ . '/styl.css');
    ?>">
</head>
<body>

<div class="obsah-920 detail-stanoviste">

<h1 class="nadpis1">Detail stanoviště</h1>

<table border="0">
<tbody>
    <tr>
        <th scope="row" align="left">
            <strong>Název:</strong>
        </th>
        <td>
            <?php echo htmlspecialchars(
                (string) $stanoviste['stanoviste_nazev'],
                ENT_QUOTES,
                'UTF-8'
            ); ?>
        </td>
        <td rowspan="4" valign="bottom">
            <?php
                $urlMapy = 'https://www.google.com/maps?q='
                    . rawurlencode((string) $stanoviste['geo_lat'])
                    . ','
                    . rawurlencode((string) $stanoviste['geo_lon'])
                    . '&t=k';
            ?>
            <a href="<?php echo htmlspecialchars(
                $urlMapy,
                ENT_QUOTES,
                'UTF-8'
            ); ?>" target="_blank" rel="noopener noreferrer">
                <img
                    src="pic/mapa.svg"
                    width="50"
                    height="50"
                    alt="Zobrazit na mapě"
                >
            </a>
        </td>
    </tr>

    <tr>
        <th scope="row" align="left">
            <strong>Zeměpisná šířka:</strong>
        </th>
        <td>
            <?php echo htmlspecialchars(
                (string) $stanoviste['geo_lat'],
                ENT_QUOTES,
                'UTF-8'
            ); ?>
        </td>
    </tr>

    <tr>
        <th scope="row" align="left">
            <strong>Zeměpisná délka:</strong>
        </th>
        <td>
            <?php echo htmlspecialchars(
                (string) $stanoviste['geo_lon'],
                ENT_QUOTES,
                'UTF-8'
            ); ?>
        </td>
    </tr>

    <tr>
        <th scope="row" align="left">
            <strong>Nadmořská výška:</strong>
        </th>
        <td>
            <?php echo (int) $stanoviste['geo_alt']; ?> m
        </td>
    </tr>
</tbody>
</table>

<hr>

<h2 class="nadpis2">Popis stanoviště</h2>

<?php if (!empty($stanoviste['html_popis'])): ?>

    <div>
        <?php
            // HTML bylo ocisteno pri ukladani stanoviste.
            echo $stanoviste['html_popis'];
        ?>
    </div>

<?php else: ?>

    <p><i>Popis stanoviště není vyplněn.</i></p>

<?php endif; ?>


<?php if ($fotografie !== '' && $platnaFotografie): ?>

    <hr>

    <h2 class="nadpis2">Fotografie stanoviště</h2>

    <?php
        $urlFotografie = $fotografie;

        $urlFotografie .= (
            strpos($urlFotografie, '?') === false
            ? '?'
            : '&'
        ) . 'v=' . time();

        $bezpecnaUrl = htmlspecialchars(
            $urlFotografie,
            ENT_QUOTES,
            'UTF-8'
        );
    ?>

    <p class="obal-fotografie">
        <a
            href="<?php echo $bezpecnaUrl; ?>"
            target="_blank"
            rel="noopener"
        >
            <img
                src="<?php echo $bezpecnaUrl; ?>"
                alt="Fotografie stanoviště"
                class="fotografie-stanoviste"
            >
        </a>
    </p>

<?php endif; ?>

</div>

</body>
</html>
