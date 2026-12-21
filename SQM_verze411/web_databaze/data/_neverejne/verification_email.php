<?php

/**
 * Sestavi HTML e-mail s overovacim kodem.
 */
function pripravOverovaciEmail($kod)
{
    if (!is_string($kod) || !preg_match('/\A[0-9]{6}\z/', $kod)) {
        throw new InvalidArgumentException('Neplatny format overovaciho kodu.');
    }

    $kodHtml = htmlspecialchars($kod, ENT_QUOTES, 'UTF-8');

    return '
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ověření e-mailové adresy</title>
</head>
<body style="margin:0;padding:24px;font-family:Arial,sans-serif;color:#222;background:#f5f5f5;">
    <div style="max-width:560px;margin:0 auto;padding:24px;background:#ffffff;border:1px solid #dddddd;border-radius:8px;">
        <h2 style="margin-top:0;">Ověření e-mailové adresy</h2>
        <p>Dobrý den,</p>
        <p>pro pokračování v registraci měřicího zařízení SQM zadejte následující ověřovací kód:</p>
        <p style="padding:16px;text-align:center;background:#f0f4f8;font-size:32px;font-weight:bold;letter-spacing:6px;">'
        . $kodHtml .
        '</p>
        <p>Kód je platný 15 minut.<br>Ze serveru byl odeslan v čase'
         . date('d.m.Y H:i:s') .
        '.</p>
        <p>Pokud jste registraci nezahájili, tento e-mail ignorujte.</p>
        <p>S pozdravem<br>AstroMiK</p>
    </div>
</body>
</html>';
}




/**
 * Sestavi textovou verzi overovaciho e-mailu.
 */
function pripravOverovaciEmailText($kod)
{
    if (!is_string($kod) || !preg_match('/\A[0-9]{6}\z/', $kod)) {
        throw new InvalidArgumentException('Neplatny format overovaciho kodu.');
    }

    return
        "Overeni e-mailove adresy\n\n"
        . "Dobry den,\n\n"
        . "pro pokracovani v registraci mericiho zarizeni SQM "
        . "zadejte nasledujici overovaci kod:\n\n"
        . $kod . "\n\n"
        . "Kod je platny 15 minut.\n"
        . "Ze serveru byl odeslan v case "
        . date('d.m.Y H:i:s') . ".\n\n"
        . "Pokud jste registraci nezahajili, tento e-mail ignorujte.\n\n"
        . "S pozdravem\n"
        . "AstroMiK\n";
}
