
<?php

$db_host = 'localhost';
$db_name = 'modbus';
$db_user = 'modbus_app';
$db_pass = '*****TAJNE_HESLO*****';

try {
    $pdo = new PDO(
        "mysql:host=$db_host;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {
    error_log('Modbus DB connection error: ' . $e->getMessage());
    http_response_code(500);
    exit('Chyba pøipojení k databázi.');
}
