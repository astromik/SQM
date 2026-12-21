<?php
// Stránka obsahuje jednorázový bezpečnostní token.
// Zakážeme její ukládání do mezipaměti.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Zabráníme předávání URL s tokenem jiným webům
// prostřednictvím HTTP hlavičky Referer.
header('Referrer-Policy: no-referrer');

// Prohlížeč nesmí odhadovat jiný typ obsahu.
header('X-Content-Type-Options: nosniff');

// Session pro jednorázové potvrzení úspěšné změny e-mailu.
session_start();

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/email_crypto.php';
require_once __DIR__ . '/_neverejne/zmena_emailu_overeni.php';

$zprava = '';
$novyEmail = '';
$platnyToken = false;

$vysledekOvereni = '';

// Jednorázové hlášení po úspěšné změně e-mailu.
if (
    isset($_SESSION['sqm_zmena_emailu_uspech']) &&
    $_SESSION['sqm_zmena_emailu_uspech'] === true
) {
    $vysledekOvereni = 'E-mailová adresa byla úspěšně změněna.';

    // Hlášení lze zobrazit pouze jednou.
    unset($_SESSION['sqm_zmena_emailu_uspech']);
}

$token = isset($_GET['token']) && is_string($_GET['token'])
    ? $_GET['token']
    : '';

if (!preg_match('/\A[a-f0-9]{64}\z/D', $token)) {

    // Po úspěšném dokončení změny už token v URL není.
    // V takovém případě nezobrazujeme chybové hlášení.
    if ($vysledekOvereni === '') {
        $zprava = 'Odkaz pro změnu e-mailové adresy je neplatný.';
    }

} else {
    $tokenHash = hash('sha256', $token);

    $sql = "
        SELECT
            novy_email_encrypted,
            novy_email_nonce
        FROM SQM_zmeny_emailu
        WHERE token_hash = ?
          AND pocet_pokusu < 5
        LIMIT 1
    ";

    $stmt = $spojeni->prepare($sql);

    if ($stmt && $stmt->bind_param('s', $tokenHash) && $stmt->execute()) {

        $stmt->bind_result($sifrovanyEmail, $nonce);

        if ($stmt->fetch()) {

            try {
                $novyEmail = desifrujEmail(
                    $sifrovanyEmail,
                    $nonce
                );

                $platnyToken = true;

            } catch (Throwable $e) {

                error_log('SQM: Chyba dešifrování žádosti o změnu e-mailu.');
                $zprava = 'Žádost se nepodařilo načíst.';
            }

        } else {
            $zprava = 'Odkaz je neplatný nebo již byl použit.';
        }

        $stmt->close();

    } else {

        if ($stmt) {
            $stmt->close();
        }

        error_log('SQM: Chyba databáze při načítání změny e-mailu.');
        $zprava = 'Při načítání žádosti nastala chyba.';
    }
}


if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $platnyToken
) {
    $sqmId = isset($_POST['sqm_id']) && is_string($_POST['sqm_id'])
        ? $_POST['sqm_id']
        : '';

    $regKlic = isset($_POST['reg_klic']) && is_string($_POST['reg_klic'])
        ? $_POST['reg_klic']
        : '';

    try {
        $vysledek = provedZmenuEmailu(
            $spojeni,
            $token,
            $sqmId,
            $regKlic
        );

        switch ($vysledek['status']) {
            case 'changed':

                // Jednorázové hlášení pro stránku po přesměrování.
                $_SESSION['sqm_zmena_emailu_uspech'] = true;

                // Uložíme změnu session před přesměrováním.
                session_write_close();

                // Přesměrování odstraní token z adresního řádku.
                header('Location: zmena_emailu.php', true, 303);
                exit;

            case 'wrong_key':
                $vysledekOvereni = 'Nesprávné SQM ID nebo registrační klíč.';
                break;

            case 'locked':
                $vysledekOvereni = 'Byl překročen povolený počet pokusů.';
                $platnyToken = false;
                break;

            case 'duplicate':
                $vysledekOvereni = 'Nová e-mailová adresa již není dostupná.';
                break;

            default:
                $vysledekOvereni = 'Žádost již není platná.';
                $platnyToken = false;
        }

    } catch (Throwable $e) {
        error_log('SQM: Chyba při změně e-mailu: ' . $e->getMessage());
        $vysledekOvereni = 'Při zpracování žádosti nastala chyba.';
    }
}

?>

<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Změna e-mailové adresy</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>

<body class="stranka-zmena-emailu">

<main class="zmena-emailu-obsah">

    <h1 class="nadpis1">Změna e-mailové adresy</h1>

    <?php if ($vysledekOvereni !== ''): ?>

        <p class="zmena-emailu-zprava <?php
            echo $vysledekOvereni === 'E-mailová adresa byla úspěšně změněna.'
                ? 'zmena-emailu-uspech'
                : 'zmena-emailu-chyba';
        ?>">
            <?php
            echo htmlspecialchars(
                $vysledekOvereni,
                ENT_QUOTES,
                'UTF-8'
            );
            ?>
        </p>

    <?php endif; ?>

    <?php if ($platnyToken): ?>

        <p class="zmena-emailu-uvod">
            Pro dokončení změny e-mailové adresy zadejte
            identifikátor svého SQM zařízení a jeho
            registrační klíč.
        </p>

        <p class="zmena-emailu-adresa">
            Nová e-mailová adresa:<br>
            <strong>
                <?php
                echo htmlspecialchars(
                    $novyEmail,
                    ENT_QUOTES,
                    'UTF-8'
                );
                ?>
            </strong>
        </p>

        <form method="post" action="" class="zmena-emailu-formular">

            <div class="zmena-emailu-pole">
                <label for="sqm_id">
                    Identifikátor zařízení (SQM ID):
                </label>

                <input
                    type="text"
                    id="sqm_id"
                    name="sqm_id"
                    autocomplete="off"
                    spellcheck="false"
                    required
                >
            </div>

            <div class="zmena-emailu-pole">
                <label for="reg_klic">
                    Registrační klíč zařízení:
                </label>

                <input
                    type="text"
                    id="reg_klic"
                    name="reg_klic"
                    maxlength="8"
                    autocomplete="off"
                    spellcheck="false"
                    required
                >
            </div>

            <div class="zmena-emailu-potvrzeni">
                <button type="submit" class="tlacitko-formulare">
                    Potvrdit změnu e-mailu
                </button>
            </div>

        </form>

    <?php elseif ($zprava !== ''): ?>

        <p class="zmena-emailu-zprava zmena-emailu-chyba">
            <?php
            echo htmlspecialchars(
                $zprava,
                ENT_QUOTES,
                'UTF-8'
            );
            ?>
        </p>

    <?php endif; ?>

</main>

</body>
</html>
