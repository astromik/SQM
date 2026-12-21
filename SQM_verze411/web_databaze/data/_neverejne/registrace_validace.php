<?php

require_once __DIR__ . '/registrace_pomocne.php';
require_once __DIR__ . '/heslo_validace.php';


/**
 * Zvaliduje vstupni udaje nove registrace.
 *
 * Vraci pole:
 * - valid: true/false
 * - errors: seznam chyb
 * - data: normalizovane udaje, pokud jsou platne
 *
 * Funkce nic nezapisuje do databaze a neposila e-maily.
 */
function validujRegistracniUdaje(
    $email,
    $heslo,
    $sqmId,
    $regKlic
) {
    $chyby = array();
    $normalizovanyEmail = false;
    $normalizovaneSqmId = false;


    // 1. E-mail
    if (!is_string($email)) {
        $chyby[] = 'Neplatny format e-mailu.';
    } else {
        try {
            $normalizovanyEmail = normalizujEmail($email);
        } catch (InvalidArgumentException $e) {
            $normalizovanyEmail = false;
        }

        if ($normalizovanyEmail === false) {
            $chyby[] = 'Neplatna e-mailova adresa.';
        }
    }


    // 2. Heslo
    $chybyHesla = validujHeslo($heslo);

    foreach ($chybyHesla as $chyba) {
        $chyby[] = $chyba;
    }

    // 3. Identifikator zarizeni SQM
    if (!is_string($sqmId)) {
        $chyby[] = 'Neplatny format SQM ID.';
    } else {
        $normalizovaneSqmId = normalizujSqmId($sqmId);

        if ($normalizovaneSqmId === false) {
            $chyby[] = 'SQM ID nema platny format.';
        }
    }

    // 4. Registracni klic zarizeni
    if (
        !is_string($regKlic) ||
        preg_match('/\A[A-Za-z0-9]{8}\z/', $regKlic) !== 1
    ) {
        $chyby[] = 'Registracni klic musi mit presne 8 pismen nebo cislic.';
    }

    if (!validujRegistracniKlic($regKlic))
      {
        $chyby[] = 'Nesouhlasi format klice.';
      }


    // Udaje predame dal pouze tehdy, jsou-li vsechny platne.
    if (count($chyby) > 0) {
        return array(
            'valid' => false,
            'errors' => $chyby,
            'data' => null
        );
    }

    return array(
        'valid' => true,
        'errors' => array(),
        'data' => array(
            'email' => $normalizovanyEmail,
            'heslo' => $heslo,
            'SQM_id' => $normalizovaneSqmId,
            'reg_klic' => $regKlic
        )
    );
}


/**
 * Overi format registracniho klice zarizeni.
 *
 * Vraci true, pokud je klic platny (nove overuje i kontrolni soucet v poslednim znaku).
 */
function validujRegistracniKlic($regKlic)
{
    // 1. kontrola délky
    if (strlen($regKlic) !== 8) { return false; }

    // 2. kontrola povolených znakù + pøevod na hodnoty 0..61
    $values = [];
    $sum = 0;

    for ($i = 0; $i < 8; $i++)
      {
        $c = $regKlic[$i];

        if ($c >= '0' && $c <= '9')       $values[] = ord($c) - ord('0');
        elseif ($c >= 'A' && $c <= 'Z')   $values[] = ord($c) - ord('A') + 10;
        elseif ($c >= 'a' && $c <= 'z')   $values[] = ord($c) - ord('a') + 36;
        else                              return false; // nepovolený znak
        
        if ($i < 7)  $sum += $values[$i];               // hodnoty prvních 7 znakù (indexy [0] až [6]) se seètou
      }

    // 3. kontrolní souèet 7 znakù
    $expected = $sum % 62;                              // výpoèet oèekávaného kontrolního souètu

    // 4. porovnání s 8. znakem (index [7])
    if ($values[7] !== $expected)  return false;

    return (                                            // pùvodní kontrola formátu klíèe z doby, kdy registracni klic jeste neobsahoval kontrolni soucet 
        is_string($regKlic) &&                          //   (možná zbyteèné, protože test na povolené znaky už probìhl, ale nechávám to tady)
        preg_match('/\A[A-Za-z0-9]{8}\z/', $regKlic) === 1
    );



}

