<?php

/**
 * Bezpecne spusti PHP session.
 *
 * Funkce musi byt zavolana pred odeslanim
 * jakehokoliv vystupu do prohlizece.
 */
function spustSession()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (headers_sent()) {
        throw new RuntimeException(
            'Nelze spustit session po odeslani hlavicek.'
        );
    }

    session_name('SQM_SESSION');

    session_set_cookie_params(array(
        'lifetime' => 0,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax'
    ));

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    if (!session_start()) {
        throw new RuntimeException(
            'Spusteni PHP session selhalo.'
        );
    }
}



/**
 * Vytvori prihlasenou session uzivatele.
 *
 * Vola se pouze po uspesnem overeni
 * prihlasovacich udaju.
 */
function vytvorPrihlasenouSession($userId, $verzeHesla)
{
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }


    // Verze hesla musi byt kladne cele cislo.
    if (
        !is_int($verzeHesla) ||
        $verzeHesla <= 0
    ) {
        throw new InvalidArgumentException(
            'Neplatna verze hesla.'
        );
    }



    spustSession();

    // Odstranime pripadne udaje z predchoziho
    // prihlaseni v teto session.
    $_SESSION = array();

    // Ochrana proti session fixation.
    if (!session_regenerate_id(true)) {
        throw new RuntimeException(
            'Nepodarilo se obnovit identifikator session.'
        );
    }

    // Ulozime pouze nezbytne udaje.
    $_SESSION['USER_id'] = $userId;
    $_SESSION['posledni_aktivita'] = time();
    $_SESSION['verze_hesla'] = $verzeHesla;


}




/**
 * Overi platnost prihlasene session.
 *
 * Kontroluje:
 * - existenci a spravnost session udaju
 * - 30 minut necinnosti
 * - aktivni uzivatelsky ucet
 * - shodu verze hesla s databazi
 *
 * Vraci USER_id nebo null.
 */
function overPrihlasenouSession(
    $spojeni,
    &$sessionVyprsela = null
) {
    spustSession();

    $sessionVyprsela = false;

    // Navstevnik neni prihlaseny.
    if (
        !isset($_SESSION['USER_id']) &&
        !isset($_SESSION['posledni_aktivita'])
    ) {
        return null;
    }

    // Kontrola struktury prihlasene session.
    if (
        !isset($_SESSION['USER_id']) ||
        !isset($_SESSION['posledni_aktivita']) ||
        !isset($_SESSION['verze_hesla']) ||
        !is_int($_SESSION['USER_id']) ||
        !is_int($_SESSION['posledni_aktivita']) ||
        !is_int($_SESSION['verze_hesla']) ||
        $_SESSION['USER_id'] <= 0 ||
        $_SESSION['verze_hesla'] <= 0
    ) {
        ukonciPrihlasenouSession();
        return null;
    }

    $aktualniCas = time();
    $posledniAktivita = $_SESSION['posledni_aktivita'];

    // Kontrola 30 minut necinnosti.
    if (
        $posledniAktivita > $aktualniCas ||
        $aktualniCas - $posledniAktivita >= 1800
    ) {
        $sessionVyprsela = true;
        ukonciPrihlasenouSession();
        return null;
    }

    $userId = $_SESSION['USER_id'];
    $verzeHesla = $_SESSION['verze_hesla'];

    // Overeni proti aktualnimu stavu databaze.
    if (!overVerziHeslaSession(
        $spojeni,
        $userId,
        $verzeHesla
    )) {
        ukonciPrihlasenouSession();
        return null;
    }

    // Aktualizujeme aktivitu az po uspesnem overeni.
    $_SESSION['posledni_aktivita'] = $aktualniCas;

    return $userId;
}




/**
 * Ukonci aktualni PHP session.
 *
 * Odstrani session data, zrusi session cookie
 * a odstrani session na strane serveru.
 */
function ukonciPrihlasenouSession()
{
    spustSession();

    // Odstranime vsechny udaje ze session.
    $_SESSION = array();

    // Odstranime session cookie z prohlizece.
    if (ini_get('session.use_cookies')) {
        $parametry = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            array(
                'expires' => time() - 3600,
                'path' => $parametry['path'],
                'domain' => $parametry['domain'],
                'secure' => $parametry['secure'],
                'httponly' => $parametry['httponly'],
                'samesite' => $parametry['samesite']
            )
        );
    }

    // Odstranime session na strane serveru.
    if (!session_destroy()) {
        throw new RuntimeException(
            'Ukonceni PHP session selhalo.'
        );
    }
}


/**
 * Vrati CSRF token pro aktualni session.
 *
 * Pokud token dosud neexistuje, vytvori novy.
 */
function ziskejCsrfToken()
{
    spustSession();

    if (
        !isset($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token'])
    ) {
        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf_token'];
}



/**
 * Overi CSRF token prijaty z formulare.
 *
 * Vraci true, pokud je token platny,
 * jinak false.
 */
function overCsrfToken($token)
{
    spustSession();

    if (
        !is_string($token) ||
        !isset($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        strlen($token) !== 64
    ) {
        return false;
    }

    return hash_equals(
        $_SESSION['csrf_token'],
        $token
    );
}




/**
 * Overi, zda je prihlasena session stale platna
 * vzhledem k aktualni verzi hesla v databazi.
 *
 * Vraci true, pokud je verze shodna.
 * Jinak vraci false.
 *
 * Databazove chyby neprevadi na neplatne prihlaseni,
 * ale predava je jako vyjimku.
 */
function overVerziHeslaSession($spojeni, $userId, $verzeHesla)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (
        !is_int($userId) ||
        $userId <= 0 ||
        !is_int($verzeHesla) ||
        $verzeHesla <= 0
    ) {
        return false;
    }

    $sql = '
        SELECT verze_hesla
        FROM SQM_uzivatele
        WHERE USER_id = ?
          AND stav_uctu = 1
        LIMIT 1
    ';

    $prikaz = $spojeni->prepare($sql);

    if ($prikaz === false) {
        throw new RuntimeException(
            'Priprava kontroly verze hesla selhala.'
        );
    }

    try {
        if (
            !$prikaz->bind_param('i', $userId) ||
            !$prikaz->execute() ||
            !$prikaz->bind_result($aktualniVerze)
        ) {
            throw new RuntimeException(
                'Kontrola verze hesla selhala.'
            );
        }

        $nalezen = $prikaz->fetch();

        if ($nalezen === false) {
            throw new RuntimeException(
                'Nacteni verze hesla selhalo.'
            );
        }

        if ($nalezen === null) {
            return false;
        }

        return (int) $aktualniVerze === $verzeHesla;

    } finally {
        $prikaz->close();
    }
}
