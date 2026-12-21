<?php

/**
 * Zasifruje soubor pomoci Sodium secretstream.
 *
 * Format souboru: SQMENC1
 * Velikost datoveho bloku: 1 MiB
 * Sifrovaci klic: 32 bajtu v binarni podobe
 *
 * Vraci pole:
 *   ok = true  pri uspechu
 *   ok = false pri chybe
 */
function zasifrujSoubor($vstup, $vystup, $klic)
{
    // Kontrola vstupnich parametru.
    if (
        !is_string($vstup) ||
        !is_string($vystup) ||
        $vstup === '' ||
        $vystup === ''
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatne cesty k souborum.'
        );
    }

    if (
        !is_string($klic) ||
        strlen($klic) !==
            SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny sifrovaci klic.'
        );
    }

    if (!is_file($vstup) || !is_readable($vstup)) {
        return array(
            'ok' => false,
            'error' => 'Vstupni soubor nelze cist.'
        );
    }

    // Otevreni vstupniho souboru.
    $in = @fopen($vstup, 'rb');

    if ($in === false) {
        return array(
            'ok' => false,
            'error' => 'Vstupni soubor nelze otevrit.'
        );
    }

    // Vytvoreni vystupu bez moznosti prepsani.
    $out = @fopen($vystup, 'xb');

    if ($out === false) {
        fclose($in);

        return array(
            'ok' => false,
            'error' => 'Vystupni soubor nelze vytvorit.'
        );
    }

    $uspech = false;
    $velikostBloku = 1048576;

    try {
        if (!chmod($vystup, 0600)) {
            throw new RuntimeException(
                'Nelze nastavit prava vystupniho souboru.'
            );
        }

        // Inicializace sifrovani.
        list($stav, $hlavicka) =
            sodium_crypto_secretstream_xchacha20poly1305_init_push(
                $klic
            );

        // Zapis identifikatoru formatu a hlavicky.
        $data = 'SQMENC1' . $hlavicka;

        if (fwrite($out, $data) !== strlen($data)) {
            throw new RuntimeException(
                'Chyba zapisu hlavicky.'
            );
        }

        // Postupne cteni a sifrovani dat.
        while (true) {

            $blok = '';

            // Nacteni celeho bloku nebo konce souboru.
            while (
                strlen($blok) < $velikostBloku &&
                !feof($in)
            ) {
                $cast = fread(
                    $in,
                    $velikostBloku - strlen($blok)
                );

                if (
                    $cast === false ||
                    ($cast === '' && !feof($in))
                ) {
                    throw new RuntimeException(
                        'Chyba cteni vstupniho souboru.'
                    );
                }

                $blok .= $cast;
            }

            // Neuplny blok je vzdy posledni.
            $posledni = strlen($blok) < $velikostBloku;

            $tag = $posledni
                ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;

            // Zasifrovani bloku.
            $zasifrovano =
                sodium_crypto_secretstream_xchacha20poly1305_push(
                    $stav,
                    $blok,
                    '',
                    $tag
                );

            // Zapis zasifrovaneho bloku.
            if (
                fwrite($out, $zasifrovano) !==
                strlen($zasifrovano)
            ) {
                throw new RuntimeException(
                    'Chyba zapisu zasifrovaneho bloku.'
                );
            }

            if ($posledni) {
                break;
            }
        }

        if (!fflush($out)) {
            throw new RuntimeException(
                'Chyba dokonceni zapisu.'
            );
        }

        $uzavreno = fclose($out);
        $out = null;

        if (!$uzavreno) {
            throw new RuntimeException(
                'Chyba uzavreni vystupniho souboru.'
            );
        }

        $uspech = true;

        return array(
            'ok' => true
        );

    } catch (Throwable $e) {

        return array(
            'ok' => false,
            'error' => $e->getMessage()
        );

    } finally {

        fclose($in);

        if (is_resource($out)) {
            fclose($out);
        }

        if (isset($stav)) {
            sodium_memzero($stav);
        }

        // Pri chybe odstraneni neuplneho vystupu.
        if (!$uspech) {
            if (!@unlink($vystup)) {
                error_log(
                    'SQM: Nelze odstranit neuplny sifrovany soubor.'
                );
            }
        }
    }
}


/**
 * Desifruje soubor ve formatu SQMENC1.
 *
 * Velikost datoveho bloku: 1 MiB
 * Sifrovaci klic: 32 bajtu v binarni podobe
 *
 * Vraci pole:
 *   ok = true  pri uspechu
 *   ok = false pri chybe
 */
function desifrujSoubor($vstup, $vystup, $klic)
{
    // Kontrola vstupnich parametru.
    if (
        !is_string($vstup) ||
        !is_string($vystup) ||
        $vstup === '' ||
        $vystup === ''
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatne cesty k souborum.'
        );
    }

    if (
        !is_string($klic) ||
        strlen($klic) !==
            SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny sifrovaci klic.'
        );
    }

    if (!is_file($vstup) || !is_readable($vstup)) {
        return array(
            'ok' => false,
            'error' => 'Vstupni soubor nelze cist.'
        );
    }

    $in = @fopen($vstup, 'rb');

    if ($in === false) {
        return array(
            'ok' => false,
            'error' => 'Vstupni soubor nelze otevrit.'
        );
    }

    $out = null;
    $vystupVytvoren = false;
    $uspech = false;

    $velikostBloku = 1048576;

    $rezie =
        SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;

    $velikostSifrovanehoBloku =
        $velikostBloku + $rezie;

    try {

        // Kontrola identifikatoru formatu.
        $identifikator = fread($in, 7);

        if ($identifikator !== 'SQMENC1') {
            throw new RuntimeException(
                'Neznamy format sifrovaneho souboru.'
            );
        }

        // Nacteni hlavicky Sodium.
        $delkaHlavicky =
            SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;

        $hlavicka = fread($in, $delkaHlavicky);

        if (
            $hlavicka === false ||
            strlen($hlavicka) !== $delkaHlavicky
        ) {
            throw new RuntimeException(
                'Neuplna hlavicka sifrovaneho souboru.'
            );
        }

        // Inicializace desifrovani.
        $stav =
            sodium_crypto_secretstream_xchacha20poly1305_init_pull(
                $hlavicka,
                $klic
            );

        // Vytvoreni vystupu bez moznosti prepsani.
        $out = @fopen($vystup, 'xb');

        if ($out === false) {
            throw new RuntimeException(
                'Vystupni soubor nelze vytvorit.'
            );
        }

        $vystupVytvoren = true;

        if (!chmod($vystup, 0600)) {
            throw new RuntimeException(
                'Nelze nastavit prava vystupniho souboru.'
            );
        }

        $nalezenKonec = false;

        // Postupne cteni a desifrovani bloku.
        while (true) {

            $blok = '';

            while (
                strlen($blok) < $velikostSifrovanehoBloku &&
                !feof($in)
            ) {
                $cast = fread(
                    $in,
                    $velikostSifrovanehoBloku - strlen($blok)
                );

                if (
                    $cast === false ||
                    ($cast === '' && !feof($in))
                ) {
                    throw new RuntimeException(
                        'Chyba cteni sifrovaneho souboru.'
                    );
                }

                $blok .= $cast;
            }

            if ($blok === '') {
                break;
            }

            if (strlen($blok) < $rezie) {
                throw new RuntimeException(
                    'Neuplny sifrovany blok.'
                );
            }

            // Desifrovani a overeni integrity bloku.
            $vysledek =
                sodium_crypto_secretstream_xchacha20poly1305_pull(
                    $stav,
                    $blok,
                    ''
                );

            if ($vysledek === false) {
                throw new RuntimeException(
                    'Nespravny klic nebo poskozeny soubor.'
                );
            }

            list($data, $tag) = $vysledek;

            // Kontrola typu a velikosti bloku.
            if (
                $tag ===
                SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
            ) {

                if (strlen($data) >= $velikostBloku) {
                    throw new RuntimeException(
                        'Neplatna velikost zaverecneho bloku.'
                    );
                }

                $nalezenKonec = true;

            } elseif (
                $tag ===
                SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE
            ) {

                if (strlen($data) !== $velikostBloku) {
                    throw new RuntimeException(
                        'Neplatna velikost datoveho bloku.'
                    );
                }

            } else {

                throw new RuntimeException(
                    'Nepovoleny typ sifrovaneho bloku.'
                );
            }

            // Zapis desifrovanych dat.
            if (fwrite($out, $data) !== strlen($data)) {
                throw new RuntimeException(
                    'Chyba zapisu desifrovanych dat.'
                );
            }

            if ($nalezenKonec) {

                // Za zaverecnym blokem nesmi byt dalsi data.
                $kontrola = fread($in, 1);

                if ($kontrola !== '' || !feof($in)) {
                    throw new RuntimeException(
                        'Neocekavana data za koncem souboru.'
                    );
                }

                break;
            }
        }

        if (!$nalezenKonec) {
            throw new RuntimeException(
                'Chybi zaverecny sifrovany blok.'
            );
        }

        if (!fflush($out)) {
            throw new RuntimeException(
                'Chyba dokonceni zapisu.'
            );
        }

        $uzavreno = fclose($out);
        $out = null;

        if (!$uzavreno) {
            throw new RuntimeException(
                'Chyba uzavreni vystupniho souboru.'
            );
        }

        $uspech = true;

        return array(
            'ok' => true
        );

    } catch (Throwable $e) {

        return array(
            'ok' => false,
            'error' => $e->getMessage()
        );

    } finally {

        fclose($in);

        if (is_resource($out)) {
            fclose($out);
        }

        if (isset($stav)) {
            sodium_memzero($stav);
        }

        // Odstraneni neuplneho desifrovaneho souboru.
        if (!$uspech && $vystupVytvoren) {
            if (!@unlink($vystup)) {
                error_log(
                    'SQM: Nelze odstranit neuplny desifrovany soubor.'
                );
            }
        }
    }
}


