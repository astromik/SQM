<?php

// Bezpecnostni hlavicky pro zpracovani obnovy hesla.
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_dokonceni.php';



// Povolime pouze pozadavky metodou POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}


// Spustime session.
spustSession();

// Nacteme CSRF token z formulare.
$csrfToken = isset($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : null;

// Overime CSRF token.
if (!overCsrfToken($csrfToken)) {
    http_response_code(400);
    exit(
        'Neplatny pozadavek. ' .
        'Vratte se na formular a zkuste to znovu.'
    );
}


// Nacteme obnovovaci token z formulare.
$token = isset($_POST['token'])
    ? $_POST['token']
    : null;


 // Nacteme nove heslo.
$noveHeslo = isset($_POST['nove_heslo'])
    ? $_POST['nove_heslo']
    : null;

// Nacteme potvrzeni noveho hesla.
$potvrzeniHesla = isset($_POST['potvrzeni_hesla'])
    ? $_POST['potvrzeni_hesla']
    : null;

// Overime datove typy vsech vstupu.
if (
    !is_string($token) ||
    !is_string($noveHeslo) ||
    !is_string($potvrzeniHesla)
) {
    http_response_code(400);
    exit('Neplatne vstupni udaje.');
}

// Overime presnou shodu obou hesel.
if (!hash_equals($noveHeslo, $potvrzeniHesla)) {
    http_response_code(400);
    exit(
        'Zadana hesla se neshoduji. ' .
        'Vratte se na formular a zkuste to znovu.'
    );
}



// Pokusime se dokoncit obnovu hesla.
$vysledek = dokonciObnovuHesla(
    $spojeni,
    $token,
    $noveHeslo
);

// Zkontrolujeme vysledek operace.
if ($vysledek['stav'] === 'completed') {

    // Po uspesne zmene hesla presmerujeme uzivatele
    // na prihlasovaci formular.
    header(
        'Location: index.php?heslo_obnoveno=1',
        true,
        303
    );

    exit;
}


if ($vysledek['stav'] === 'invalid') {
    http_response_code(400);
    exit(
        'Nove heslo nesplnuje pozadovane podminky ' .
        'nebo jsou vstupni udaje neplatne.'
    );
}

if ($vysledek['stav'] === 'expired') {
    http_response_code(400);
    exit(
        'Odkaz pro obnovu hesla je neplatny ' .
        'nebo jeho platnost vyprsela.'
    );
}

// Neocekavany vysledek.
error_log('SQM: Neocekavany vysledek obnovy hesla.');
http_response_code(500);
exit('Pri obnove hesla doslo k chybe.');




