<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/csv_parser.php';
require_once __DIR__ . '/_neverejne/import_mereni.php';
require_once __DIR__ . '/_neverejne/csv_zaloha.php';


// Overeni prihlaseneho uzivatele.
$sessionVyprsela = false;

$userId = overPrihlasenouSession(
    $spojeni,
    $sessionVyprsela
);

if ($userId === null) {
    http_response_code(403);
    exit('Pro import mereni se musite prihlasit.');
}


// Zobrazeni zpravy po presmerovani.
$zprava = $_SESSION['import_csv_zprava'] ?? null;

// Zpravu ze session ihned odstranime,
// aby se nezobrazovala pri dalsich navstevach.
unset($_SESSION['import_csv_zprava']);


// CSRF token pro budouci formular.
$csrfToken = ziskejCsrfToken();


// Kontrola odeslani formulare.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {


    // Kontrola prekroceni limitu POST pozadavku.
    if (
        empty($_POST) &&
        empty($_FILES) &&
        isset($_SERVER['CONTENT_LENGTH']) &&
        (int) $_SERVER['CONTENT_LENGTH'] > 0
    ) {
        $_SESSION['import_csv_zprava'] =
            'Odeslany soubor je prilis velky.';

        header('Location: import_csv.php', true, 303);
        exit;
    }



    // Overeni ochrany proti CSRF.
    $prijatyToken = $_POST['csrf_token'] ?? null;

    if (!overCsrfToken($prijatyToken)) {
        http_response_code(403);
        exit('Neplatny bezpecnostni token formulare.');
    }


    // Kontrola, zda byl soubor uspesne nahran.
    if (
        !isset($_FILES['csv_soubor']) ||
        !is_array($_FILES['csv_soubor']) ||
        !isset($_FILES['csv_soubor']['error']) ||
        $_FILES['csv_soubor']['error'] !== UPLOAD_ERR_OK
    ) {

        $chybaNahravani = $_FILES['csv_soubor']['error'] ?? null;

        if (
            $chybaNahravani === UPLOAD_ERR_INI_SIZE ||
            $chybaNahravani === UPLOAD_ERR_FORM_SIZE
        ) {
            $zprava = 'Nahrany soubor je prilis velky.';
        } else {
            $zprava = 'Soubor se nepodarilo nahrat.';
        }


    } else {

        // Maximalni povolena velikost souboru: 1 MB.
        $maxVelikost = 1 * 1024 * 1024;

        $velikost = $_FILES['csv_soubor']['size'];

        if (
            !is_int($velikost) ||
            $velikost <= 0 ||
            $velikost > $maxVelikost
        ) {
            $zprava = 'CSV soubor je prazdny nebo prilis velky.';



} else {

    // Kontrola pripony nahraneho souboru.

    $nazevSouboru = $_FILES['csv_soubor']['name'];

    $pripona = '';

    if (is_string($nazevSouboru)) {
        $pripona = strtolower(
            pathinfo($nazevSouboru, PATHINFO_EXTENSION)
        );
    }


    if ($pripona !== 'csv') {
        $zprava = 'Soubor nema povolenou priponu CSV.';


    } else {

        // Overeni docasneho souboru vytvoreneho PHP.
        $docasnySoubor = $_FILES['csv_soubor']['tmp_name'];

        if (
            !is_string($docasnySoubor) ||
            !is_uploaded_file($docasnySoubor)
        ) {
            $zprava = 'Nahrany soubor se nepodarilo overit.';

        } else {

            // Interni archivace puvodniho CSV souboru.
            // Vysledek zalohovani neovlivnuje import mereni.
            try {
                $vysledekZalohy = ulozZalohuCsv($docasnySoubor);

                if ($vysledekZalohy['status'] === 'error') {
                    error_log(
                        'SQM: Zalohovani CSV selhalo. USER_id='
                        . $userId
                    );
                }

            } catch (Throwable $e) {
                error_log(
                    'SQM: Neocekavana chyba zalohovani CSV. USER_id='
                    . $userId
                    . ', chyba='
                    . $e->getMessage()
                );
            }

            // Otevreni docasneho CSV souboru pro cteni.
            $handle = fopen($docasnySoubor, 'rb');

            if ($handle === false) {
                $zprava = 'CSV soubor se nepodarilo otevrit.';
            } else {


                // Nacteni a rozpoznani mereni z CSV.
                $pocetRadku = 0;
                $pocetMereni = 0;
                $zaznamy = array();

                try {
                  try {
                      while (($radek = fgets($handle)) !== false) {

                          $pocetRadku++;

                          // Preskoceni pripadne hlavicky CSV.
                          if (
                              $pocetRadku === 1 &&
                              maCsvHlavicku($radek)
                          ) {
                              continue;
                          }

                          $zaznam = rozparsujRadek($radek);

                          if ($zaznam === null) {
                              continue;
                          }

                          // Pouze mereni urcena k importu.
                          if (!in_array(
                              $zaznam['poznamka'],
                              POVOLENE_POZNAMKY,
                              true
                          )) {
                              continue;
                          }



                          $zaznamy[] = $zaznam;
                          $pocetMereni++;
                      }

                      // Overeni, ze cteni skoncilo na konci souboru.
                      if (!feof($handle)) {
                          throw new RuntimeException(
                              'Pri cteni CSV souboru nastala chyba.'
                          );
                      }



                    } finally {
                        fclose($handle);
                    }



                    if ($pocetMereni === 0) {

                        $zprava = 'CSV soubor neobsahuje zadna mereni urcena k importu.';

                    } else {

                        // Predani rozpoznanych mereni importni funkci.
                        $vysledek = importujMereni(
                            $spojeni,
                            $userId,
                            $zaznamy
                        );

                        // Zobrazeni vysledku importu.


                        $pocetChybPrepoctu = count(
                            $vysledek['chyby_prepoctu']
                        );

                        $zprava = $vysledek['zprava']
                            . ' Vlozeno: ' . $vysledek['vlozeno']
                            . ', duplicity: ' . $vysledek['duplicity'];

                        if ($pocetChybPrepoctu > 0) {

                            $zprava .=
                                ' Upozorneni: Mereni byla ulozena, '
                                . 'ale u nekterych zarizeni se nepodarilo '
                                . 'dokoncit prepocet stanovist.';

                        }


                    }


                } catch (ImportCsvOdmitnutException $e) {

                    $zaznamy = array();

                    $zprava = $e->getMessage();


                } catch (Throwable $e) {

                    // Technicke podrobnosti zapiseme do logu.
                    error_log(
                        'SQM: Chyba pri zpracovani CSV. USER_id='
                        . $userId
                        . ', chyba='
                        . $e->getMessage()
                    );

                    // Rozpracovana mereni nesmime pouzit.
                    $zaznamy = array();

                    $zprava = 'Pri zpracovani CSV souboru nastala chyba.';
                }

            }
        }


    }


}


    }


// Ulozeni vysledne zpravy pro nasledujici GET pozadavek.
$_SESSION['import_csv_zprava'] = $zprava;

// Presmerovani po zpracovani formulare.
header('Location: import_csv.php', true, 303);
exit;


}

?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import měření z CSV</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>
<div class="obsah-920 import-csv-stranka">

    <h1 class="nadpis1">Import měření z CSV</h1>

    <form method="post" enctype="multipart/form-data" id="formularImportu">
        <input type="hidden" name="csrf_token" value="<?php
            echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8');
        ?>">

        <div class="import-csv-pole">
            <label for="csv_soubor">Vyberte CSV soubor s měřeními:</label>
            <input type="file" id="csv_soubor" name="csv_soubor"
                   accept=".csv,text/csv" required>
        </div>

        <p class="import-csv-odeslat">
            <button type="submit" class="tlacitko-formulare">Importovat měření</button>
        </p>
    </form>

    
    <?php if (isset($zprava)): ?>
        <p role="status" class="import-csv-zprava">
            <?php echo htmlspecialchars($zprava, ENT_QUOTES, 'UTF-8'); ?>
        </p>
    <?php endif; ?>

    <script>
    document.getElementById('formularImportu')
        .addEventListener('submit', function () {
            var formular = this;
            var tlacitko = formular.querySelector('button[type="submit"]');

            // Deaktivaci provedeme az po zahajeni odesilani.
            setTimeout(function () {
                tlacitko.disabled = true;
                tlacitko.textContent = 'Probíhá import...';
            }, 0);
        });
    </script>

    <p class="import-csv-zaznamy">
        <a href="mereni.php" class="tlacitko-formulare odkaz-tlacitko">
            Zobrazit importované záznamy
        </a>
    </p>

    <p>
        <a href="uzivatel.php" class="navrat-menu">Návrat do menu</a>
    </p>

</div>
</body>
</html>
