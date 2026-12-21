<?php

/**
 * Overi pravidla pro uzivatelske heslo.
 *
 * Vraci pole chyb.
 * Prazdne pole znamena platne heslo.
 *
 * Heslo se nijak neupravuje.
 */
function validujHeslo($heslo)
{
    $chyby = array();

    if (!is_string($heslo)) {
        $chyby[] = 'Heslo musi byt textovy retezec.';
        return $chyby;
    }

    if (preg_match('//u', $heslo) !== 1) {
        $chyby[] = 'Heslo musi obsahovat platne UTF-8 znaky.';
        return $chyby;
    }

    preg_match_all('/./us', $heslo, $znaky);
    $pocetZnaku = count($znaky[0]);

    if ($pocetZnaku < 8) {
        $chyby[] = 'Heslo musi mit alespon 8 znaku.';
    }

    if (strlen($heslo) > 72) {
        $chyby[] = 'Heslo muze mit nejvyse 72 bajtu.';
    }

    return $chyby;
}
