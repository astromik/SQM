<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/sprava_zarizeni.php';


// Overime prihlaseni uzivatele.
$sessionVyprsela = false;

$userId = overPrihlasenouSession(
    $spojeni,
    $sessionVyprsela
);

if ($userId === null) {

    if ($sessionVyprsela) {
        header(
            'Location: index.php?stav=expired',
            true,
            303
        );
    } else {
        header(
            'Location: index.php',
            true,
            303
        );
    }

    exit;
}


// Ziskame CSRF token pro bezpecne odhlaseni.
$csrfToken = ziskejCsrfToken();


 // Nacteme vysledek posledniho pokusu o pridani zarizeni.
$stavPridaniZarizeni = null;

if (
    isset($_SESSION['pridani_zarizeni_stav']) &&
    is_string($_SESSION['pridani_zarizeni_stav'])
) {
    $stavPridaniZarizeni =
        $_SESSION['pridani_zarizeni_stav'];
}

// Zprava se zobrazi pouze jednou.
unset($_SESSION['pridani_zarizeni_stav']);


// Nacteme vysledek posledniho pokusu o deaktivaci.
$stavDeaktivace = null;

if (
    isset($_SESSION['deaktivace_zarizeni_stav']) &&
    is_string($_SESSION['deaktivace_zarizeni_stav'])
) {
    $stavDeaktivace =
        $_SESSION['deaktivace_zarizeni_stav'];
}

// Zprava se zobrazi pouze jednou.
unset($_SESSION['deaktivace_zarizeni_stav']);

// Nacteme vysledek posledniho ulozeni poznamky.
$stavUlozeniPoznamky = null;

if (
    isset($_SESSION['ulozeni_poznamky_stav']) &&
    is_string($_SESSION['ulozeni_poznamky_stav'])
) {
    $stavUlozeniPoznamky =
        $_SESSION['ulozeni_poznamky_stav'];
}

// Zprava se zobrazi pouze jednou.
unset($_SESSION['ulozeni_poznamky_stav']);

// Nacteme zarizeni prihlaseneho uzivatele.
$zarizeni = nactiZarizeniUzivatele(
    $spojeni,
    $userId
);


// Spocitame deaktivovana zarizeni.
$pocetDeaktivovanych = 0;

foreach ($zarizeni as $polozka) {
    if ((int) $polozka['aktivni'] === 0) {
        $pocetDeaktivovanych++;
    }
}

// Nacteme pocet zarizeni a povoleny limit.
$limitZarizeni = nactiLimitZarizeni(
    $spojeni,
    $userId
);

if ($limitZarizeni === false) {
    http_response_code(500);
    exit('Nepodarilo se nacist udaje uzivatele.');
}


header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');


?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Správa zařízení</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>
<div class="obsah-920">
    <h1 class="nadpis1">Správa zařízení</h1>

    <!-- Přehled počtů zařízení -->
    <table class="tabulka-pocty-zarizeni">
        <thead>
            <tr>
                <th>Povolený počet<br>aktivních zařízení</th>
                <th>Aktuální počet<br>aktivních zařízení</th>
                <th>Počet deaktivovaných<br>zařízení</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <?php echo (int) $limitZarizeni['max_zarizeni']; ?>
                </td>
                <td>
                    <?php echo (int) $limitZarizeni['pocet_zarizeni']; ?>
                </td>
                <td>
                    <?php echo (int) $pocetDeaktivovanych; ?>
                </td>
            </tr>
        </tbody>
    </table>

    <!-- Seznam registrovaných zařízení -->
    <h2 class="nadpis2">Moje zařízení</h2>
<?php if ($stavDeaktivace !== null): ?>
    <p>
        <?php
            switch ($stavDeaktivace) {
                case 'deactivated':
                    echo 'Zařízení bylo úspěšně deaktivováno.';
                    break;

                case 'already_inactive':
                    echo 'Zařízení je již deaktivované.';
                    break;

                case 'not_found':
                    echo 'Zařízení nebylo nalezeno nebo vám nepatří.';
                    break;

                case 'invalid':
                    echo 'Neplatné SQM ID.';
                    break;

                default:
                    echo 'Při deaktivaci zařízení nastala chyba.';
                    break;
            }
        ?>
    </p>
<?php endif; ?>


<?php if ($stavUlozeniPoznamky !== null): ?>

    <?php
        switch ($stavUlozeniPoznamky) {
            case 'updated':
                $zpravaPoznamka = 'Poznámka byla úspěšně uložena.';
                break;

            case 'unchanged':
                $zpravaPoznamka = 'Poznámka nebyla změněna.';
                break;

            case 'invalid':
                $zpravaPoznamka = 'Neplatná poznámka nebo SQM ID.';
                break;

            case 'not_found':
                $zpravaPoznamka =
                    'Zařízení nebylo nalezeno nebo vám nepatří.';
                break;

            default:
                $zpravaPoznamka =
                    'Při ukládání poznámky nastala chyba.';
                break;
        }
    ?>

    <p role="status">
        <strong>
            <?php
                echo htmlspecialchars(
                    $zpravaPoznamka,
                    ENT_QUOTES,
                    'UTF-8'
                );
            ?>
        </strong>
    </p>

<?php endif; ?>

<?php if (count($zarizeni) === 0): ?>

    <p>
        Zatím nemáte registrované žádné zařízení.
    </p>

<?php else: ?>

    <table class="tabulka-zarizeni">
        <thead>
            <tr>
                <th>SQM ID</th>
                <th>Poznámka</th>
                <th>Datum přiřazení</th>
                <th>Stav</th>
                <th>Akce</th>
            </tr>
        </thead>

        <tbody>
            <?php foreach ($zarizeni as $polozka): ?>
                <tr>
                    <td>
                        <?php
                            echo htmlspecialchars(
                                $polozka['SQM_id'],
                                ENT_QUOTES,
                                'UTF-8'
                            );
                        ?>
                    </td>

                    <td>
                        <form class="zarizeni-poznamka-form"
                            action="ulozeni_poznamky.php"
                            method="post"
                        >
                            <input
                                type="hidden"
                                name="sqm_id"
                                value="<?php
                                    echo htmlspecialchars(
                                        $polozka['SQM_id'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );
                                ?>"
                            >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?php
                                    echo htmlspecialchars(
                                        $csrfToken,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );
                                ?>"
                            >

                            <input
                                type="text"
                                name="poznamka"
                                value="<?php
                                    echo htmlspecialchars(
                                        $polozka['poznamka'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );
                                ?>"
                                maxlength="30"
                                autocomplete="off"
                            >

                            <button type="submit" class="tlacitko-formulare">
                                Zapsat
                            </button>
                        </form>
                    </td>

                    <td class="zarizeni-datum">
                        <?php
                            echo str_replace(
                                ' ',
                                '<br>',
                                htmlspecialchars(
                                    $polozka['cas_prirazeni'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                )
                            );
                        ?>
                    </td>

                    <td>
                        <?php
                            echo ((int) $polozka['aktivni'] === 1)
                                ? 'Aktivní'
                                : 'Deaktivované';
                        ?>
                    </td>


                    <td>
                        <?php if ((int) $polozka['aktivni'] === 1): ?>

                            <form
                                action="deaktivace_zarizeni.php"
                                method="post"
                                onsubmit="return confirm('Opravdu chcete toto zařízení deaktivovat? \n\nPro opětovnou aktivaci budete potřebovat registrační klíč,\n který je uložený v přístroji.');"
                            >
                                <input
                                    type="hidden"
                                    name="sqm_id"
                                    value="<?php
                                        echo htmlspecialchars(
                                            $polozka['SQM_id'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                    ?>"
                                >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?php
                                        echo htmlspecialchars(
                                            $csrfToken,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                    ?>"
                                >

                                <button type="submit" class="tlacitko-formulare">
                                    Deaktivovat
                                </button>
                            </form>

                        <?php else: ?>

                            —

                        <?php endif; ?>
                    </td>


                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

<?php endif; ?>



    <!-- Registrace nebo opětovná aktivace zařízení -->
    <h2 class="nadpis2">Přidat další zařízení</h2>
<?php if ($stavPridaniZarizeni !== null): ?>

    <?php
        switch ($stavPridaniZarizeni) {
            case 'created':
                $zprava = 'Zařízení bylo úspěšně přidáno.';
                break;

            case 'activated':
                $zprava = 'Zařízení bylo úspěšně znovu aktivováno.';
                break;

            case 'invalid':
                $zprava = 'Neplatné SQM ID nebo registrační klíč.';
                break;

            case 'duplicate':
                $zprava = 'Toto zařízení je již registrováno.';
                break;

            case 'limit':
                $zprava = 'Dosáhli jste maximálního povoleného počtu zařízení.';
                break;

            case 'inactive':
            case 'not_found':
            case 'error':
            default:
                $zprava = 'Zařízení se nepodařilo přidat. Zkuste to později.';
                break;
        }
    ?>

    <p role="status">
        <strong>
            <?php
                echo htmlspecialchars(
                    $zprava,
                    ENT_QUOTES,
                    'UTF-8'
                );
            ?>
        </strong>
    </p>

<?php endif; ?>

    <p>(nebo aktivovat deaktivované)</p>
    <p>SQM ID a tajný registrační klíč získáte v zařízení zadáním příkazu <strong>@+</strong> přes USB sériovou linku (detaily v návodu).</p>

<?php if (
    $limitZarizeni['pocet_zarizeni'] <
    $limitZarizeni['max_zarizeni']
): ?>

    <form action="pridani_zarizeni.php" method="post" class="zarizeni-pridani">

        <div class="zarizeni-pole">
            <label for="sqm_id">
                SQM ID:
            </label>

            <input
                type="text"
                id="sqm_id"
                name="sqm_id"
                maxlength="26"
                required
            >
        </div>

        <div class="zarizeni-pole">
            <label for="reg_klic">
                Registrační klíč:
            </label>

            <input
                type="text"
                id="reg_klic"
                name="reg_klic"
                minlength="8"
                maxlength="8"
                pattern="[A-Za-z0-9]{8}"
                autocomplete="off"
                required
            >
        </div>

        <div class="zarizeni-pole">
            <label for="poznamka">
                Poznámka (nepovinný popis konkrétního zařízení - možno upravit později):
            </label>

            <input
                type="text"
                id="poznamka"
                name="poznamka"
                maxlength="30"
                autocomplete="off"
            >
        </div>

        <input
            type="hidden"
            name="csrf_token"
            value="<?php
                echo htmlspecialchars(
                    $csrfToken,
                    ENT_QUOTES,
                    'UTF-8'
                );
            ?>"
        >

        <div class="zarizeni-potvrzeni">
            <button type="submit" class="tlacitko-formulare">Přidat zařízení</button>
        </div>

    </form>

<?php else: ?>

    <p>
        Dosáhli jste maximálního povoleného
        počtu zařízení.
    </p>

<?php endif; ?>


    <p><a href="uzivatel.php" class="navrat-menu">Návrat do menu</a></p>
</div>
</body>
</html>
