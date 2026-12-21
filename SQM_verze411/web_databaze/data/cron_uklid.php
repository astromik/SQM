
<?php

/**
 * Verejny spoustec automatickeho uklidu udalosti.
 * Pristup je chranen autentizacnim tokenem.
 */

$konfigurace = require __DIR__
    . '/_neverejne/tajne/cron_config.php';

$zadanyToken = $_GET['token'] ?? '';

if (
    !is_string($zadanyToken) ||
    !is_array($konfigurace) ||
    !isset($konfigurace['token']) ||
    !is_string($konfigurace['token']) ||
    !hash_equals($konfigurace['token'], $zadanyToken)
) {
    http_response_code(403);
    exit('Forbidden');
}


// Spusteni uklidu po uspesnem overeni tokenu.
require __DIR__ . '/_neverejne/uklid_udalosti.php';

// Kontrola novych a upravenych stanovist.
// Pripadne upozorneni se odesle e-mailem.
try {
    require __DIR__
        . '/_neverejne/upozorneni_stanoviste.php';

} catch (Throwable $e) {
    error_log(
        'SQM CRON - spusteni kontroly stanovist: ' .
        $e->getMessage()
    );
}

http_response_code(200);
exit;
