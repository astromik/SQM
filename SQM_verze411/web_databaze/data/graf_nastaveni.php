
<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/graf_nastaveni_db.php';

// Overeni prihlaseneho uzivatele.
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

// CSRF token pro formular nastaveni grafu.
$csrfToken = ziskejCsrfToken();



/*
 * Zpracovani formulare nastaveni grafu.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Overeni CSRF tokenu.
    if (!overCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Neplatny bezpecnostni token.');
    }

    // Obnoveni vychoziho nastaveni.
    if (($_POST['akce'] ?? null) === 'vychozi') {

        ulozGrafNastaveni(
            $spojeni,
            $userId,
            null
        );

        header('Location: graf_nastaveni.php', true, 303);
        exit;
    }

    // Sestaveni bitove masky stylu.
    $novyStyl = 0;

    $castiGrafu = array(
        'graf'    => 1,
        'tabulka' => 2,
        'info'    => 4
    );

    foreach ($castiGrafu as $nazev => $bit) {
        $hodnota = $_POST[$nazev] ?? null;

        if ($hodnota !== null && $hodnota !== '1') {
            http_response_code(400);
            exit('Neplatne nastaveni stylu grafu.');
        }

        if ($hodnota === '1') {
            $novyStyl |= $bit;
        }
    }

    // Povolenych osm barevnych parametru.
    $nazvyBarev = array(
        'barva_graf',
        'barva_text',
        'barva_osa',
        'barva_prumer',
        'barva_plus',
        'barva_minus',
        'barva_tab',
        'barva_hlavicka',
        'barva_txt_hlav',
        'barva_podklad'

    );

    // Vysledny retezec pro databazi.
    $noveNastaveni = '&styl=' . $novyStyl;

    foreach ($nazvyBarev as $nazev) {

        $barva = $_POST[$nazev] ?? null;

        if (
            !is_string($barva) ||
            !preg_match('/^#[0-9A-Fa-f]{6}$/', $barva)
        ) {
            http_response_code(400);
            exit('Neplatna hodnota barvy.');
        }

        $noveNastaveni .= '&'
            . $nazev
            . '='
            . strtoupper(substr($barva, 1));
    }

    // Ulozeni nastaveni prihlaseneho uzivatele.
    ulozGrafNastaveni(
        $spojeni,
        $userId,
        $noveNastaveni
    );

    // Presmerovani zabrani opakovanemu POST pri obnoveni stranky.
    header('Location: graf_nastaveni.php', true, 303);
    exit;
}


// Nacteni uzivatelskeho nastaveni.
$grafNastaveni = nactiGrafNastaveni(
    $spojeni,
    $userId
);


/*
 * Vychozi nastaveni vzhledu grafu.
 * Hodnoty odpovidaji vychozimu nastaveni graf.php.
 */
$vychoziBarvy = array(
    'barva_graf'     => '#FF00FF',
    'barva_text'     => '#ffffaa',
    'barva_osa'      => '#808000',
    'barva_prumer'   => '#00FF00',
    'barva_plus'     => '#00FFFF',
    'barva_minus'    => '#FF0000',
    'barva_tab'      => '#A0A0A0',
    'barva_hlavicka' => '#ff9933',
    'barva_txt_hlav' => '#000000',
    'barva_podklad'  => '#000028'
);

// Vychozi styl zobrazuje graf, tabulku i informace.
$styl = 7;

// Zatim pouzijeme vychozi barvy.
$barvy = $vychoziBarvy;

/*
 * Pokud ma uzivatel ulozene vlastni nastaveni,
 * nacteme jednotlive parametry z retezce.
 */
if ($grafNastaveni !== null) {

    parse_str(
        ltrim($grafNastaveni, '&'),
        $parametry
    );

    if (isset($parametry['styl'])) {
        $hodnotaStylu = filter_var(
            $parametry['styl'],
            FILTER_VALIDATE_INT,
            array(
                'options' => array(
                    'min_range' => 0,
                    'max_range' => 7
                )
            )
        );

        if ($hodnotaStylu !== false) {
            $styl = $hodnotaStylu;
        }
    }

    foreach ($vychoziBarvy as $nazev => $vychoziBarva) {

        if (
            isset($parametry[$nazev]) &&
            is_string($parametry[$nazev]) &&
            preg_match(
                '/^[0-9A-Fa-f]{6}$/',
                $parametry[$nazev]
            )
        ) {
            $barvy[$nazev] = '#'
                . strtoupper($parametry[$nazev]);
        }
    }
}


header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">
    <title>Parametry grafických výstupů</title>
<link href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>" rel="stylesheet" type="text/css">
</head>
<body>

<!-- pro zobrazení se bude používat jen střední část obrazovky o šířce 920px. Okraje zůstanou prázdné   -->
<div class="obsah-920">


<P align="center"><span class="nadpis1">Parametry grafických výstupů</span></P>

<p>
    Zde je možné nastavit výchozí barvy a zobrazované části grafů, které budou automaticky přidány k exportovaným odkazům na grafy, tak aby odpovídaly barevnému rozložení vašich webových stránek.
</p>

<p align="center">
<img src="pic/popis_barev.gif" alt="popis jednotlivých barev v grafu" border="1">
</p>

<span class="nadpis2">Zobrazované části grafu</span>

<form action="graf_nastaveni.php" method="post">
    <input
        type="hidden"
        name="csrf_token"
        value="<?php
            echo htmlspecialchars(
                $csrfToken,
                ENT_QUOTES,
                'UTF-8'
            );
        ?>"
    >

<table class="tabulka-voleb">
    <tr>
        <td>
            <label>
                <input type="checkbox" name="graf" value="1"
                    <?php if ($styl & 1) echo 'checked'; ?>>
                Graf měření
            </label>
        </td>
        <td>
            <label>
                <input type="checkbox" name="tabulka" value="1"
                    <?php if ($styl & 2) echo 'checked'; ?>>
                Tabulka hodnot
            </label>
        </td>
        <td>
            <label>
                <input type="checkbox" name="info" value="1"
                    <?php if ($styl & 4) echo 'checked'; ?>>
                Doplňující informace
            </label>
        </td>
    </tr>
</table>

<span class="nadpis2">Barvy grafu</span>
    <table class="tabulka-barev">
        <tr>
            <td>
                <label for="barva_graf">graf</label>
                <input type="color" id="barva_graf"
                       name="barva_graf"
                       value="<?php echo htmlspecialchars($barvy['barva_graf'], ENT_QUOTES, 'UTF-8'); ?>">
            </td>
            <td>
                <label for="barva_prumer">průměry</label>
                <input type="color" id="barva_prumer"
                       name="barva_prumer"
                       value="<?php echo htmlspecialchars($barvy['barva_prumer'], ENT_QUOTES, 'UTF-8'); ?>">
            </td>
            <td>
                <label for="barva_tab">tabulka</label>
                <input type="color" id="barva_tab"
                       name="barva_tab"
                       value="<?php echo htmlspecialchars($barvy['barva_tab'], ENT_QUOTES, 'UTF-8'); ?>">
            </td>

            <td>
                <label for="barva_text">texty</label>
                <input type="color" id="barva_text"
                       name="barva_text"
                       value="<?php echo htmlspecialchars($barvy['barva_text'], ENT_QUOTES, 'UTF-8'); ?>">
            </td>

            <td>
                <label for="barva_plus">kladný rozdíl</label>
                <input type="color" id="barva_plus"
                       name="barva_plus"
                       value="<?php echo htmlspecialchars($barvy['barva_plus'], ENT_QUOTES, 'UTF-8'); ?>">
            </td>
        </tr>
        <tr>
            <td>
                <label for="barva_hlavicka">hlavička</label>
                <input type="color" id="barva_hlavicka"
                       name="barva_hlavicka"
                       value="<?php echo htmlspecialchars($barvy['barva_hlavicka'], ENT_QUOTES, 'UTF-8'); ?>">
            </td>


            <td>
                <label for="barva_osa">osy</label>
                <input type="color" id="barva_osa"
                       name="barva_osa"
                       value="<?php echo htmlspecialchars($barvy['barva_osa'], ENT_QUOTES, 'UTF-8'); ?>">
            </td>

            <td>
                <label for="barva_minus">text hlavičky</label>
                <input type="color" id="barva_txt_hlav"
                       name="barva_txt_hlav"
                       value="<?php echo htmlspecialchars($barvy['barva_txt_hlav'], ENT_QUOTES, 'UTF-8'); ?>">
            </td>

            <td>
                <label for="barva_podklad">podklad</label>
                <input type="color" id="barva_podklad"
                       name="barva_podklad"
                       value="<?php echo htmlspecialchars($barvy['barva_podklad'], ENT_QUOTES, 'UTF-8'); ?>">
            </td>

            <td>
                <label for="barva_minus">záporný rozdíl</label>
                <input type="color" id="barva_minus"
                       name="barva_minus"
                       value="<?php echo htmlspecialchars($barvy['barva_minus'], ENT_QUOTES, 'UTF-8'); ?>">
            </td>
        </tr>
    </table>

<div class="tlacitka-formulare">
    <a href="uzivatel.php" class="navrat-menu">
        Návrat do menu
    </a>

    <button
        type="submit"
        class="tlacitko-formulare tlacitko-ulozit"
    >
        Uložit nastavení
    </button>

    <button
        type="submit"
        name="akce"
        value="vychozi"
        class="tlacitko-formulare tlacitko-vychozi"
        formnovalidate
        onclick="return confirm('Opravdu obnovit výchozí nastavení grafů?');"
    >
        Obnovit výchozí nastavení
    </button>
</div>



</form>


</div>

</body>
</html>
