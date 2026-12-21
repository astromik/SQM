<?php

return array(

    // Pracovni adresar pro docasne soubory.
    'docasny_adresar' => __DIR__ . '/zalohy_docasne',

    // Zdrojove adresare zalohovanych souboru.
    'csv_adresar' => __DIR__ . '/../uploads/csv',
    'stanoviste_adresar' => __DIR__ . '/../uploads/stanoviste',

    // Identifikatory slozek na pCloudu.
    'pcloud_databaze_id' => 34028635348,

    'pcloud_csv_id' => 34028635435,

    'pcloud_stanoviste_id' => 34028635513,
    'pcloud_stanoviste_aktualni_id' => 34041440350,
    'pcloud_stanoviste_historie_id' => 34041442612,

    // Nastaveni uchovavani databazovych zaloh.
    'databaze_pocet_dni' => 30,
    'databaze_mesicni_zalohy' => true,

    // Casove pasmo pro nazvy zaloh a protokolovani.
    'casove_pasmo' => 'Europe/Prague',

    // Protokol zalohovani.
    'log_soubor' => __DIR__ . '/zalohovani.log',
    // Soubor pro ochranu pred soubeznym spustenim.
    'lock_soubor' => __DIR__ . '/zalohovani.lock'

);
