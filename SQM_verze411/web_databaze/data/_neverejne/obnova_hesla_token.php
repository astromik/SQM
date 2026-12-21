<?php

/**
 * Vytvori jednorazovy token pro obnovu hesla.
 *
 * Vraci pole:
 * token      - verejna hodnota pro odkaz v e-mailu
 * token_hash - binarni SHA-256 hash pro databazi
 */
function vytvorTokenObnovyHesla()
{
    // 32 kryptograficky bezpecnych nahodnych bajtu.
    $nahodneBajty = random_bytes(32);

    // Textova reprezentace tokenu pro URL.
    $token = bin2hex($nahodneBajty);

    // Binarni SHA-256 hash pro ulozeni do databaze.
    $tokenHash = hash('sha256', $token, true);

    return array(
        'token' => $token,
        'token_hash' => $tokenHash
    );
}



/**
 * Overi format tokenu a vrati jeho binarni SHA-256 hash.
 *
 * Vraci:
 * - binarni hash pri platnem formatu tokenu
 * - false pri neplatnem formatu
 */
function ziskejHashTokenuObnovy($token)
{
    if (
        !is_string($token) ||
        preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1
    ) {
        return false;
    }

    return hash('sha256', $token, true);
}

