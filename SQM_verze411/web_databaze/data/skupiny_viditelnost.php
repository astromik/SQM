
<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/viditelnost_skupin.php';
require_once __DIR__ . '/_neverejne/graf_nastaveni_db.php';
require_once __DIR__ . '/_neverejne/sprava_zarizeni.php';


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

// CSRF token pro budouci formular.
$csrfToken = ziskejCsrfToken();

// Nacteni uzivatelskeho nastaveni vzhledu grafu.
$grafNastaveni = nactiGrafNastaveni(
    $spojeni,
    $userId
);

// Pri NULL se pouziji vychozi hodnoty graf.php.
$styly_barvy = $grafNastaveni ?? '';


/**
 * Zpracovani pozadavku na zmenu viditelnosti.
 *
 * USER_id pochazi z overene session.
 * Pozadavek musi byt odeslan metodou POST
 * a obsahovat platny CSRF token.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!overCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Neplatny bezpecnostni token.');
    }

    $cisloSkupiny = filter_var(
        $_POST['mereni_skupina'] ?? null,
        FILTER_VALIDATE_INT,
        array(
            'options' => array('min_range' => 1)
        )
    );

    $verejna = $_POST['verejna'] ?? null;

    if (
        $cisloSkupiny === false ||
        !in_array($verejna, array('0', '1'), true)
    ) {
        http_response_code(400);
        exit('Neplatne udaje pro zmenu viditelnosti.');
    }

    $uspech = nastavVerejnostSkupiny(
        $spojeni,
        $userId,
        $cisloSkupiny,
        $verejna === '1'
    );

    if (!$uspech) {
        http_response_code(403);
        exit(
            'Zmena viditelnosti nebyla povolena. '
            . 'Skupina neexistuje nebo nemate opravneni.'
        );
    }

    // Po uspesne zmene presmerujeme na seznam skupin.
    // Tim zabranime opakovanemu odeslani formulare
    // pri obnoveni stranky.
    $rokPresmerovani = filter_var(
        $_POST['rok'] ?? null,
        FILTER_VALIDATE_INT,
        array(
            'options' => array(
                'min_range' => 2000,
                'max_range' => 2100
            )
        )
    );

    if ($rokPresmerovani === false || $rokPresmerovani === null) {
        $rokPresmerovani = (int) gmdate('Y');
    }

    header(
        'Location: skupiny_viditelnost.php?rok=' . $rokPresmerovani,
        true,
        303
    );
    exit;
    }


/**
 * Vyber kalendarniho roku pro zobrazeni skupin.
 *
 * Pokud rok neni zadan, pouzije se aktualni rok.
 * Cas prvniho mereni je v databazi ulozen v UTC.
 */

$aktualniRok = (int) gmdate('Y');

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

if ($vybranyRok === false) {
    http_response_code(400);
    exit('Neplatny rok.');
}


// Nacteme skupiny puvodne importovane uzivatelem
// pouze pro vybrany kalendarni rok.
$skupiny = nactiViditelnostSkupin(
    $spojeni,
    $userId,
    $vybranyRok
);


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
    <title>Zveřejnění grafických výstupů měření</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>
<div class="obsah-920">

<h1 class="nadpis1">Zveřejnění grafických výstupů měření</h1>


<p>
    <strong>Upozornění:</strong>
    Zveřejněním skupiny měření umožníte její prohlížení
    komukoliv, kdo získá příslušný odkaz.
    Veřejný výstup obsahuje naměřené hodnoty, časové údaje
    a případně také dostupné informace o přiřazeném
    měřicím stanovišti, včetně jeho názvu, popisu,
    přesných GPS souřadnic a fotografie.
</p>
<p>
    Příklad zveřejněného grafického výstupu: <a href='pic/priklad_graf.gif' target='_blank'>priklad_graf.gif</a><br>
    Příklad zveřejněného detailu měřící skupiny: <a href='pic/priklad_detailu.gif' target='_blank'>priklad_detailu.gif</a><br>
    Příklad zveřejněného detailu pozorovacího stanoviště: <a href='pic/priklad_stanoviste.gif' target='_blank'>priklad_stanoviste.gif</a><br>
</p>


<p>
    Zveřejnění můžete kdykoliv zrušit.
</p>


<form action="skupiny_viditelnost.php" method="get" class="vyber-roku-skupin">
    <div class="pole-roku-skupin">

    <label for="rok">Rok měření:</label>

    <input
        type="number"
        id="rok"
        name="rok"
        min="2000"
        max="2100"
        step="1"
        value="<?php echo (int) $vybranyRok; ?>"
        required
    >

    </div>
    <button type="submit" class="tlacitko-formulare">Zobrazit</button>

</form>


<?php if (empty($skupiny)): ?>

<p>
    Pro rok <?php echo (int) $vybranyRok; ?>
    nemáte žádné importované měřicí skupiny.
</p>

<?php else: ?>

    <table class="tabulka-skupin">
        <thead>
            <tr>
                <th>Skupina</th>
                <th>SQM ID</th>
                <th>První měření<br>(UTC)</th>
                <th>Počet záznamů</th>
                <th>Stanoviště</th>
                <th>Veřejná</th>
                <th>Zdrojový<br>kód</th>
            </tr>
        </thead>
        <tbody>

        <?php foreach ($skupiny as $skupina): ?>

            <tr>
                <td align='center'>
                    <?php echo (int) $skupina['mereni_skupina']; ?>
                </td>


                <td class="skupiny-identifikator">
                    <?php
                    echo htmlspecialchars(
                        $skupina['SQM_id'],
                        ENT_QUOTES,
                        'UTF-8'
                    );

                    if (
                        $skupina['poznamka'] !== null &&
                        $skupina['poznamka'] !== ''
                    ) {
                      echo '<br>' . htmlspecialchars(
                          $skupina['poznamka'],
                          ENT_QUOTES,
                          'UTF-8'
                      );
                    }
                    ?>
                </td>

                <td align='center'>
                    <?php
                    echo str_replace(
                        ' ',
                        '<br>',
                        htmlspecialchars(
                            $skupina['cas_prvniho_mereni'],
                            ENT_QUOTES,
                            'UTF-8'
                        )
                    );
                    ?>
                </td>

               <td align='center'>
                   <?php
                   echo (int) $skupina['pocet_zaznamu'];
                   ?>
               </td>

               <td align="center">
                   <?php
                   if ($skupina['stanoviste_nazev'] !== null) {

                       echo htmlspecialchars(
                           $skupina['stanoviste_nazev'],
                           ENT_QUOTES,
                           'UTF-8'
                       );

                       if ($skupina['pocet_stanovist'] > 1) {
                           echo '<br><small>+ další stanoviště</small>';
                       }
                   }
                   ?>
               </td>

                <td class="skupiny-stred">

                    <?php if ($skupina['lze_upravit'] === 1): ?>

                        <form action="skupiny_viditelnost.php"
                              method="post">

                            <input type="hidden"
                                   name="rok"
                                   value="<?php echo (int) $vybranyRok; ?>">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?php
                                       echo htmlspecialchars(
                                           $csrfToken,
                                           ENT_QUOTES,
                                           'UTF-8'
                                       );
                                   ?>">

                            <input type="hidden"
                                   name="mereni_skupina"
                                   value="<?php
                                       echo (int) $skupina['mereni_skupina'];
                                   ?>">

                            <input type="hidden"
                                   name="verejna"
                                   value="<?php
                                       echo $skupina['verejna'] === 1
                                           ? '0'
                                           : '1';
                                   ?>">

                            <input
                                type="checkbox"
                                <?php
                                if ($skupina['verejna'] === 1) {
                                    echo 'checked';
                                }
                                ?>
                                onchange="this.form.submit();"
                                aria-label="Veřejná viditelnost skupiny <?php
                                    echo (int) $skupina['mereni_skupina'];
                                ?>"
                            >

                        </form>

                    <?php else: ?>

                        <input
                            type="checkbox"
                            <?php
                            if ($skupina['verejna'] === 1) {
                                echo 'checked';
                            }
                            ?>
                            disabled
                            aria-label="Veřejná viditelnost skupiny <?php
                                echo (int) $skupina['mereni_skupina'];
                            ?>"
                        >

                    <?php endif; ?>

                </td>

                <td align='center'>
                    <?php
                    if ($skupina['verejna'] === 1) {

                        // Nastaveni stylu a barev grafu.

                        // Sestaveni HTML kodu pro vlozeni grafu.
                        $kod = '<object data="https://sqm.astromik.org/data/graf.php?skupina='
                             . (int) $skupina['mereni_skupina']
                             . $styly_barvy
                             . '" type="image/svg+xml"></object>';

                        // Sestaveni HTML kodu pro ukazku grafu.
                        $kod2 = 'https://sqm.astromik.org/data/graf.php?skupina='
                             . (int) $skupina['mereni_skupina']
                             . $styly_barvy;


                        // Tlacitko s kodem ulozenym v datovem atributu a textovy odkaz
                        echo '<button type="button" class="kopirovat-kod tlacitko-formulare" data-kod="'
                             . htmlspecialchars($kod, ENT_QUOTES, 'UTF-8')
                             . '">kopírovat</button><br><a href="' . $kod2 . '" target="_blank">Ukázka</a>';
                    }
                    ?>
                </td>



            </tr>

        <?php endforeach; ?>

        </tbody>
    </table>

<?php endif; ?>


<p>
    <a href="uzivatel.php" class="navrat-menu">Návrat do menu</a>
</p>


</div>

<script>
document.querySelectorAll('.kopirovat-kod').forEach(function(tlacitko) {

    tlacitko.addEventListener('click', function() {

        var kod = this.getAttribute('data-kod');

        navigator.clipboard.writeText(kod).then(function() {
            alert('Kód pro zobrazení grafu byl zkopírován do schránky.');
        }).catch(function() {
            alert('Kopírování se nezdařilo.');
        });

    });

});
</script>


</body>
</html>



