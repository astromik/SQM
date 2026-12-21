<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/sprava_zarizeni.php';
require_once __DIR__ . '/_neverejne/mereni_zobrazeni.php';


// Zakaz ukladani uzivatelske stranky do HTTP mezipameti.
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');


// Overeni prihlaseni.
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

// Overeni CSRF tokenu pri odeslani formulare.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = isset($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;

    if (!overCsrfToken($csrfToken)) {
        http_response_code(403);
        exit('Neplatny bezpecnostni token formulare.');
    }


    // Overeni pozadavku na hromadne ulozeni mereni.
    $akce = isset($_POST['akce'])
        ? $_POST['akce']
        : null;

    if ($akce !== 'ulozit_hromadne') {
        http_response_code(400);
        exit('Neplatny pozadavek na ulozeni mereni.');
    }


    // Kontrola uplnosti odeslane davky.
    if (
        !isset($_POST['konec_davky']) ||
        $_POST['konec_davky'] !== '1'
    ) {
        http_response_code(400);
        exit('Odeslana davka mereni je neuplna.');
    }



    // Nacteni poli pro hromadne ulozeni mereni.
    $smery = isset($_POST['smer'])
        ? $_POST['smer']
        : null;

    $puvodniSmery = isset($_POST['puvodni_smer'])
        ? $_POST['puvodni_smer']
        : null;

    $vylouceni = isset($_POST['vyloucit'])
        ? $_POST['vyloucit']
        : array();

    $puvodniVylouceni = isset($_POST['puvodni_vyloucit'])
        ? $_POST['puvodni_vyloucit']
        : null;

    if (
        !is_array($smery) ||
        !is_array($puvodniSmery) ||
        !is_array($vylouceni) ||
        !is_array($puvodniVylouceni)
    ) {
        http_response_code(400);
        exit('Neplatna struktura udaju mereni.');
    }



    // Kontrola poctu odeslanych mereni.
    $pocetMereni = filter_var(
        isset($_POST['pocet_mereni'])
            ? $_POST['pocet_mereni']
            : null,
        FILTER_VALIDATE_INT,
        array(
            'options' => array(
                'min_range' => 1
            )
        )
    );


    // Omezeni velikosti jedne davky.
    if ($pocetMereni !== false &&
        $pocetMereni !== null &&
        $pocetMereni > 200
    ) {
        http_response_code(400);
        exit('V jedne davce lze upravit nejvyse 200 mereni.');
    }


    if (
        $pocetMereni === false ||
        $pocetMereni === null ||
        count($smery) !== $pocetMereni ||
        count($puvodniSmery) !== $pocetMereni ||
        count($puvodniVylouceni) !== $pocetMereni
    ) {
        http_response_code(400);
        exit('Formular mereni nebyl odeslan kompletne.');
    }


    // Priprava seznamu skutecne zmenenych mereni.
    $zmenenaMereni = array();


    // Kontrola shody identifikatoru ve vsech povinnych polich.
    $idsSmeru = array_keys($smery);
    $idsPuvodnichSmeru = array_keys($puvodniSmery);
    $idsPuvodnichVylouceni = array_keys($puvodniVylouceni);

    sort($idsSmeru);
    sort($idsPuvodnichSmeru);
    sort($idsPuvodnichVylouceni);

    if (
        $idsSmeru !== $idsPuvodnichSmeru ||
        $idsSmeru !== $idsPuvodnichVylouceni
    ) {
        http_response_code(400);
        exit('Nesouhlasi identifikatory odeslanych mereni.');
    }


    // Kontrola identifikatoru zaskrtnutych mereni.
    foreach ($vylouceni as $mereniId => $hodnota) {

        if (!array_key_exists($mereniId, $smery)) {
            http_response_code(400);
            exit('Neplatny identifikator v poli vyloucit.');
        }
    }


    foreach ($smery as $mereniId => $smer) {

        // Kontrola identifikatoru mereni.
        $id = filter_var(
            $mereniId,
            FILTER_VALIDATE_INT,
            array(
                'options' => array(
                    'min_range' => 1
                )
            )
        );

        if ($id === false || $id === null) {
            http_response_code(400);
            exit('Neplatny identifikator mereni.');
        }

        // Kontrola pritomnosti puvodnich hodnot.
        if (
            !array_key_exists($mereniId, $puvodniSmery) ||
            !array_key_exists($mereniId, $puvodniVylouceni)
        ) {
            http_response_code(400);
            exit('Chybi puvodni hodnoty mereni.');
        }

        $puvodniSmer = $puvodniSmery[$mereniId];
        $puvodniVyloucit = $puvodniVylouceni[$mereniId];

        // Nezaskrtnute policko se neodesila.
        $vyloucit = isset($vylouceni[$mereniId])
            ? $vylouceni[$mereniId]
            : '0';

        // Kontrola zakladnich datovych typu.
        if (
            !is_string($smer) ||
            !is_string($puvodniSmer) ||
            !is_string($vyloucit) ||
            !is_string($puvodniVyloucit)
        ) {
            http_response_code(400);
            exit('Neplatne hodnoty mereni.');
        }



        // Kontrola povolenych hodnot.
        $povoleneSmery = array(
            '',
            'sever',
            'vychod',
            'jih',
            'zapad',
            'zenit',
            'zenit (displej sever)',
            'zenit (displej vychod)',
            'zenit (displej jih)',
            'zenit (displej zapad)'
        );


        if (
            !in_array($smer, $povoleneSmery, true) ||
            !in_array($puvodniSmer, $povoleneSmery, true) ||
            !in_array($vyloucit, array('0', '1'), true) ||
            !in_array($puvodniVyloucit, array('0', '1'), true)
        ) {

            http_response_code(400);
            exit('Neplatne hodnoty mereni.');
        }



        // Porovnani puvodnich a novych hodnot.
        if (
            $smer !== $puvodniSmer ||
            $vyloucit !== $puvodniVyloucit
        ) {
            $zmenenaMereni[] = array(
                'id' => (int)$id,
                'smer' => $smer,
                'vyloucit' => (int)$vyloucit,
                'puvodni_smer' => $puvodniSmer,
                'puvodni_vyloucit' => (int)$puvodniVyloucit
            );

        }
    }




    // Hromadne ulozeni zmenenych mereni.
    if (count($zmenenaMereni) > 0) {

        $transakceZahajena = false;

        try {
            if (!$spojeni->begin_transaction()) {
                throw new RuntimeException(
                    'Nepodarilo se zahajit databazovou transakci.'
                );
            }

            $transakceZahajena = true;

            foreach ($zmenenaMereni as $zmena) {

                $duvodNeuspechu = null;

                $ulozeno = ulozUpravuMereni(
                    $spojeni,
                    (int)$userId,
                    $zmena['id'],
                    $zmena['smer'],
                    $zmena['vyloucit'],
                    $zmena['puvodni_smer'],
                    $zmena['puvodni_vyloucit'],
                    $duvodNeuspechu
                );



                if (!$ulozeno) {

                    $kodChyby = 500;

                    if ($duvodNeuspechu === 'invalid_input') {
                        $kodChyby = 400;
                    } elseif ($duvodNeuspechu === 'conflict') {
                        $kodChyby = 409;
                    }

                    throw new RuntimeException(
                        'Ulozeni jednoho z mereni se nezdarilo: ' .
                        $duvodNeuspechu,
                        $kodChyby
                    );
                }

            }

            // Potvrzeni vsech provedenych zmen.
            if (!$spojeni->commit()) {
                throw new RuntimeException(
                    'Nepodarilo se potvrdit transakci.'
                );
            }

            $transakceZahajena = false;

        } catch (Throwable $chyba) {

            if ($transakceZahajena) {
                try {
                    $spojeni->rollback();
                } catch (Throwable $chybaRollback) {
                    error_log(
                        'SQM: Chyba pri rollbacku mereni: ' .
                        $chybaRollback->getMessage()
                    );
                }
            }

            error_log(
                'SQM: Chyba pri hromadnem ukladani mereni: ' .
                $chyba->getMessage()
            );



            $httpKod = 500;

            if (get_class($chyba) === 'RuntimeException') {
                $kodVyjimky = (int)$chyba->getCode();

                if (in_array($kodVyjimky, array(400, 409), true)) {
                    $httpKod = $kodVyjimky;
                }
            }

            http_response_code($httpKod);

            if ($httpKod === 409) {
                exit(
                    'Mereni se mezitim zmenilo nebo jej jiz nelze upravit.'
                );
            }

            if ($httpKod === 400) {
                exit('Neplatne udaje odeslaneho formulare.');
            }

            exit('Hromadne ulozeni mereni se nezdarilo.');

        }
    }




    // Po uspesnem ulozeni presmerujeme na GET.
    $cilovaAdresa = 'mereni.php';

    // Zachovani vybraneho zarizeni a stranky.
    $parametry = array();

    if (
        isset($_POST['sqm_id']) &&
        is_string($_POST['sqm_id'])
    ) {
        $parametry['sqm_id'] = $_POST['sqm_id'];
    }

    if (
        isset($_POST['stranka']) &&
        is_string($_POST['stranka'])
    ) {
        $parametry['stranka'] = $_POST['stranka'];
    }

    if (count($parametry) > 0) {
        $cilovaAdresa .= '?' . http_build_query($parametry);
    }

    header('Location: ' . $cilovaAdresa, true, 303);
    exit;


}

// Nacteni vlastnenych zarizeni.
$zarizeni = nactiZarizeniUzivatele(
    $spojeni,
    $userId
);

// Vyber zarizeni.
$vybraneSqmId = '';

if (
    isset($_GET['sqm_id']) &&
    is_string($_GET['sqm_id'])
) {
    $pozadovaneSqmId = $_GET['sqm_id'];

    foreach ($zarizeni as $zaznam) {
        if ($zaznam['SQM_id'] === $pozadovaneSqmId) {
            $vybraneSqmId = $pozadovaneSqmId;
            break;
        }
    }
}

// Pokud nebylo vybrano zadne platne zarizeni,
// pouzijeme prvni ze seznamu.
if ($vybraneSqmId === '' && count($zarizeni) > 0) {
    $vybraneSqmId = $zarizeni[0]['SQM_id'];
}

// Nacteni dostupnych mericich noci.
$mericiNoci = array();

if ($vybraneSqmId !== '') {
    $mericiNoci = nactiMericiNoci(
        $spojeni,
        $userId,
        $vybraneSqmId
    );
}

    // Cislo aktualni stranky.
    $stranka = 1;

    // Kontrola pozadovaneho data merici noci.
    $datumHledani = null;

    if (
        isset($_GET['datum']) &&
        is_string($_GET['datum'])
    ) {
        $datum = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $_GET['datum']
        );

        if (
            $datum !== false &&
            $datum->format('Y-m-d') === $_GET['datum']
        ) {
            $datumHledani = $_GET['datum'];
        }
    }


    // Vyhledani stranky podle zadaneho data.
    if (
        $datumHledani !== null &&
        count($mericiNoci) > 0
    ) {

        $indexNoci = null;

        // Prochazime seznam od nejstarsich noci.
        // Hledame nejblizsi datum, ktere neni starsi
        // nez pozadovane datum.

        for (
            $i = count($mericiNoci) - 1;
            $i >= 0;
            $i--
        ) {

            if (
                $mericiNoci[$i]['merici_noc'] >= $datumHledani
            ) {
                $indexNoci = $i;
                break;
            }
        }

        // Pokud neexistuje nasledujici noc,
        // pouzijeme nejblizsi dostupnou starsi noc.
        if ($indexNoci === null) {
            $indexNoci = 0;
        }

        $stranka = $indexNoci + 1;


    // Jinak pouzijeme bezne strankovani.
    } elseif (
        isset($_GET['stranka']) &&
        is_string($_GET['stranka']) &&
        ctype_digit($_GET['stranka'])
    ) {

        $pozadovanaStranka = (int) $_GET['stranka'];

        if (
            $pozadovanaStranka >= 1 &&
            $pozadovanaStranka <= count($mericiNoci)
        ) {
            $stranka = $pozadovanaStranka;
        }
    }



// Datum merici noci pro aktualni stranku.
$vybranaMericiNoc = null;

if (count($mericiNoci) > 0) {
    $vybranaMericiNoc =
        $mericiNoci[$stranka - 1]['merici_noc'];
}

// Nacteni zaznamu vybrane merici noci.
$mereni = array();

if ($vybranaMericiNoc !== null) {
    $mereni = nactiMereniNoci(
        $spojeni,
        $userId,
        $vybraneSqmId,
        $vybranaMericiNoc
    );
}

?>
<!DOCTYPE html>
<html lang="cs">

<head>
    <meta charset="UTF-8">
    <title>Prohlížení měření</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
    <script src="mereni_hromadne.js" defer></script>
</head>

<body>

<div class="obsah-920">
<h1 class="nadpis1">Prohlížení měření</h1>

<?php if (count($zarizeni) === 0): ?>

    <p>Nemáte přiřazeno žádné zařízení.</p>

<?php else: ?>

    <h2 class="nadpis2">Výběr zařízení</h2>
    <form method="get" action="mereni.php" class="vyber-mereni">

        <label for="sqm_id">Vyberte zařízení:</label>

        <select name="sqm_id" id="sqm_id">

            <?php foreach ($zarizeni as $zaznam): ?>

                <option
                    value="<?php echo htmlspecialchars(
                        $zaznam['SQM_id'],
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>"
                    <?php
                    if ($zaznam['SQM_id'] === $vybraneSqmId) {
                        echo 'selected';
                    }
                    ?>
                >

                    <?php
                        echo htmlspecialchars(
                            $zaznam['SQM_id'],
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        if ($zaznam['poznamka'] !== '') {
                            echo ' – ';

                            echo htmlspecialchars(
                                $zaznam['poznamka'],
                                ENT_QUOTES,
                                'UTF-8'
                            );
                        }
                    ?>


                </option>

            <?php endforeach; ?>

        </select>

        <button type="submit" class="tlacitko-formulare">Zobrazit měření</button>

    </form>

    <p>
        Vybrané zařízení:
        <strong>
            <?php
                echo htmlspecialchars(
                    $vybraneSqmId,
                    ENT_QUOTES,
                    'UTF-8'
                );

                foreach ($zarizeni as $zaznam) {
                    if (
                        $zaznam['SQM_id'] === $vybraneSqmId &&
                        $zaznam['poznamka'] !== ''
                    ) {
                        echo ' – ';

                        echo htmlspecialchars(
                            $zaznam['poznamka'],
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        break;
                    }
                }
            ?>
        </strong>
    </p>

<h2 class="nadpis2">Dostupné měřicí noci</h2>

<form
    method="get"
    action="mereni.php"
    class="vyber-mereni"
>

    <input
        type="hidden"
        name="sqm_id"
        value="<?php echo htmlspecialchars(
            $vybraneSqmId,
            ENT_QUOTES,
            'UTF-8'
        ); ?>"
    >

    <label for="datum">Přejít na měřicí noc:</label>

    <input
        type="date"
        id="datum"
        name="datum"
        value="<?php echo htmlspecialchars(
            $vybranaMericiNoc ?? '',
            ENT_QUOTES,
            'UTF-8'
        ); ?>"
    >

    <input type="button" value="Nastavit zvolené datum" onClick="this.form.submit();">

</form>


<?php if ($vybranaMericiNoc !== null): ?>
    <p class="aktualni-noc-mereni">
        Aktuální stránka:
        <?php echo (int) $stranka; ?>
        —
        měřicí noc:
        <?php echo htmlspecialchars(
            $vybranaMericiNoc,
            ENT_QUOTES,
            'UTF-8'
        ); ?>
    </p>
<?php endif; ?>


<?php if (count($mericiNoci) === 0): ?>

    <p>Pro vybrané zařízení nejsou dostupná žádná měření.</p>

<?php else: ?>


<?php
$pocetStranek = count($mericiNoci);

// Rozsah stranek kolem aktualni stranky.
$odStranky = max(1, $stranka - 2);
$doStranky = min($pocetStranek, $stranka + 2);

// Pomocna funkce pro sestaveni odkazu.
function odkazNaStranku($sqmId, $cisloStranky)
{
    return 'mereni.php?sqm_id='
        . urlencode($sqmId)
        . '&amp;stranka='
        . $cisloStranky;
}
?>

<nav class="strankovani-mereni" aria-label="Stránkování měření">
    Stránky:

    <?php if ($stranka > 1): ?>
        <a href="<?php echo odkazNaStranku(
            $vybraneSqmId,
            $stranka - 1
        ); ?>">&laquo;</a>
    <?php endif; ?>

    <?php if ($odStranky > 1): ?>

        <a href="<?php echo odkazNaStranku(
            $vybraneSqmId,
            1
        ); ?>">1</a>

        <?php if ($odStranky > 2): ?>
            ...
        <?php endif; ?>

    <?php endif; ?>

    <?php for (
        $i = $odStranky;
        $i <= $doStranky;
        $i++
    ): ?>

        <?php if ($i === $stranka): ?>

            <strong><?php echo $i; ?></strong>

        <?php else: ?>

            <a href="<?php echo odkazNaStranku(
                $vybraneSqmId,
                $i
            ); ?>">
                <?php echo $i; ?>
            </a>

        <?php endif; ?>

    <?php endfor; ?>

    <?php if ($doStranky < $pocetStranek): ?>

        <?php if ($doStranky < $pocetStranek - 1): ?>
            ...
        <?php endif; ?>

        <a href="<?php echo odkazNaStranku(
            $vybraneSqmId,
            $pocetStranek
        ); ?>">
            <?php echo $pocetStranek; ?>
        </a>

    <?php endif; ?>

    <?php if ($stranka < $pocetStranek): ?>
        <a href="<?php echo odkazNaStranku(
            $vybraneSqmId,
            $stranka + 1
        ); ?>">&raquo;</a>
    <?php endif; ?>

</nav>


<h2 class="nadpis2">Záznamy měření</h2>

<?php if (count($mereni) === 0): ?>

    <p>Pro tuto měřicí noc nejsou dostupné žádné záznamy.</p>

<?php else: ?>


<?php
$pocetUpravitelnychMereni = 0;

foreach ($mereni as $zaznam) {
    if (
        $zaznam['USER_id'] !== null &&
        (int)$zaznam['USER_id'] === (int)$userId
    ) {
        $pocetUpravitelnychMereni++;
    }
}
?>



    <form
        id="formular-mereni"
        method="post"
        action="mereni.php"
    >

        <input
            type="hidden"
            name="akce"
            value="ulozit_hromadne"
        >


        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars(
                ziskejCsrfToken(),
                ENT_QUOTES,
                'UTF-8'
            ); ?>"
        >

        <input
            type="hidden"
            name="sqm_id"
            value="<?php echo htmlspecialchars(
                $vybraneSqmId,
                ENT_QUOTES,
                'UTF-8'
            ); ?>"
        >

        <input
            type="hidden"
            name="stranka"
            value="<?php echo (int)$stranka; ?>"
        >


        <input
            type="hidden"
            name="pocet_mereni"
            value="<?php echo (int)$pocetUpravitelnychMereni; ?>"
        >


    </form>

    <div class="ovladani-mereni">
        <a href="uzivatel.php" class="navrat-menu">Návrat do menu</a>
        <button type="submit" form="formular-mereni" class="tlacitko-formulare ulozit-mereni">Uložit všechny změny</button>
    </div>
</div>

<div class="tabulka-mereni-obal">

        <table class="tabulka-mereni">

            <thead>
                <tr>
                    <?php foreach (array_keys($mereni[0]) as $nazev): ?>
                        <th>
                            <?php echo htmlspecialchars(
                                $nazev,
                                ENT_QUOTES,
                                'UTF-8'
                            ); ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($mereni as $zaznam): ?>

                    <?php
                    $muzeUpravit = (
                        $zaznam['USER_id'] !== null &&
                        (int)$zaznam['USER_id'] === (int)$userId
                    );
                    ?>

                    <tr>



                    <?php foreach ($zaznam as $nazev => $hodnota): ?>
                        <td>

                          <?php if ($nazev === 'smer' && $muzeUpravit): ?>

                              <?php
                              $povoleneSmery = array(
                                  '',
                                  'sever',
                                  'vychod',
                                  'jih',
                                  'zapad',
                                  'zenit',
                                  'zenit (displej sever)',
                                  'zenit (displej vychod)',
                                  'zenit (displej jih)',
                                  'zenit (displej zapad)'
                              );
                              ?>



                              <input
                                  type="hidden"
                                  name="puvodni_smer[<?php echo (int)$zaznam['id']; ?>]"
                                  value="<?php echo htmlspecialchars(
                                      (string)($hodnota ?? ''),
                                      ENT_QUOTES,
                                      'UTF-8'
                                  ); ?>"
                                  form="formular-mereni"
                              >


                              <select
                                  name="smer[<?php echo (int)$zaznam['id']; ?>]"
                                  form="formular-mereni"
                              >


                                  <?php foreach ($povoleneSmery as $moznost): ?>
                                      <option
                                          value="<?php echo htmlspecialchars(
                                              $moznost,
                                              ENT_QUOTES,
                                              'UTF-8'
                                          ); ?>"
                                          <?php if ($moznost === (string)$hodnota): ?>
                                              selected
                                          <?php endif; ?>
                                      >
                                          <?php echo htmlspecialchars(
                                              $moznost === '' ? '— nevybráno —' : $moznost,
                                              ENT_QUOTES,
                                              'UTF-8'
                                          ); ?>
                                      </option>
                                  <?php endforeach; ?>
                              </select>



                            <input
                                type="hidden"
                                name="puvodni_vyloucit[<?php echo (int)$zaznam['id']; ?>]"
                                value="<?php echo (int)$zaznam['vyloucit']; ?>"
                                form="formular-mereni"
                            >


                            <?php elseif  ($nazev === 'vyloucit' && $muzeUpravit): ?>

                                <input
                                    type="checkbox"
                                    name="vyloucit[<?php echo (int)$zaznam['id']; ?>]"
                                    value="1"
                                    form="formular-mereni"

                                    <?php if ((int)$hodnota === 1): ?>
                                        checked
                                    <?php endif; ?>
                                >

                            <?php else: ?>

                                <?php echo htmlspecialchars(
                                    $hodnota === null
                                        ? ''
                                        : (string)$hodnota,
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>

                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>


                    </tr>
                <?php endforeach; ?>
            </tbody>

        </table>

</div>

<div class="obsah-920">
    <nav class="strankovani-mereni" aria-label="Stránkování měření">
    Stránky:

    <?php if ($stranka > 1): ?>
        <a href="<?php echo odkazNaStranku(
            $vybraneSqmId,
            $stranka - 1
        ); ?>">&laquo;</a>
    <?php endif; ?>

    <?php if ($odStranky > 1): ?>

        <a href="<?php echo odkazNaStranku(
            $vybraneSqmId,
            1
        ); ?>">1</a>

        <?php if ($odStranky > 2): ?>
            ...
        <?php endif; ?>

    <?php endif; ?>

    <?php for (
        $i = $odStranky;
        $i <= $doStranky;
        $i++
    ): ?>

        <?php if ($i === $stranka): ?>

            <strong><?php echo $i; ?></strong>

        <?php else: ?>

            <a href="<?php echo odkazNaStranku(
                $vybraneSqmId,
                $i
            ); ?>">
                <?php echo $i; ?>
            </a>

        <?php endif; ?>

    <?php endfor; ?>

    <?php if ($doStranky < $pocetStranek): ?>

        <?php if ($doStranky < $pocetStranek - 1): ?>
            ...
        <?php endif; ?>

        <a href="<?php echo odkazNaStranku(
            $vybraneSqmId,
            $pocetStranek
        ); ?>">
            <?php echo $pocetStranek; ?>
        </a>

    <?php endif; ?>

    <?php if ($stranka < $pocetStranek): ?>
        <a href="<?php echo odkazNaStranku(
            $vybraneSqmId,
            $stranka + 1
        ); ?>">&raquo;</a>
    <?php endif; ?>

</nav>
    <div class="ovladani-mereni">
        <a href="uzivatel.php" class="navrat-menu">Návrat do menu</a>
        <button type="submit" form="formular-mereni" class="tlacitko-formulare ulozit-mereni">Uložit všechny změny</button>
    </div>


<?php endif; ?>

<?php endif; ?>

<?php endif; ?>

<?php if (count($zarizeni) === 0 || count($mericiNoci) === 0 || count($mereni) === 0): ?>
    <p class="spodni-navrat"><a href="uzivatel.php" class="navrat-menu">Návrat do menu</a></p>
<?php endif; ?>
</div>

</body>
</html>
