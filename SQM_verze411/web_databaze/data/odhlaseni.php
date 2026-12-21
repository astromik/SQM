<?php

require_once __DIR__ . '/_neverejne/prihlaseni_session.php';

// Odhlaseni povolime pouze metodou POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

try {
    // Overime CSRF token.
    $csrfToken = isset($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!overCsrfToken($csrfToken)) {
        http_response_code(403);
        exit;
    }

    // Ukoncime prihlasenou session.
    ukonciPrihlasenouSession();

    // Presmerujeme uzivatele na prihlasovaci formular.
    header('Location: index.php', true, 303);
    exit;

} catch (Throwable $e) {
    error_log(
        'SQM odhlaseni: ' . $e->getMessage()
    );

    http_response_code(500);
    echo 'error';
}
