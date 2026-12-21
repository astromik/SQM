<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/email_crypto.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_ip.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_limit.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_uzivatel.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_zarizeni.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_email_limit.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_token.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_ulozeni.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_email.php';
require_once __DIR__ . '/_neverejne/mailgun.php';


// Zpracovavame pouze pozadavky metodou POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

// Spustime session a overime CSRF token.
spustSession();

/**
 * Zobrazi obecne potvrzeni zadosti na strance obnovy hesla.
 * Neprozrazuje existenci uctu ani spravnost zadanych udaju.
 */
function dokoncitZadostObnovyHesla()
{
    $_SESSION['obnova_hesla_potvrzeni'] = true;

    header(
        'Location: zapomenute_heslo.php',
        true,
        303
    );
    exit;
}

$csrfToken = isset($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : null;

if (!overCsrfToken($csrfToken)) {
    http_response_code(400);
    exit('Neplatny pozadavek. Vratte se na formular a zkuste to znovu.');
}

// IP adresu ziskame ze serveru.
$ipAdresa = isset($_SERVER['REMOTE_ADDR'])
    ? $_SERVER['REMOTE_ADDR']
    : '';

// Vytvorime anonymizovany hash IP adresy.
$ipHash = vytvorHashIpObnovyHesla($ipAdresa);

// Zkontrolujeme limit zadosti z dane IP adresy.
$limitPovolen = zkontrolujLimitObnovyHesla(
    $spojeni,
    $ipHash
);

if (!$limitPovolen) {
    http_response_code(429);
    exit(
        'Bylo odeslano prilis mnoho zadosti. ' .
        'Zkuste to prosim pozdeji.'
    );
}

// Nacteme e-mailovou adresu z formulare.
$email = isset($_POST['email'])
    ? $_POST['email']
    : null;

// Nacteme identifikator a registracni klic zarizeni.
$sqmId = isset($_POST['SQM_id'])
    ? $_POST['SQM_id']
    : null;

$regKlic = isset($_POST['reg_key'])
    ? $_POST['reg_key']
    : null;


// Overime a normalizujeme e-mail.
try {
    $normalizovanyEmail = normalizujEmail($email);
} catch (InvalidArgumentException $e) {
    $normalizovanyEmail = false;
}

if ($normalizovanyEmail === false) {
    http_response_code(400);
    exit('Neplatna e-mailova adresa.');
}





// Vyhledame aktivni uzivatelsky ucet podle e-mailu.
$userId = najdiUzivateleProObnovuHesla(
    $spojeni,
    $normalizovanyEmail
);

// Stejnou odpoved zobrazime bez ohledu na to,
// zda uzivatelsky ucet existuje.
if ($userId === null) {
    dokoncitZadostObnovyHesla();
}

// Overime, ze zarizeni patri nalezenemu uzivateli
// a ze zadany registracni klic je spravny.
$zarizeniOvereno = overZarizeniProObnovuHesla(
    $spojeni,
    $userId,
    $sqmId,
    $regKlic
);

if (!$zarizeniOvereno) {
    // Neprozradime, ktery z udaju byl nespravny.
    dokoncitZadostObnovyHesla();

}


$pokusId = zkontrolujEmailLimitObnovyHesla(
    $spojeni,
    $userId
);

if ($pokusId === false) {

    // Neprozradime, ze ucet existuje
    // a ze byl dosazen limit odesilani.
    dokoncitZadostObnovyHesla();

}


 // Vytvorime nahodny obnovovaci token.
$tokenUdaje = vytvorTokenObnovyHesla();

$token = $tokenUdaje['token'];
$tokenHash = $tokenUdaje['token_hash'];


// Do databaze ulozime pouze hash tokenu.
try {
    ulozZadostObnovyHesla(
        $spojeni,
        $userId,
        $tokenHash
    );
} catch (Throwable $e) {

    // Uvolnime limit pro neuspesny pokus.
    try {
        uvolniEmailLimitObnovyHesla(
            $spojeni,
            $userId,
            $pokusId
        );
    } catch (Throwable $chybaLimitu) {
        error_log(
            'SQM: Nepodarilo se uvolnit limit obnovy hesla.'
        );
    }

    error_log(
        'SQM: Nepodarilo se ulozit token obnovy hesla.'
    );

    dokoncitZadostObnovyHesla();

}


// Sestavime HTTPS odkaz pro obnovu hesla.
$odkaz = vytvorOdkazObnovyHesla($token);

// Pripravime obsah e-mailove zpravy.
$emailZprava = pripravEmailObnovyHesla($odkaz);


 // Odesleme e-mail s odkazem pro obnovu hesla.
$odeslano = odesliEmail(
    $normalizovanyEmail,
    $emailZprava['predmet'],
    $emailZprava['html'],
    $emailZprava['text']
);

// Pri neuspesnem odeslani nezobrazujeme
// navstevnikovi technicke podrobnosti.



if (!$odeslano) {

    // Pokusime se odstranit pouze token teto zadosti.
    try {
        odstranNeodeslanyTokenObnovyHesla(
            $spojeni,
            $userId,
            $tokenHash
        );
    } catch (Throwable $e) {
        error_log(
            'SQM: Nepodarilo se odstranit neodeslany token.'
        );
    }

    // Uvolnime limit pouze pro tento konkretni pokus.
    try {
        uvolniEmailLimitObnovyHesla(
            $spojeni,
            $userId,
            $pokusId
        );
    } catch (Throwable $e) {
        error_log(
            'SQM: Nepodarilo se uvolnit emailovy limit.'
        );
    }

    error_log(
        'SQM: Nepodarilo se odeslat e-mail pro obnovu hesla.'
    );
}




// Stejna verejna odpoved bez ohledu na vysledek.
dokoncitZadostObnovyHesla();





