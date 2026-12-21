<?php

require_once __DIR__ . '/csv_parser.php';

/**
 * Ziska SQM_id z posledniho neprázdneho radku CSV.
 *
 * Vraci:
 * - retezec SQM_id pri uspechu
 * - false pri chybe nebo neplatnem SQM_id
 */
function zjistiSqmIdProZalohu($cestaCsv)
{
    if (
        !is_string($cestaCsv) ||
        !is_file($cestaCsv) ||
        !is_readable($cestaCsv)
    ) {
        return false;
    }

    $handle = fopen($cestaCsv, 'rb');

    if ($handle === false) {
        return false;
    }

    $posledniRadek = null;

    try {
        while (($radek = fgets($handle)) !== false) {

            $radek = rtrim($radek, "\r\n");

            if ($radek !== '') {
                $posledniRadek = $radek;
            }
        }

        if (!feof($handle)) {
            return false;
        }

    } finally {
        fclose($handle);
    }

    if ($posledniRadek === null) {
        return false;
    }

    try {
        $zaznam = rozparsujRadek($posledniRadek);
    } catch (Throwable $e) {
        return false;
    }

    $sqmId = $zaznam['SQM_id'] ?? null;

    if (
        !is_string($sqmId) ||
        preg_match('/^0x[0-9a-fA-F]{24}$/', $sqmId) !== 1
    ) {
        return false;
    }

    return $sqmId;
}


/**
 * Ulozi puvodni CSV soubor do zalohovaciho adresare.
 *
 * Vraci:
 * - saved      zaloha byla uspesne vytvorena
 * - invalid    neplatny soubor nebo SQM_id
 * - error      zalohu se nepodarilo vytvorit
 *
 * Existujici soubory se nikdy neprepisuji.
 * Definitivni nazev vznikne az po dokonceni zapisu.
 */
function ulozZalohuCsv($docasnySoubor)
{
    if (
        !is_string($docasnySoubor) ||
        !is_uploaded_file($docasnySoubor)
    ) {
        return array('status' => 'invalid');
    }

    $sqmId = zjistiSqmIdProZalohu($docasnySoubor);

    if ($sqmId === false) {
        return array('status' => 'invalid');
    }

    $adresar = __DIR__ . '/../uploads/csv';

    if (
        !is_dir($adresar) ||
        !is_writable($adresar)
    ) {
        return array('status' => 'error');
    }

    $zaklad = $sqmId . '_' . time();

    $pracovniCesta = null;
    $zdroj = null;
    $cil = null;

    try {

        // Vytvoreni jedinecneho pracovniho nazvu.
        $cestaPart = $adresar
            . '/csv_upload_'
            . bin2hex(random_bytes(16))
            . '.part';

        $cil = @fopen($cestaPart, 'xb');

        if ($cil === false) {
            return array('status' => 'error');
        }

        $pracovniCesta = $cestaPart;

        if (!@chmod($pracovniCesta, 0600)) {
            return array('status' => 'error');
        }


        // Otevreni puvodniho nahraneho souboru.
        $zdroj = @fopen($docasnySoubor, 'rb');

        if ($zdroj === false) {
            return array('status' => 'error');
        }


        // Kopirovani obsahu do pracovniho souboru.
        $pocetBajtu = stream_copy_to_stream(
            $zdroj,
            $cil
        );

        $velikost = filesize($docasnySoubor);

        if (
            $pocetBajtu === false ||
            $velikost === false ||
            $pocetBajtu !== $velikost ||
            !fflush($cil)
        ) {
            return array('status' => 'error');
        }


        // Uzavreni souboru pred vytvorenim
        // definitivniho nazvu.
        fclose($zdroj);
        $zdroj = null;

        $uzavreno = fclose($cil);
        $cil = null;

        if (!$uzavreno) {
            return array('status' => 'error');
        }


        // Kontrola skutecne velikosti kopie.
        clearstatcache(true, $pracovniCesta);

        if (filesize($pracovniCesta) !== $velikost) {
            return array('status' => 'error');
        }


        // Nejvyse 100 ruznych definitivnich nazvu.
        for ($pokus = 0; $pokus < 100; $pokus++) {

            $priponaCisla = ($pokus === 0)
                ? ''
                : '[' . $pokus . ']';

            $nazev = $zaklad
                . $priponaCisla
                . '.csv';

            $cesta = $adresar . '/' . $nazev;


            // Atomicke vytvoreni definitivniho nazvu
            // bez prepsani existujiciho souboru.
            if (@link($pracovniCesta, $cesta)) {

                return array(
                    'status' => 'saved',
                    'filename' => $nazev
                );
            }


            // Existujici nazev - zkusime dalsi.
            clearstatcache(true, $cesta);

            if (
                file_exists($cesta) ||
                is_link($cesta)
            ) {
                continue;
            }


            // Jina chyba pri vytvareni odkazu.
            return array('status' => 'error');
        }

        return array('status' => 'error');

    } catch (Throwable $e) {

        return array('status' => 'error');

    } finally {

        // Uzavreni pripadne otevrenych souboru.
        if (is_resource($zdroj)) {
            fclose($zdroj);
        }

        if (is_resource($cil)) {
            fclose($cil);
        }


        // Odstraneni pracovniho nazvu.
        if ($pracovniCesta !== null) {

            if (!@unlink($pracovniCesta)) {

                error_log(
                    'SQM: Nelze odstranit pracovni CSV soubor: '
                    . basename($pracovniCesta)
                );
            }
        }
    }
}
