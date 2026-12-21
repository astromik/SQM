<?php

/**
 * Bezpecne zahajeni PHP session pro registraci.
 *
 * PHP 7.3+
 */
function zahajRegistracniSession()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (headers_sent()) {
        throw new RuntimeException(
            'Nelze zahajit session po odeslani HTTP hlavicek.'
        );
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    session_name('SQMREGSESSID');

    session_set_cookie_params(array(
        'lifetime' => 0,
        'path' => '/data/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax'
    ));

    if (!session_start()) {
        throw new RuntimeException(
            'Nepodarilo se zahajit registracni session.'
        );
    }
}


/**
 * Vrati CSRF token pro aktualni session.
 * Pokud jeste neexistuje, bezpecne jej vytvori.
 */
function vratRegistracniCsrfToken()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException(
            'Registracni session neni aktivni.'
        );
    }

    if (
        !isset($_SESSION['registrace_csrf']) ||
        !is_string($_SESSION['registrace_csrf'])
    ) {
        $_SESSION['registrace_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['registrace_csrf'];
}

/**
 * Overi CSRF token odeslany formularem.
 */
function overRegistracniCsrfToken($token)
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }

    if (
        !is_string($token) ||
        !isset($_SESSION['registrace_csrf']) ||
        !is_string($_SESSION['registrace_csrf'])
    ) {
        return false;
    }

    return hash_equals(
        $_SESSION['registrace_csrf'],
        $token
    );
}

