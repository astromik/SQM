<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/stanoviste_sprava.php';
require_once __DIR__ . '/_neverejne/stanoviste_fotografie.php';

// Overeni prihlaseneho uzivatele.
$sessionVyprsela = false;

$userId = overPrihlasenouSession(
    $spojeni,
    $sessionVyprsela
);

if ($userId === null) {
    header(
        'Location: index.php',
        true,
        303
    );
    exit;
}

// Priprava CSRF tokenu.
$csrfToken = ziskejCsrfToken();


// Vychozi hodnoty formulare.
$udaje = array(
    'stanoviste_nazev' => '',
    'geo_lat' => '',
    'geo_lon' => '',
    'geo_alt' => '',
    'polomer_m' => '50',
    'fotografie' => '',
    'html_popis' => ''
);

$zprava = '';

// Zpracovani odeslaneho formulare.
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['zalozit_stanoviste'])
) {
    // Kontrola CSRF tokenu.
    $odeslanyToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($odeslanyToken) ||
        !hash_equals($csrfToken, $odeslanyToken)
    ) {
        http_response_code(403);
        exit('Neplatny bezpecnostni token formulare.');
    }

    // Nacteni odeslanych udaju.
    foreach ($udaje as $pole => $vychoziHodnota) {
        $udaje[$pole] = $_POST[$pole] ?? '';
    }

    try {
        // Kontrola pripadne nahrane fotografie.
        $fotografieSoubor = null;

        if (isset($_FILES['fotografie_soubor'])) {

            $nahranySoubor = $_FILES['fotografie_soubor'];

            if (
                !is_array($nahranySoubor) ||
                !isset($nahranySoubor['error']) ||
                  !is_int($nahranySoubor['error'])
              ) {
                  throw new InvalidArgumentException(
                      'Neplatne udaje nahravane fotografie.'
                  );
              }

              if ($nahranySoubor['error'] !== UPLOAD_ERR_NO_FILE) {

                  $fotografieSoubor = $nahranySoubor;

                  overNahranouFotografiiStanoviste(
                      $fotografieSoubor
                  );

                  // Nahrany soubor ma prednost pred zadanou URL.
                  // URL se doplni az po ulozeni fotografie.
                  $udaje['fotografie'] = '';
              }
          }
        // Zalozeni stanoviste.
        // Funkce soucasne zaznamena pozadavek na prepocet.
        $skupina = zalozStanoviste(
            $spojeni,
            $userId,
            $udaje
        );

        // Priznak neuspesneho ulozeni fotografie.
        $chybaFotografie = false;

        // Ulozeni fotografie noveho stanoviste.
        if ($fotografieSoubor !== null) {
            try {
                $urlFotografie = ulozFotografiiStanoviste(
                    $fotografieSoubor,
                    (int) $skupina
                );

                upravFotografiiStanoviste(
                    $spojeni,
                    (int) $userId,
                    (int) $skupina,
                    $urlFotografie
                );

            } catch (Throwable $e) {
                error_log(
                    'SQM: Chyba ulozeni fotografie noveho stanoviste: ' .
                    $e->getMessage()
                );

                // Stanoviste uz bylo zalozeno.
                // Chyba fotografie nesmi vyvolat nove zalozeni.
                $chybaFotografie = true;
            }
        }

        // Zpracovani pozadavku na prepocet mereni.
        try {
            zpracujPozadavekPrepocetStanovist(
                $spojeni,
                $userId
            );

        } catch (Throwable $e) {
            error_log(
                'SQM: Chyba prepocetu po zalozeni stanoviste: ' .
                $e->getMessage()
            );

            // Stanoviste zustava ulozene.
            // Pozadavek na prepocet zustava v databazi.
        }

        // Presmerovani na detail noveho stanoviste.
        $urlPresmerovani =
            'stanoviste_detail.php?skupina=' .
            (int) $skupina .
            '&zalozeno=1';

        if ($chybaFotografie) {
            $urlPresmerovani .= '&chyba_fotografie=1';
        }

        header(
            'Location: ' . $urlPresmerovani,
            true,
            303
        );
        exit;

    } catch (InvalidArgumentException $e) {
        // Chybne zadane udaje.
        $zprava = $e->getMessage();

    } catch (Throwable $e) {
        error_log(
            'SQM: Chyba zalozeni stanoviste: ' .
            $e->getMessage()
        );

        $zprava = 'Zalozeni stanoviste se nepodarilo dokoncit.';
    }

}



header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

?>

<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nové stanoviště</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>

<div class="obsah-920 nove-stanoviste">

    <h1 class="nadpis1">Založení nového stanoviště</h1>

    <?php if ($zprava !== ''): ?>
        <p class="upozorneni" role="alert">
            <?php echo htmlspecialchars(
                $zprava,
                ENT_QUOTES,
                'UTF-8'
            ); ?>
        </p>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars(
                $csrfToken,
                ENT_QUOTES,
                'UTF-8'
            ); ?>"
        >

        <h2 class="nadpis2">Základní údaje</h2>

        <div class="stanoviste-pole">
            <label for="stanoviste_nazev">Název stanoviště:</label>
            <input
                type="text"
                id="stanoviste_nazev"
                name="stanoviste_nazev"
                maxlength="50"
                value="<?php echo htmlspecialchars(
                    (string) $udaje['stanoviste_nazev'],
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
                required
            >
        </div>

        <div class="stanoviste-souradnice">

            <div class="stanoviste-pole">
                <label for="geo_lat">Zeměpisná šířka:</label>
                <input
                    type="text"
                    id="geo_lat"
                    name="geo_lat"
                    value="<?php echo htmlspecialchars(
                        (string) $udaje['geo_lat'],
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>"
                    required
                >
            </div>

            <div class="stanoviste-pole">
                <label for="geo_lon">Zeměpisná délka:</label>
                <input
                    type="text"
                    id="geo_lon"
                    name="geo_lon"
                    value="<?php echo htmlspecialchars(
                        (string) $udaje['geo_lon'],
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>"
                    required
                >
            </div>

            <div class="stanoviste-pole">
                <label for="geo_alt">Nadmořská výška (m):</label>
                <input
                    type="number"
                    id="geo_alt"
                    name="geo_alt"
                    value="<?php echo htmlspecialchars(
                        (string) $udaje['geo_alt'],
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>"
                    required
                >
            </div>

        </div>

        <div class="stanoviste-pole">
            <label for="polomer_m">
                Poloměr přiřazování měření (m):
            </label>
            <input
                type="number"
                id="polomer_m"
                name="polomer_m"
                value="<?php echo htmlspecialchars(
                    (string) $udaje['polomer_m'],
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
                required
            >
        </div>

        <h2 class="nadpis2">Fotografie stanoviště</h2>

        <p>
            Fotografii můžete zadat pomocí URL,
            nebo ji nahrát přímo ze svého počítače.
        </p>

        <div class="stanoviste-pole">
            <label for="fotografie">
                URL fotografie (JPG/JPEG):
            </label>
            <input
                type="text"
                id="fotografie"
                name="fotografie"
                value="<?php echo htmlspecialchars(
                    (string) $udaje['fotografie'],
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
            >
        </div>

        <div class="stanoviste-pole">
            <span>                Nahrát vlastní fotografii (JPEG):</span><br>
            <input
                type="file"
                id="fotografie_soubor"
                name="fotografie_soubor"
                accept=".jpg,.jpeg,image/jpeg"
            >
            <p class="stanoviste-napoveda">
                Maximální datový objem: 4 MiB.<br>
                Maximální rozměry: 6000 × 500 pixelů.<br>
                Pokud zadáte URL i vyberete soubor,
                přednost má nahraný soubor.
            </p>
        </div>

        <h2 class="nadpis2">Popis stanoviště</h2>

        <div class="stanoviste-pole">
            <label for="html_popis">
                HTML popis stanoviště:<br>
                <div class="stanoviste-napoveda">Povolené značky jsou pouze &lt;B&gt;&lt;/B&gt;, &lt;P&gt;&lt;/P&gt; a &lt;A&gt;&lt;/A&gt;</div>
            </label>
            <textarea
                id="html_popis"
                name="html_popis"
                rows="10"
            ><?php echo htmlspecialchars(
                (string) $udaje['html_popis'],
                ENT_QUOTES,
                'UTF-8'
            ); ?></textarea>
        </div>

        <div class="stanoviste-potvrzeni">
            <button
                type="submit"
                name="zalozit_stanoviste"
                class="tlacitko-formulare"
            >
                Založit stanoviště
            </button>
        </div>

            <span class="stanoviste-napoveda-mapy">
                Založené stanoviště není možné smazat. <br>
                Je ale možné později měnit všechny jeho parametry, nebo ho "vypnout" zadáním poloměru na 0m.</span>


    </form>

    <p class="spodni-navrat">
        <a href="stanoviste.php" class="navrat-menu">
            Zpět na seznam stanovišť
        </a>
    </p>

</div>

</body>
</html>
