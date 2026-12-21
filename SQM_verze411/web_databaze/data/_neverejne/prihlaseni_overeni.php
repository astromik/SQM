<?php

require_once __DIR__ . '/email_crypto.php';

/**
 * Overi e-mail a heslo uzivatele.
 *
 * Mozne vysledky:
 * success  - uspesne overeni
 * invalid  - neplatne vstupni udaje
 * failed   - nespravny e-mail nebo heslo
 * inactive - neaktivni uzivatelsky ucet
 *
 * Pri uspechu vraci take USER_id.
 */
function overPrihlasovaciUdaje($spojeni, $email, $heslo)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (!is_string($email) || !is_string($heslo) || $heslo === '') {
        return array('stav' => 'invalid');
    }

    try {
        $email = normalizujEmail($email);
    } catch (InvalidArgumentException $e) {
        return array('stav' => 'invalid');
    }

    $emailHmac = vypocitejEmailHmac($email);

    $sql = '
        SELECT USER_id, password_hash, stav_uctu, verze_hesla
        FROM SQM_uzivatele
        WHERE email_blind_index = ?
        LIMIT 1
    ';

    $prikaz = $spojeni->prepare($sql);

    if ($prikaz === false) {
        throw new RuntimeException(
            'Priprava dotazu pro prihlaseni selhala.'
        );
    }

    try {
        if (!$prikaz->bind_param('s', $emailHmac) ||
            !$prikaz->execute() ||

            !$prikaz->bind_result(
                $userId,
                $hashHesla,
                $stavUctu,
                $verzeHesla
            )
          ) {
            throw new RuntimeException(
                'Databazove overeni prihlaseni selhalo.'
            );
        }

        $nalezen = $prikaz->fetch();

        if ($nalezen === false) {
            throw new RuntimeException(
                'Nacteni uzivatele selhalo.'
            );
        }
    } finally {
        $prikaz->close();
    }


    if ($nalezen === null) {
        // Pro neexistujici ucet provedeme stejne
        // overeni hesla jako pro existujici ucet.
        // Pomocny hash bude vytvoren pomoci Argon2id.
        $pomocnyHash = '$argon2id$v=19$m=65536,t=4,p=1$RmxIZGFjUW9YekxmOS43MA$0piZDXQNiJlW8Ln4et8qFj0pNOHywWRJZk9t5tU4UiM';

        password_verify($heslo, $pomocnyHash);

        return array('stav' => 'failed');
    }


    if (!password_verify($heslo, $hashHesla)) {
        return array('stav' => 'failed');
    }

    if ((int) $stavUctu !== 1) {
        return array('stav' => 'inactive');
    }



    return array(
        'stav' => 'success',
        'USER_id' => (int) $userId,
        'verze_hesla' => (int) $verzeHesla
    );


}



/**
 * Provede prihlaseni s ochranou proti hadani hesel.
 *
 * Vraci:
 * success  - uspesne prihlaseni, obsahuje USER_id
 * invalid  - neplatne vstupni udaje
 * failed   - nespravny e-mail nebo heslo
 * inactive - neaktivni ucet
 * limited  - prekrocen limit, obsahuje retry_after
 */
function provedPrihlaseni($spojeni, $email, $heslo, $ipAdresa)
{
    require_once __DIR__ . '/prihlaseni_limit.php';

    $nazevZamku = ziskejZamekPrihlaseni(
        $spojeni,
        $ipAdresa
    );

    try {
        $limit = zkontrolujLimitPrihlaseni(
            $spojeni,
            $ipAdresa
        );

        if ($limit['status'] === 'limited') {
            return array(
                'stav' => 'limited',
                'retry_after' => $limit['retry_after']
            );
        }

        $vysledek = overPrihlasovaciUdaje(
            $spojeni,
            $email,
            $heslo
        );

      if (
          $vysledek['stav'] === 'failed' ||
          $vysledek['stav'] === 'invalid'
      ) {
          zaznamenejNeuspesnePrihlaseni(
              $spojeni,
              $ipAdresa
          );
      }

        return $vysledek;

    } finally {
        uvolniZamekPrihlaseni(
            $spojeni,
            $nazevZamku
        );
    }
}
