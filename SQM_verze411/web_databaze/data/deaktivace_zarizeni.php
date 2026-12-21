<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/sprava_zarizeni.php';

// Prijimame pouze pozadavky POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Nepovolena metoda pozadavku.');
}

// Overime prihlasenou session.
$sessionVyprsela = false;

$userId = overPrihlasenouSession(
    $spojeni,
    $sessionVyprsela
);

if ($userId === null) {
    $cil = 'index.php';

    if ($sessionVyprsela) {
        $cil .= '?stav=expired';
    }

    header('Location: ' . $cil, true, 303);
    exit;
}

// Overime CSRF token.
$csrfToken = isset($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : null;

if (!overCsrfToken($csrfToken)) {
    http_response_code(403);
    exit('Neplatny bezpecnostni token formulare.');
}

// Nacteme SQM ID.
$sqmId = isset($_POST['sqm_id'])
    ? $_POST['sqm_id']
    : null;

try {
    $vysledek = deaktivujZarizeniUzivatele(
        $spojeni,
        $userId,
        $sqmId
    );

    $povoleneStavy = array(
        'deactivated',
        'invalid',
        'not_found',
        'already_inactive'
    );

    $stav = isset($vysledek['status'])
        ? $vysledek['status']
        : 'error';

    if (!in_array($stav, $povoleneStavy, true)) {
        $stav = 'error';
    }

} catch (Throwable $e) {
    error_log(
        'SQM deaktivace zarizeni: ' . $e->getMessage()
    );

    $stav = 'error';
}

// Vysledek predame pomoci session.
$_SESSION['deaktivace_zarizeni_stav'] = $stav;


 // Navrat na stranku spravy zarizeni.
header('Location: zarizeni.php', true, 303);
exit;


