<?php

/**
 * Jednorazove ziskani pristupoveho tokenu pCloud.
 */

// Docasne heslo pro spusteni autorizace.
$jednorazoveHeslo = '111111111111111111111111111111111';

// Autorizacni kod z pCloud.
$kod = 'XXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX';

function autorizujPcloud($kod)
{
    $cesta = __DIR__ . '/pcloud_config_novy.php';
    $konfigurace = require $cesta;

    if (!empty($konfigurace['access_token'])) {
        return 'CHYBA: Pristupovy token je jiz ulozen.';
    }

    if ($kod === '') {
        return 'CHYBA: Chybi autorizacni kod.';
    }

    $parametry = array(
        'client_id' => $konfigurace['client_id'],
        'client_secret' => $konfigurace['client_secret'],
        'code' => $kod
    );

    $ch = curl_init(
        $konfigurace['api_url'] . '/oauth2_token'
    );

    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($parametry),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ));

    $odpoved = curl_exec($ch);
    $httpKod = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($odpoved === false || $httpKod !== 200) {
        return 'CHYBA: Komunikace s API selhala.';
    }

    $data = json_decode($odpoved, true);

    if (!is_array($data) || !isset($data['result'])) {
        return 'CHYBA: Neplatna odpoved API.';
    }

    if ($data['result'] !== 0) {
        return 'CHYBA: pCloud result: '
            . (int) $data['result'];
    }

    if (empty($data['access_token'])) {
        return 'CHYBA: Odpoved neobsahuje token.';
    }

    $konfigurace['access_token'] = $data['access_token'];

    $obsah = "<?php\n\nreturn "
        . var_export($konfigurace, true)
        . ";\n";

    if (file_put_contents($cesta, $obsah, LOCK_EX)
        !== strlen($obsah)) {
        return 'CHYBA: Token se nepodarilo ulozit.';
    }

    return 'USPECH: Pristupovy token byl ulozen.';
}