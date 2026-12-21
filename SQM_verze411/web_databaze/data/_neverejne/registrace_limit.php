<?php

/**
 * Vypocita HMAC otisk IP adresy pro omezeni registraci.
 *
 * Vraci 64znakovy hexadecimalni retezec.
 */
function vypocitejIpHmac($ipAdresa)
{
    if (
        !is_string($ipAdresa) ||
        filter_var($ipAdresa, FILTER_VALIDATE_IP) === false
    ) {
        throw new InvalidArgumentException(
            'Neplatna IP adresa.'
        );
    }

    $konfigurace = require __DIR__ . '/tajne/registrace_ip_klic.php';

    if (
        !is_array($konfigurace) ||
        !isset($konfigurace['ip_hmac_key']) ||
        !is_string($konfigurace['ip_hmac_key'])
    ) {
        throw new RuntimeException(
            'Neplatna konfigurace IP HMAC klice.'
        );
    }

    $klic = hex2bin($konfigurace['ip_hmac_key']);

    if ($klic === false || strlen($klic) !== 32) {
        throw new RuntimeException(
            'IP HMAC klic musi mit 32 bajtu.'
        );
    }

    $normalizovanaIp = inet_pton($ipAdresa);

    if ($normalizovanaIp === false) {
        throw new InvalidArgumentException(
            'IP adresu nelze normalizovat.'
        );
    }

    return hash_hmac('sha256', $normalizovanaIp, $klic);
}


/**
 * Povoli nejvyse 5 pokusu o zahajeni registrace
 * z jedne IP adresy behem 15 minut.
 *
 * Vraci:
 * allowed - pokus povolen a zapocitan
 * limited - limit dosazen, retry_after v sekundach
 */
function zkontrolujLimitRegistrace($spojeni, $ipAdresa)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    $ipHash = vypocitejIpHmac($ipAdresa);

    $nazevZamku = 'sqm_reg_' . $ipHash;

    // MySQL/MariaDB povoluje nazvy zamku do 64 znaku.
    $nazevZamku = substr($nazevZamku, 0, 64);

    $stmt = $spojeni->prepare(
        'SELECT GET_LOCK(?, 5)'
    );

    if ($stmt === false) {
        throw new RuntimeException(
            'Nelze pripravit databazovy zamek.'
        );
    }

    $stmt->bind_param('s', $nazevZamku);
    $stmt->execute();
    $stmt->bind_result($zamceno);
    $stmt->fetch();
    $stmt->close();

    if ((int)$zamceno !== 1) {
        throw new RuntimeException(
            'Nepodarilo se ziskat registracni zamek.'
        );
    }

    try {
        // Odstraneni zaznamu starsich nez 15 minut.
        $spojeni->query(
            'DELETE FROM SQM_registrace_limity
             WHERE cas_pokusu <= UTC_TIMESTAMP()
                 - INTERVAL 15 MINUTE'
        );

        // Pocet pokusu a cas nejstarsiho pokusu.
        $stmt = $spojeni->prepare(
            'SELECT
                COUNT(*),
                TIMESTAMPDIFF(
                    SECOND,
                    MIN(cas_pokusu),
                    UTC_TIMESTAMP()
                )
             FROM SQM_registrace_limity
             WHERE ip_hash = ?'
        );

        if ($stmt === false) {
            throw new RuntimeException(
                'Nelze pripravit kontrolu limitu.'
            );
        }

        $stmt->bind_param('s', $ipHash);
        $stmt->execute();
        $stmt->bind_result($pocet, $stariNejstarsiho);
        $stmt->fetch();
        $stmt->close();

        if ((int)$pocet >= 5) {
            $zbyva = max(
                1,
                900 - (int)$stariNejstarsiho
            );

            return array(
                'status' => 'limited',
                'retry_after' => $zbyva
            );
        }

        // Zaznamenani noveho pokusu.
        $stmt = $spojeni->prepare(
            'INSERT INTO SQM_registrace_limity
                (ip_hash, cas_pokusu)
             VALUES (?, UTC_TIMESTAMP())'
        );

        if ($stmt === false) {
            throw new RuntimeException(
                'Nelze pripravit zapis pokusu.'
            );
        }

        $stmt->bind_param('s', $ipHash);

        if (!$stmt->execute()) {
            throw new RuntimeException(
                'Nepodarilo se zaznamenat pokus.'
            );
        }

        $stmt->close();

        return array('status' => 'allowed');

    } finally {

        $stmt = $spojeni->prepare(
            'SELECT RELEASE_LOCK(?)'
        );

        if ($stmt !== false) {
            $stmt->bind_param('s', $nazevZamku);
            $stmt->execute();
            $stmt->close();
        }
    }
}
