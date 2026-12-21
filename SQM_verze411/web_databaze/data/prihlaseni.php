<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_overeni.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';

// Prihlaseni povolime pouze metodou POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

// Prihlasovaci udaje z formulare.
$email = isset($_POST['email']) ? $_POST['email'] : '';
$heslo = isset($_POST['heslo']) ? $_POST['heslo'] : '';

// IP adresu ziskame ze serveru, nikoliv z formulare.
$ipAdresa = isset($_SERVER['REMOTE_ADDR'])
    ? $_SERVER['REMOTE_ADDR']
    : '';



// Odmitneme neplatne typy a prilis dlouhe vstupy.
if (
    !is_string($email) ||
    !is_string($heslo)
) {
    $email = '';
    $heslo = '';
}

// Prilis velke vstupy odmitneme okamzite.
if (
    strlen($email) > 254 ||
    strlen($heslo) > 1024
) {
    http_response_code(400);
    echo 'failed';
    exit;
}





// Overime CSRF token z prihlasovaciho formulare.
$csrfToken = isset($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : '';

try {
    if (!overCsrfToken($csrfToken)) {
        http_response_code(403);
        echo 'failed';
        exit;
    }


    $vysledek = provedPrihlaseni(
        $spojeni,
        $email,
        $heslo,
        $ipAdresa
    );



    if ($vysledek['stav'] === 'success') {
        vytvorPrihlasenouSession(
            $vysledek['USER_id'],
            $vysledek['verze_hesla']
        );

        // Presmerujeme prihlaseneho uzivatele.
        header('Location: uzivatel.php', true, 303);
        exit;
    }




    if ($vysledek['stav'] === 'limited') {
        header(
            'Location: index.php?stav=limited',
            true,
            303
        );
        exit;
    }

    // Neprozrazujeme, zda existuje e-mail,
    // zda je chybne heslo nebo neaktivni ucet.
    header(
        'Location: index.php?stav=failed',
        true,
        303
    );
    exit;


} catch (Throwable $e) {
    error_log(
        'SQM prihlaseni: ' . $e->getMessage()
    );

    http_response_code(500);
    echo 'error';
}
