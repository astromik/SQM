<?php

require_once __DIR__ . '/tajne/db.php';

if (!$spojeni) {
    error_log('SQM: Chyba připojení k databázi.');
    http_response_code(503);
    exit('Služba je dočasně nedostupná. Zkuste to později.');
}

if (!mysqli_set_charset($spojeni, 'utf8mb4')) {
    error_log('SQM: Nepodařilo se nastavit kódování databázového spojení.');
    http_response_code(503);
    exit('Služba je dočasně nedostupná. Zkuste to později.');
}

