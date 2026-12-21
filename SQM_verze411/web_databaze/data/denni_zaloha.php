<?php

/**
 * Verejny spoustec automatickeho zalohovani.
 * Pristup je chranen autentizacnim tokenem.
 */

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');

$konfigurace = require __DIR__
    . '/_neverejne/tajne/cron_config.php';

$zadanyToken = $_GET['token'] ?? '';

if (
    !is_string($zadanyToken) ||
    !is_array($konfigurace) ||
    !isset($konfigurace['token']) ||
    !is_string($konfigurace['token']) ||
    $konfigurace['token'] === '' ||
    !hash_equals($konfigurace['token'], $zadanyToken)
) {
    http_response_code(403);
    exit('Forbidden');
}


/**
 * Prevede vysledek modulu na bezpecny text.
 */
function stavModuluZalohy($modul)
{
    if ($modul === null) {

        return 'Nespuštěno';
    }

    if (is_array($modul)) {

        if (($modul['ok'] ?? null) === true) {

            return 'Úspěch';
        }

        if (($modul['ok'] ?? null) === false) {

            return 'Chyba';
        }
    }

    return 'Neznámý stav';
}


/**
 * Odesle souhrnne upozorneni na chybu zalohovani.
 *
 * Pripadne selhani MailGunu zaznamena
 * do systemoveho PHP logu.
 */
function odesliUpozorneniZalohy($vysledek)
{
    try {

        $emailConfig = require __DIR__
            . '/_neverejne/tajne/zaloha_email_config.php';

        if (
            !is_array($emailConfig) ||
            !isset($emailConfig['prijemce']) ||
            !is_string($emailConfig['prijemce']) ||
            filter_var(
                $emailConfig['prijemce'],
                FILTER_VALIDATE_EMAIL
            ) === false
        ) {

            error_log(
                'SQM ZALOHA: Neplatna konfigurace '
                . 'e-mailoveho upozorneni.'
            );

            return false;
        }

        require_once __DIR__
            . '/_neverejne/mailgun.php';


        // Datum a cas upozorneni.

        $datum = new DateTimeImmutable(
            'now',
            new DateTimeZone('Europe/Prague')
        );

        $cas = $datum->format('d.m.Y H:i:s');


        // Bezpecne vyhodnoceni jednotlivych modulu.

        $stavDb = stavModuluZalohy(
            $vysledek['databaze'] ?? null
        );

        $stavCsv = stavModuluZalohy(
            $vysledek['csv'] ?? null
        );

        $stavFoto = stavModuluZalohy(
            $vysledek['stanoviste'] ?? null
        );


        // Identifikator behu.

        $behId = 'Nepřidělen';

        if (
            isset($vysledek['beh_id']) &&
            is_string($vysledek['beh_id']) &&
            preg_match(
                '/\A[0-9a-f]{16}\z/',
                $vysledek['beh_id']
            ) === 1
        ) {

            $behId = $vysledek['beh_id'];
        }


        // Predmet zpravy.

        $predmet =
            'SQM – Chyba automatického zálohování';


        // Textova verze zpravy.

        $text =
            "Při automatickém zálohování systému SQM "
            . "došlo k chybě.\n\n"
            . "Datum a čas: " . $cas . "\n\n"
            . "Databáze: " . $stavDb . "\n"
            . "CSV: " . $stavCsv . "\n"
            . "Fotografie: " . $stavFoto . "\n\n"
            . "Identifikátor běhu: " . $behId . "\n\n"
            . "Podrobné informace naleznete "
            . "v souboru zalohovani.log, "
            . "případně v systémovém PHP logu.\n";


        // HTML verze zpravy.

        $html =
            '<html><body>'
            . '<h2>Chyba automatického zálohování</h2>'

            . '<p>Při automatickém zálohování '
            . 'systému SQM došlo k chybě.</p>'

            . '<p>Datum a čas: '
            . $cas
            . '</p>'

            . '<table cellpadding="6" '
            . 'style="border-collapse:collapse;">'

            . '<tr>'
            . '<td><strong>Databáze</strong></td>'
            . '<td>' . $stavDb . '</td>'
            . '</tr>'

            . '<tr>'
            . '<td><strong>CSV</strong></td>'
            . '<td>' . $stavCsv . '</td>'
            . '</tr>'

            . '<tr>'
            . '<td><strong>Fotografie</strong></td>'
            . '<td>' . $stavFoto . '</td>'
            . '</tr>'

            . '</table>'

            . '<p>Identifikátor běhu: '
            . $behId
            . '</p>'

            . '<p>Podrobné informace naleznete '
            . 'v souboru <strong>zalohovani.log</strong>, '
            . 'případně v systémovém PHP logu.</p>'

            . '</body></html>';


        // Odeslani prostrednictvim MailGunu.

        $odeslano = odesliEmail(
            $emailConfig['prijemce'],
            $predmet,
            $html,
            $text
        );

        if ($odeslano !== true) {

            error_log(
                'SQM ZALOHA: Odeslani chyboveho '
                . 'upozorneni selhalo. Beh ID: '
                . $behId
            );

            return false;
        }

        return true;

    } catch (Throwable $e) {

        error_log(
            'SQM ZALOHA: Vyjimka pri odesilani '
            . 'chyboveho upozorneni: '
            . get_class($e)
            . ', soubor: '
            . basename($e->getFile())
            . ', radek: '
            . $e->getLine()
        );

        return false;
    }
}


// ============================================
// SPUSTENI ZALOHOVANI
// ============================================

try {

    require_once __DIR__
        . '/_neverejne/zaloha.php';

    $vysledek = spustZalohovani();

} catch (Throwable $e) {

    error_log(
        'SQM CRON - neocekavana chyba zalohovani: '
        . get_class($e)
        . ', soubor: '
        . basename($e->getFile())
        . ', radek: '
        . $e->getLine()
    );

    $vysledek = array(

        'ok' => false,
        'databaze' => null,
        'csv' => null,
        'stanoviste' => null

    );
}


// ============================================
// USPESNE ZALOHOVANI
// ============================================

if (($vysledek['ok'] ?? null) === true) {

    http_response_code(200);
    exit;
}


// ============================================
// NEUSPESNE ZALOHOVANI
// ============================================

http_response_code(500);

$upozorneniOdeslano = odesliUpozorneniZalohy(
    $vysledek
);

echo "SQM: Zalohovani nebylo uspesne dokonceno.\n";

if (
    isset($vysledek['beh_id']) &&
    is_string($vysledek['beh_id']) &&
    preg_match(
        '/\A[0-9a-f]{16}\z/',
        $vysledek['beh_id']
    ) === 1
) {

    echo "Beh ID: "
        . $vysledek['beh_id']
        . "\n";
}

if ($upozorneniOdeslano) {

    echo "Chybove upozorneni prijato sluzbou MailGun.\n";

} else {

    echo "Odeslani chyboveho upozorneni selhalo.\n";
}

echo "Podrobnosti jsou v souboru zalohovani.log "
    . "nebo v systemovem PHP logu.\n";

exit;