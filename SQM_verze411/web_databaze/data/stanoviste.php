<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/stanoviste_sprava.php';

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


/**
 * Kontrola nedokoncenych prepoctu stanovist.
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

    <title>Správa stanovišť</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>
<div class="obsah-920">

    <h1 class="nadpis1">Správa stanovišť</h1>


<h2 class="nadpis2">Moje stanoviště</h2>
<p>
    <a href="stanoviste_nove.php" class="tlacitko-formulare odkaz-tlacitko">
        Založit nové stanoviště
    </a>
</p>

<?php if (count($stanoviste) === 0): ?>

    <p>Zatím nemáte žádné stanoviště.</p>

<?php else: ?>

    <table class="tabulka-stanovist">
        <thead>
            <tr>
                <th>Skupina</th>
                <th>Název stanoviště</th>
                <th>Popis</th>
                <th>Detail</th>
            </tr>
        </thead>

        <tbody>
            <?php foreach ($stanoviste as $polozka): ?>

                <?php
                    // HTML popis prevedeme na cisty text.
                    $popis = (string) (
                        $polozka['html_popis'] ?? ''
                    );

                    // Zachovame oddeleni blokovych elementu.
                    $popis = preg_replace(
                        '~</?(?:p|div|br|li|h[1-6])\b[^>]*>~i',
                        ' ',
                        $popis
                    );

                    $popis = strip_tags($popis);

                    // Prevedeme HTML entity na znaky.
                    $popis = html_entity_decode(
                        $popis,
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8'
                    );

                    // Sjednotime bile znaky.
                    $popis = preg_replace(
                        '/\s+/u',
                        ' ',
                        $popis
                    );

                    $popis = trim($popis);

                    // Zkratime popis na 100 znaku.
                    if (mb_strlen($popis, 'UTF-8') > 100) {
                        $popis = mb_substr(
                            $popis,
                            0,
                            100,
                            'UTF-8'
                        ) . '…';
                    }
                ?>

                <tr>
                    <td>                  
                        <?php
                          
                          echo (int) $polozka['stanoviste_skupina'];
                        ?>
                    </td>

                    <td>
                        <?php
                          if ($polozka['polomer_m'] == 0)
                            {
                              echo '<font color="red">[OFF]</font> ';
                            }

                            echo htmlspecialchars(
                                $polozka['stanoviste_nazev'],
                                ENT_QUOTES,
                                'UTF-8'
                            );


                        ?>
                    </td>

                    <td class="popis-stanoviste">
                        <?php
                            echo htmlspecialchars(
                                $popis,
                                ENT_QUOTES,
                                'UTF-8'
                            );
                        ?>
                    </td>

                    <td>
                        <a class="tlacitko-formulare odkaz-detail-stanoviste"
                           href="stanoviste_detail.php?skupina=<?php
                               echo (int) $polozka['stanoviste_skupina'];
                           ?>">Detail</a>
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
</body>
</html>
