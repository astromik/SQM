<?php

/**
 * Odešle HTML e-mail prostřednictvím Mailgun API.
 *
 * Vrací true při přijetí požadavku službou Mailgun,
 * jinak false. Technické podrobnosti zapisuje do logu.
 */
function odesliEmail($prijemce, $predmet, $html, $text = null)
{
    $konfigurace = require __DIR__ . '/tajne/mailgun_config.php';

    if (
        !is_array($konfigurace) ||
        empty($konfigurace['api_key']) ||
        empty($konfigurace['domain']) ||
        empty($konfigurace['from'])
    ) {
        error_log('SQM: Chybí konfigurace pro odesílání e-mailů.');
        return false;
    }

    if (
        !is_string($prijemce) ||
        filter_var($prijemce, FILTER_VALIDATE_EMAIL) === false ||
        !is_string($predmet) ||
        trim($predmet) === '' ||
        !is_string($html) ||
        trim($html) === ''
    ) {
        error_log('SQM: Neplatné vstupní údaje pro odeslání e-mailu.');
        return false;
    }

    $apiUrl = $konfigurace['api_url'] . '/' . $konfigurace['domain'] . '/messages';

    $data = array(
        'from' => $konfigurace['from'],
        'to' => $prijemce,
        'subject' => $predmet,
        'html' => $html
    );

    if ($text !== null) {
        if (!is_string($text) || trim($text) === '') {
            error_log('SQM: Neplatna textova verze e-mailu.');
            return false;
        }

        $data['text'] = $text;
    }

    $ch = curl_init();

    if ($ch === false) {
        error_log('SQM: Nepodařilo se inicializovat cURL.');
        return false;
    }

    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
    curl_setopt(
        $ch,
        CURLOPT_USERPWD,
        'api:' . $konfigurace['api_key']
    );
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

    $odpoved = curl_exec($ch);
    $httpKod = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlChyba = curl_error($ch);

    curl_close($ch);

    if ($odpoved === false) {
        error_log(
            'SQM: Chyba spojení s Mailgun API; HTTP '
            . $httpKod . '; cURL: ' . $curlChyba
        );
        return false;
    }

    if ($httpKod !== 200) {
        error_log(
            'SQM: Mailgun API vrátil HTTP '
            . $httpKod . '.'
        );
        return false;
    }

    return true;
}
