<?php

/**
 * Nahraje existujici lokalni soubor na pCloud.
 *
 * $cesta    - cesta k lokalnimu souboru
 * $folderId - ID cilove slozky na pCloud
 * $nazev    - volitelny nazev souboru na pCloud
 *
 * Vraci asociativni pole s vysledkem operace.
 */
function nahrajSouborNaPcloud(
    $cesta,
    $folderId,
    $nazev = null
) {
    $konfigurace = require __DIR__
        . '/tajne/pcloud_config.php';

    // Kontrola konfigurace.
    if (
        empty($konfigurace['api_url']) ||
        empty($konfigurace['access_token'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Neuplna konfigurace pCloud.'
        );
    }

    // Kontrola lokalniho souboru.
    if (
        !is_string($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta)
    ) {
        return array(
            'ok' => false,
            'error' => 'Lokalni soubor neni dostupny.'
        );
    }

    // Kontrola identifikatoru cilove slozky.
    if (
        (!is_string($folderId) && !is_int($folderId)) ||
        !ctype_digit((string) $folderId)
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatne ID cilove slozky.'
        );
    }

    // Pouziti puvodniho nazvu souboru.
    if ($nazev === null) {
        $nazev = basename($cesta);
    }

    // Kontrola ciloveho nazvu.
    if (
        !is_string($nazev) ||
        trim($nazev) === '' ||
        $nazev === '.' ||
        $nazev === '..' ||
        strpos($nazev, '/') !== false ||
        strpos($nazev, '\\') !== false ||
        preg_match('/[\x00-\x1F\x7F]/', $nazev)
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny nazev souboru.'
        );
    }

    // Parametry pozadavku.
    $parametry = array(
        'folderid' => (string) $folderId,
        'nopartial' => '1',
        'renameifexists' => '1',

        'file' => new CURLFile(
            $cesta,
            'application/octet-stream',
            $nazev
        )
    );

    // Priprava komunikace s pCloud API.
    $ch = curl_init(
        $konfigurace['api_url'] . '/uploadfile'
    );

    if ($ch === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze inicializovat cURL.'
        );
    }

    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $parametry,
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer '
            . $konfigurace['access_token']
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 120
    ));

    $odpoved = curl_exec($ch);
    $httpKod = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlKod = curl_errno($ch);

    curl_close($ch);

    // Kontrola komunikace.
    if ($odpoved === false || $httpKod !== 200) {
        return array(
            'ok' => false,
            'error' => 'Komunikace s pCloud selhala.',
            'http_kod' => $httpKod,
            'curl_kod' => $curlKod
        );
    }

    // Dekodovani odpovedi.
    $data = json_decode(
        $odpoved,
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    if (!is_array($data) || !isset($data['result'])) {
        return array(
            'ok' => false,
            'error' => 'Neplatna odpoved pCloud.'
        );
    }

    // Kontrola vysledku operace.
    if ($data['result'] !== 0) {
        return array(
            'ok' => false,
            'error' => 'pCloud odmitl pozadavek.',
            'pcloud_kod' => $data['result']
        );
    }

    // Kontrola metadat nahraneho souboru.
    if (empty($data['metadata'][0])) {
        return array(
            'ok' => false,
            'error' => 'Chybi metadata souboru.'
        );
    }

    // Uspesne dokonceni operace.
    return array(
        'ok' => true,
        'metadata' => $data['metadata'][0]
    );
}


/**
 * Overi shodu lokalniho souboru se souborem na pCloud.
 *
 * $cesta  - cesta k lokalnimu souboru
 * $fileId - ID souboru na pCloud
 *
 * Vraci asociativni pole s vysledkem kontroly.
 */
function overSouborPcloud($cesta, $fileId)
{
    $konfigurace = require __DIR__
        . '/tajne/pcloud_config.php';

    // Kontrola konfigurace.
    if (
        empty($konfigurace['api_url']) ||
        empty($konfigurace['access_token'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Neuplna konfigurace pCloud.'
        );
    }

    // Kontrola lokalniho souboru.
    if (
        !is_string($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta)
    ) {
        return array(
            'ok' => false,
            'error' => 'Lokalni soubor neni dostupny.'
        );
    }

    // Kontrola identifikatoru souboru.
    if (
        (!is_string($fileId) && !is_int($fileId)) ||
        !ctype_digit((string) $fileId)
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatne ID souboru.'
        );
    }

    // Vypocet lokalniho kontrolniho souctu.
    $lokalniHash = sha1_file($cesta);

    if ($lokalniHash === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze vypocitat lokalni SHA-1.'
        );
    }

    $parametry = array(
        'fileid' => (string) $fileId
    );

    // Ziskani kontrolniho souctu z pCloud.
    $ch = curl_init(
        $konfigurace['api_url'] . '/checksumfile'
    );

    if ($ch === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze inicializovat cURL.'
        );
    }

    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($parametry),
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer '
            . $konfigurace['access_token']
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 120
    ));

    $odpoved = curl_exec($ch);
    $httpKod = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlKod = curl_errno($ch);

    curl_close($ch);

    // Kontrola komunikace.
    if ($odpoved === false || $httpKod !== 200) {
        return array(
            'ok' => false,
            'error' => 'Komunikace s pCloud selhala.',
            'http_kod' => $httpKod,
            'curl_kod' => $curlKod
        );
    }

    $data = json_decode(
        $odpoved,
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    if (!is_array($data) || !isset($data['result'])) {
        return array(
            'ok' => false,
            'error' => 'Neplatna odpoved pCloud.'
        );
    }

    if ($data['result'] !== 0) {
        return array(
            'ok' => false,
            'error' => 'pCloud odmitl pozadavek.',
            'pcloud_kod' => $data['result']
        );
    }

    // Kontrola formatu vzdaleneho SHA-1.
    if (
        !isset($data['sha1']) ||
        !is_string($data['sha1']) ||
        !preg_match('/\A[0-9a-fA-F]{40}\z/', $data['sha1'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny nebo chybejici SHA-1.'
        );
    }

    $vzdalenyHash = strtolower($data['sha1']);

    // Porovnani kontrolnich souctu.
    if ($lokalniHash !== $vzdalenyHash) {
        return array(
            'ok' => false,
            'error' => 'Kontrolni soucty se lisi.',
            'lokalni_sha1' => $lokalniHash,
            'vzdaleny_sha1' => $vzdalenyHash
        );
    }

    return array(
        'ok' => true,
        'sha1' => $lokalniHash
    );
}


/**
 * Nacte obsah slozky na pCloud.
 *
 * $folderId - ID slozky na pCloud
 *
 * Vraci asociativni pole s vysledkem operace.
 */
function nactiSlozkuPcloud($folderId)
{
    $konfigurace = require __DIR__
        . '/tajne/pcloud_config.php';

    // Kontrola konfigurace.
    if (
        empty($konfigurace['api_url']) ||
        empty($konfigurace['access_token'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Neuplna konfigurace pCloud.'
        );
    }

    // Kontrola identifikatoru slozky.
    if (
        (!is_string($folderId) && !is_int($folderId)) ||
        !ctype_digit((string) $folderId)
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatne ID slozky.'
        );
    }

    $parametry = array(
        'folderid' => (string) $folderId,
        'recursive' => '0'
    );

    $ch = curl_init(
        $konfigurace['api_url'] . '/listfolder'
    );

    if ($ch === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze inicializovat cURL.'
        );
    }

    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($parametry),
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer '
            . $konfigurace['access_token']
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ));

    $odpoved = curl_exec($ch);
    $httpKod = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlKod = curl_errno($ch);

    curl_close($ch);

    // Kontrola komunikace.
    if ($odpoved === false || $httpKod !== 200) {
        return array(
            'ok' => false,
            'error' => 'Komunikace s pCloud selhala.',
            'http_kod' => $httpKod,
            'curl_kod' => $curlKod
        );
    }

    $data = json_decode(
        $odpoved,
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    if (!is_array($data) || !isset($data['result'])) {
        return array(
            'ok' => false,
            'error' => 'Neplatna odpoved pCloud.'
        );
    }

    if ($data['result'] !== 0) {
        return array(
            'ok' => false,
            'error' => 'pCloud odmitl pozadavek.',
            'pcloud_kod' => $data['result']
        );
    }

    // Kontrola struktury metadat.
    if (
        !isset($data['metadata']) ||
        !is_array($data['metadata']) ||
        !isset($data['metadata']['contents']) ||
        !is_array($data['metadata']['contents'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Chybi metadata slozky.'
        );
    }

    return array(
        'ok' => true,
        'metadata' => $data['metadata']
    );
}



/**
 * Vytvori podslozku na pCloud.
 *
 * Pokud slozka jiz existuje, vrati jeji metadata.
 *
 * $folderId - ID nadrazene slozky
 * $nazev    - nazev pozadovane podslozky
 */
function vytvorSlozkuPcloud($folderId, $nazev)
{
    $konfigurace = require __DIR__
        . '/tajne/pcloud_config.php';

    // Kontrola konfigurace.
    if (
        empty($konfigurace['api_url']) ||
        empty($konfigurace['access_token'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Neuplna konfigurace pCloud.'
        );
    }

    // Kontrola identifikatoru nadrazene slozky.
    if (
        (!is_string($folderId) && !is_int($folderId)) ||
        !ctype_digit((string) $folderId)
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatne ID slozky.'
        );
    }

    // Kontrola nazvu nove slozky.
    if (
        !is_string($nazev) ||
        trim($nazev) === '' ||
        $nazev === '.' ||
        $nazev === '..' ||
        strpos($nazev, '/') !== false ||
        strpos($nazev, '\\') !== false ||
        preg_match('/[\x00-\x1F\x7F]/', $nazev)
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny nazev slozky.'
        );
    }

    $parametry = array(
        'folderid' => (string) $folderId,
        'name' => $nazev
    );

    $ch = curl_init(
        $konfigurace['api_url']
        . '/createfolderifnotexists'
    );

    if ($ch === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze inicializovat cURL.'
        );
    }

    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($parametry),
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer '
            . $konfigurace['access_token']
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ));

    $odpoved = curl_exec($ch);
    $httpKod = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlKod = curl_errno($ch);

    curl_close($ch);

    // Kontrola komunikace.
    if ($odpoved === false || $httpKod !== 200) {
        return array(
            'ok' => false,
            'error' => 'Komunikace s pCloud selhala.',
            'http_kod' => $httpKod,
            'curl_kod' => $curlKod
        );
    }

    $data = json_decode(
        $odpoved,
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    if (!is_array($data) || !isset($data['result'])) {
        return array(
            'ok' => false,
            'error' => 'Neplatna odpoved pCloud.'
        );
    }

    if ($data['result'] !== 0) {
        return array(
            'ok' => false,
            'error' => 'pCloud odmitl pozadavek.',
            'pcloud_kod' => $data['result']
        );
    }

    // Kontrola metadat slozky.
    if (
        !isset($data['metadata']) ||
        !is_array($data['metadata']) ||
        empty($data['metadata']['isfolder']) ||
        !isset($data['metadata']['folderid'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Chybi metadata slozky.'
        );
    }

    return array(
        'ok' => true,
        'metadata' => $data['metadata']
    );
}


/**
 * Smaze soubor na pCloud podle jeho identifikatoru.
 *
 * $fileId - ID souboru na pCloud
 *
 * Vraci asociativni pole s vysledkem operace.
 */
function smazSouborPcloud($fileId)
{
    $konfigurace = require __DIR__
        . '/tajne/pcloud_config.php';

    // Kontrola konfigurace.
    if (
        empty($konfigurace['api_url']) ||
        empty($konfigurace['access_token'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Neuplna konfigurace pCloud.'
        );
    }

    // Kontrola identifikatoru souboru.
    if (
        (!is_string($fileId) && !is_int($fileId)) ||
        !ctype_digit((string) $fileId) ||
        ltrim((string) $fileId, '0') === ''
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatne ID souboru.'
        );
    }

    $parametry = array(
        'fileid' => (string) $fileId
    );

    $ch = curl_init(
        $konfigurace['api_url'] . '/deletefile'
    );

    if ($ch === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze inicializovat cURL.'
        );
    }

    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($parametry),
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer '
            . $konfigurace['access_token']
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ));

    $odpoved = curl_exec($ch);
    $httpKod = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlKod = curl_errno($ch);

    curl_close($ch);

    // Kontrola komunikace.
    if ($odpoved === false || $httpKod !== 200) {
        return array(
            'ok' => false,
            'error' => 'Komunikace s pCloud selhala.',
            'http_kod' => $httpKod,
            'curl_kod' => $curlKod
        );
    }

    $data = json_decode(
        $odpoved,
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    if (!is_array($data) || !isset($data['result'])) {
        return array(
            'ok' => false,
            'error' => 'Neplatna odpoved pCloud.'
        );
    }

    if ($data['result'] !== 0) {
        return array(
            'ok' => false,
            'error' => 'pCloud odmitl pozadavek.',
            'pcloud_kod' => $data['result']
        );
    }

    return array(
        'ok' => true,
        'fileid' => (string) $fileId
    );
}

/**
 * Prejmenuje soubor na pCloudu v jeho stavajici slozce.
 *
 * Pred prejmenovanim zkontroluje obsazenost noveho nazvu.
 *
 * Pozor: pCloud API neumoznuje atomicky zakazat
 * prepsani existujiciho ciloveho souboru.
 */
function prejmenujSouborPcloud(
    $fileId,
    $folderId,
    $novyNazev
) {
    $konfigurace = require __DIR__
        . '/tajne/pcloud_config.php';

    // Kontrola konfigurace.
    if (
        empty($konfigurace['api_url']) ||
        empty($konfigurace['access_token'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Neuplna konfigurace pCloud.'
        );
    }

    // Kontrola identifikatoru souboru.
    if (
        (!is_string($fileId) && !is_int($fileId)) ||
        !ctype_digit((string) $fileId) ||
        ltrim((string) $fileId, '0') === ''
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatne ID souboru.'
        );
    }

    // Kontrola identifikatoru slozky.
    if (
        (!is_string($folderId) && !is_int($folderId)) ||
        !ctype_digit((string) $folderId)
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatne ID slozky.'
        );
    }

    // Kontrola noveho nazvu souboru.
    if (
        !is_string($novyNazev) ||
        trim($novyNazev) === '' ||
        $novyNazev === '.' ||
        $novyNazev === '..' ||
        strpos($novyNazev, '/') !== false ||
        strpos($novyNazev, '\\') !== false ||
        preg_match('/[\x00-\x1F\x7F]/', $novyNazev)
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny nazev souboru.'
        );
    }

    // Nacteni obsahu slozky.
    $slozka = nactiSlozkuPcloud($folderId);

    if (!$slozka['ok']) {
        return $slozka;
    }

    $zdrojovySoubor = null;
    $obsazenyNazev = false;

    foreach ($slozka['metadata']['contents'] as $polozka) {

        if (
            isset($polozka['isfolder']) &&
            !$polozka['isfolder'] &&
            isset($polozka['fileid']) &&
            (string) $polozka['fileid'] ===
                (string) $fileId
        ) {
            $zdrojovySoubor = $polozka;
            continue;
        }

        if (
            isset($polozka['name']) &&
            strcasecmp(
                $polozka['name'],
                $novyNazev
            ) === 0
        ) {
            $obsazenyNazev = true;
        }
    }

    // Kontrola existence zdrojoveho souboru.
    if ($zdrojovySoubor === null) {
        return array(
            'ok' => false,
            'error' => 'Zdrojovy soubor nebyl nalezen.'
        );
    }

    // Ochrana pred prepsanim existujici polozky.
    if ($obsazenyNazev) {
        return array(
            'ok' => false,
            'error' => 'Novy nazev je jiz obsazen.'
        );
    }

    // Soubor jiz ma pozadovany nazev.
    if ($zdrojovySoubor['name'] === $novyNazev) {
        return array(
            'ok' => true,
            'metadata' => $zdrojovySoubor,
            'prejmenovano' => false
        );
    }

    // Parametry pozadavku.
    $parametry = array(
        'fileid' => (string) $fileId,
        'toname' => $novyNazev
    );

    $ch = curl_init(
        $konfigurace['api_url'] . '/renamefile'
    );

    if ($ch === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze inicializovat cURL.'
        );
    }

    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS =>
            http_build_query($parametry),
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer '
            . $konfigurace['access_token']
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ));

    $odpoved = curl_exec($ch);
    $httpKod = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlKod = curl_errno($ch);

    curl_close($ch);

    // Kontrola komunikace.
    if ($odpoved === false || $httpKod !== 200) {
        return array(
            'ok' => false,
            'error' => 'Komunikace s pCloud selhala.',
            'http_kod' => $httpKod,
            'curl_kod' => $curlKod
        );
    }

    $data = json_decode(
        $odpoved,
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    if (!is_array($data) || !isset($data['result'])) {
        return array(
            'ok' => false,
            'error' => 'Neplatna odpoved pCloud.'
        );
    }

    if ($data['result'] !== 0) {
        return array(
            'ok' => false,
            'error' => 'pCloud odmitl pozadavek.',
            'pcloud_kod' => $data['result']
        );
    }

    // Kontrola vracenych metadat.
    if (
        !isset($data['metadata']) ||
        !is_array($data['metadata'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Chybi metadata souboru.'
        );
    }

    $metadata = $data['metadata'];

    // Detekce neocekavaneho prepsani souboru.
    if (
        isset($metadata['deletedfileid']) ||
        isset($data['deletedfileid'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Doslo k neocekavanemu prepsani souboru.',
            'metadata' => $metadata
        );
    }

    // Kontrola vysledneho souboru.
    if (
        !isset($metadata['fileid']) ||
        (string) $metadata['fileid'] !==
            (string) $fileId ||
        !isset($metadata['name']) ||
        $metadata['name'] !== $novyNazev ||
        !isset($metadata['isfolder']) ||
        $metadata['isfolder'] ||
        !isset($metadata['parentfolderid']) ||
        (string) $metadata['parentfolderid'] !==
            (string) $folderId
    ) {
        return array(
            'ok' => false,
            'error' => 'Neocekavana metadata souboru.'
        );
    }

    return array(
        'ok' => true,
        'metadata' => $metadata,
        'prejmenovano' => true
    );
}


/**
 * Zkopiruje soubor uvnitr uloziste pCloud.
 *
 * Zdrojovy soubor zustane zachovan.
 * Existujici cilovy soubor nebude prepsan.
 *
 * Pri uspechu vraci metadata noveho souboru.
 */
function kopirujSouborPcloud(
    $fileId,
    $folderId,
    $novyNazev
) {
    $konfigurace = require __DIR__
        . '/tajne/pcloud_config.php';

    if (
        !is_array($konfigurace) ||
        empty($konfigurace['api_url']) ||
        empty($konfigurace['access_token'])
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Chybi konfigurace pCloud.'
        );
    }

    // Kontrola ID zdrojoveho souboru.
    if (
        (!is_int($fileId) && !is_string($fileId)) ||
        !preg_match(
            '/\A[1-9][0-9]*\z/',
            (string) $fileId
        )
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Neplatne ID zdrojoveho souboru.'
        );
    }

    // Kontrola ID ciloveho adresare.
    if (
        (!is_int($folderId) && !is_string($folderId)) ||
        !preg_match(
            '/\A(?:0|[1-9][0-9]*)\z/',
            (string) $folderId
        )
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Neplatne ID ciloveho adresare.'
        );
    }

    // Kontrola noveho nazvu.
    if (
        !is_string($novyNazev) ||
        $novyNazev === '' ||
        trim($novyNazev) !== $novyNazev ||
        $novyNazev === '.' ||
        $novyNazev === '..' ||
        strpos($novyNazev, '/') !== false ||
        strpos($novyNazev, '\\') !== false ||
        preg_match(
            '/[\x00-\x1F\x7F]/',
            $novyNazev
        )
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Neplatny nazev ciloveho souboru.'
        );
    }

    // Parametry pCloud API.
    $parametry = array(
        'fileid' => (string) $fileId,
        'tofolderid' => (string) $folderId,
        'toname' => $novyNazev,
        'noover' => 1
    );

    $apiUrl = rtrim(
        $konfigurace['api_url'],
        '/'
    ) . '/copyfile';

    $curl = curl_init($apiUrl);

    if ($curl === false) {

        return array(
            'ok' => false,
            'error' =>
                'Nelze inicializovat cURL.'
        );
    }

    curl_setopt_array(
        $curl,
        array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS =>
                http_build_query($parametry),

            CURLOPT_RETURNTRANSFER => true,

            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,

            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer '
                    . $konfigurace['access_token'],

                'Content-Type: '
                    . 'application/x-www-form-urlencoded'
            )
        )
    );

    $odpoved = curl_exec($curl);

    $curlKod = curl_errno($curl);

    $httpKod = curl_getinfo(
        $curl,
        CURLINFO_HTTP_CODE
    );

    curl_close($curl);

    // Kontrola komunikace.
    if ($odpoved === false || $curlKod !== 0) {

        return array(
            'ok' => false,
            'error' =>
                'Komunikace s pCloud selhala.',
            'curl_kod' => $curlKod
        );
    }

    if ($httpKod !== 200) {

        return array(
            'ok' => false,
            'error' =>
                'Neocekavany HTTP kod pCloud.',
            'http_kod' => $httpKod
        );
    }

    // Zpracovani odpovedi API.
    $data = json_decode(
        $odpoved,
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    if (
        !is_array($data) ||
        !isset($data['result'])
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Neplatna odpoved pCloud.'
        );
    }

    if ($data['result'] !== 0) {

        return array(
            'ok' => false,
            'error' =>
                'Kopirovani souboru na pCloud selhalo.',
            'pcloud_kod' => $data['result']
        );
    }

    // Kontrola metadat noveho souboru.
    if (
        !isset($data['metadata']) ||
        !is_array($data['metadata'])
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Chybi metadata zkopirovaneho souboru.'
        );
    }

    $metadata = $data['metadata'];

    if (
        !isset(
            $metadata['fileid'],
            $metadata['name'],
            $metadata['parentfolderid'],
            $metadata['isfolder'],
            $metadata['size']
        ) ||
        !preg_match(
            '/\A[1-9][0-9]*\z/',
            (string) $metadata['fileid']
        ) ||
        (string) $metadata['fileid'] ===
            (string) $fileId ||
        $metadata['isfolder'] !== false ||
        $metadata['name'] !== $novyNazev ||
        !preg_match(
            '/\A[0-9]+\z/',
            (string) $metadata['size']
        )
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Neocekavana metadata noveho souboru.'
        );
    }

    // ID 0 oznacuje korenovy adresar aplikace.
    // Jeho skutecne ID muze byt odlisne od nuly.
    if (
        (string) $folderId !== '0' &&
        (string) $metadata['parentfolderid'] !==
            (string) $folderId
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Soubor byl vytvoren v jinem adresari.'
        );
    }

    return array(
        'ok' => true,
        'metadata' => $metadata
    );
}


/**
 * Atomicky nahradi existujici soubor na pCloud.
 *
 * Zdroj i cil musi byt ve stejnem adresari.
 * Nahrazovany soubor musi mit ocekavane fileid.
 *
 * Pri uspechu vraci metadata vysledneho souboru.
 */
function nahradSouborPcloud(
    $fileId,
    $folderId,
    $novyNazev,
    $nahrazovaneFileId
) {
    $konfigurace = require __DIR__
        . '/tajne/pcloud_config.php';

    if (
        !is_array($konfigurace) ||
        empty($konfigurace['api_url']) ||
        empty($konfigurace['access_token'])
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Chybi konfigurace pCloud.'
        );
    }

    // Kontrola vsech identifikatoru.
    $identifikatory = array(
        $fileId,
        $folderId,
        $nahrazovaneFileId
    );

    foreach ($identifikatory as $id) {

        if (
            (!is_int($id) && !is_string($id)) ||
            !preg_match(
                '/\A[1-9][0-9]*\z/',
                (string) $id
            )
        ) {
            return array(
                'ok' => false,
                'error' =>
                    'Neplatny identifikator pCloud.'
            );
        }
    }

    if (
        (string) $fileId ===
        (string) $nahrazovaneFileId
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Zdrojovy a cilovy soubor maji stejne ID.'
        );
    }

    // Kontrola ciloveho nazvu.
    if (
        !is_string($novyNazev) ||
        $novyNazev === '' ||
        trim($novyNazev) !== $novyNazev ||
        $novyNazev === '.' ||
        $novyNazev === '..' ||
        strpos($novyNazev, '/') !== false ||
        strpos($novyNazev, '\\') !== false ||
        preg_match(
            '/[\x00-\x1F\x7F]/',
            $novyNazev
        )
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Neplatny nazev ciloveho souboru.'
        );
    }

    // Nacteni obsahu spolecneho adresare.
    $seznam = nactiSlozkuPcloud($folderId);

    if (!$seznam['ok']) {
        return $seznam;
    }

    if (
        !isset(
            $seznam['metadata']['contents'],
            $seznam['metadata']['folderid']
        ) ||
        !is_array(
            $seznam['metadata']['contents']
        ) ||
        (string) $seznam['metadata']['folderid'] !==
            (string) $folderId
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Neplatna metadata adresare.'
        );
    }

    $zdrojovePolozky = array();
    $cilovePolozky = array();

    foreach (
        $seznam['metadata']['contents']
        as $polozka
    ) {

        if (
            !isset($polozka['name']) ||
            !is_string($polozka['name'])
        ) {
            return array(
                'ok' => false,
                'error' =>
                    'Neplatna metadata polozky adresare.'
            );
        }

        // Vyhledani zdrojoveho souboru podle ID.
        if (
            isset($polozka['fileid']) &&
            (string) $polozka['fileid'] ===
                (string) $fileId
        ) {
            $zdrojovePolozky[] = $polozka;
        }

        // Vyhledani ciloveho nazvu.
        if (
            strcasecmp(
                $polozka['name'],
                $novyNazev
            ) === 0
        ) {
            $cilovePolozky[] = $polozka;
        }
    }

    // Zdroj musi byt jednoznacne identifikovan.
    if (
        count($zdrojovePolozky) !== 1 ||
        ($zdrojovePolozky[0]['isfolder'] ?? null)
            !== false
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Zdrojovy soubor nebyl nalezen.'
        );
    }

    // Cil musi byt jednoznacne identifikovan.
    if (count($cilovePolozky) !== 1) {

        return array(
            'ok' => false,
            'error' =>
                'Cilovy soubor nebyl jednoznacne nalezen.'
        );
    }

    $cil = $cilovePolozky[0];

    // Kontrola presneho nazvu, typu a ID cile.
    if (
        ($cil['isfolder'] ?? null) !== false ||
        $cil['name'] !== $novyNazev ||
        !isset($cil['fileid']) ||
        (string) $cil['fileid'] !==
            (string) $nahrazovaneFileId
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Cil neodpovida nahrazovanemu souboru.'
        );
    }

    // Atomicke nahrazeni souboru.
    $parametry = array(
        'fileid' => (string) $fileId,
        'tofolderid' => (string) $folderId,
        'toname' => $novyNazev
    );

    $apiUrl = rtrim(
        $konfigurace['api_url'],
        '/'
    ) . '/renamefile';

    $curl = curl_init($apiUrl);

    if ($curl === false) {

        return array(
            'ok' => false,
            'error' =>
                'Nelze inicializovat cURL.'
        );
    }

    curl_setopt_array(
        $curl,
        array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS =>
                http_build_query($parametry),

            CURLOPT_RETURNTRANSFER => true,

            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,

            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer '
                    . $konfigurace['access_token'],

                'Content-Type: '
                    . 'application/x-www-form-urlencoded'
            )
        )
    );

    $odpoved = curl_exec($curl);

    $curlKod = curl_errno($curl);

    $httpKod = curl_getinfo(
        $curl,
        CURLINFO_HTTP_CODE
    );

    curl_close($curl);

    // Kontrola komunikace.
    if ($odpoved === false || $curlKod !== 0) {

        return array(
            'ok' => false,
            'error' =>
                'Komunikace s pCloud selhala.',
            'curl_kod' => $curlKod
        );
    }

    if ($httpKod !== 200) {

        return array(
            'ok' => false,
            'error' =>
                'Neocekavany HTTP kod pCloud.',
            'http_kod' => $httpKod
        );
    }

    // Zpracovani odpovedi API.
    $data = json_decode(
        $odpoved,
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    if (
        !is_array($data) ||
        !isset($data['result'])
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Neplatna odpoved pCloud.'
        );
    }

    if ($data['result'] !== 0) {

        return array(
            'ok' => false,
            'error' =>
                'Nahrazeni souboru na pCloud selhalo.',
            'pcloud_kod' => $data['result']
        );
    }

    // Kontrola metadat vysledneho souboru.
    if (
        !isset($data['metadata']) ||
        !is_array($data['metadata'])
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Chybi metadata vysledneho souboru.'
        );
    }

    $metadata = $data['metadata'];

    // API musi potvrdit ID nahrazeneho souboru.
    if (
        !isset($metadata['deletedfileid']) ||
        (string) $metadata['deletedfileid'] !==
            (string) $nahrazovaneFileId
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Neocekavane ID nahrazeneho souboru.'
        );
    }

    // Kontrola vysledneho souboru.
    if (
        !isset(
            $metadata['fileid'],
            $metadata['name'],
            $metadata['parentfolderid'],
            $metadata['isfolder'],
            $metadata['size']
        ) ||
        (string) $metadata['fileid'] !==
            (string) $fileId ||
        $metadata['name'] !== $novyNazev ||
        $metadata['isfolder'] !== false ||
        (string) $metadata['parentfolderid'] !==
            (string) $folderId
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Neocekavana metadata vysledneho souboru.'
        );
    }

    return array(
        'ok' => true,
        'metadata' => $metadata,
        'nahrazene_fileid' =>
            $metadata['deletedfileid']
    );
}


