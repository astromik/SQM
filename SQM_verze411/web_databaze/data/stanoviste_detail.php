<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/stanoviste_sprava.php';
require_once __DIR__ . '/_neverejne/stanoviste_fotografie.php';

// Overeni prihlaseni uzivatele.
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

// Overeni identifikatoru skupiny z URL.
$skupina = filter_input(
    INPUT_GET,
    'skupina',
    FILTER_VALIDATE_INT,
    array(
        'options' => array(
            'min_range' => 1
        )
    )
);

if ($skupina === false || $skupina === null) {
    http_response_code(400);
    exit('Neplatny identifikator stanoviste.');
}

// Nacteme pouze stanoviste prihlaseneho uzivatele.
$seznam = nactiStanovisteUzivatele(
    $spojeni,
    $userId
);

// Vyhledame pozadovanou skupinu.
$stanoviste = null;

foreach ($seznam as $polozka) {
    if (
        (int) $polozka['stanoviste_skupina']
        === (int) $skupina
    ) {
        $stanoviste = $polozka;
        break;
    }
}

// Cizi nebo neexistujici stanoviste nezobrazime.
if ($stanoviste === null) {
    http_response_code(404);
    exit('Stanoviste nebylo nalezeno.');
}

$pocet_skupin_mereni = spoctiSkupiny($spojeni, $skupina);

// Zpracovani odeslaneho formulare.
$zprava = '';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['ulozit_stanoviste'])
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

    // Zapamatujeme si puvodni URL fotografie.
    // Pozdeji ji pouzijeme pro rozliseni zmen.
    $puvodniFotografie = (string) (
        $stanoviste['fotografie'] ?? ''
    );

    // Priprava udaju z formulare.
    $udaje = array(
        'stanoviste_nazev' => $_POST['stanoviste_nazev'] ?? null,
        'geo_lat' => $_POST['geo_lat'] ?? null,
        'geo_lon' => $_POST['geo_lon'] ?? null,
        'geo_alt' => $_POST['geo_alt'] ?? null,
        'polomer_m' => $_POST['polomer_m'] ?? null,
        'fotografie' => $_POST['fotografie'] ?? null,
        'html_popis' => $_POST['html_popis'] ?? null
    );

    // Zjistime, zda se zmenil nektery udaj stanoviste
    // krome fotografie.
    $zmenenyUdaje = false;

    foreach ($udaje as $pole => $hodnota) {

        if ($pole === 'fotografie') {
            continue;
        }

        if (
            !array_key_exists($pole, $stanoviste) ||
            !is_scalar($hodnota) ||
            (string) $hodnota !== (string) $stanoviste[$pole]
        ) {
            $zmenenyUdaje = true;
            break;
        }
    }


    // Zjistime, zda uzivatel vybral soubor fotografie.
    $nahravanaFotografie = (
        isset($_FILES['fotografie_soubor']) &&
        is_array($_FILES['fotografie_soubor']) &&
        isset($_FILES['fotografie_soubor']['error']) &&
        $_FILES['fotografie_soubor']['error'] !== UPLOAD_ERR_NO_FILE
    );

    try {

        // Pred nahranim fotografie overime opravneni.
        if ($nahravanaFotografie) {
            overOpravneniFotografieStanoviste(
                $spojeni,
                $userId,
                (int) $skupina
            );

        // Overime format, velikost a rozmery fotografie.
        overNahranouFotografiiStanoviste(
            $_FILES['fotografie_soubor']
        );

        }

        if ($nahravanaFotografie) {

          // Ulozime overenou fotografii na server.
          $urlNoveFotografie = ulozFotografiiStanoviste(
              $_FILES['fotografie_soubor'],
              (int) $skupina
          );

          // Nahrana fotografie ma prednost pred URL z formulare.
          $udaje['fotografie'] = $urlNoveFotografie;

          // Pokud se ostatni udaje nezmenily,
          // aktualizujeme pouze fotografii bez prepocetu.
          if (!$zmenenyUdaje) {

              upravFotografiiStanoviste(
                  $spojeni,
                  $userId,
                  (int) $skupina,
                  $urlNoveFotografie
              );

          } else {

              // Pri zmene ostatnich udaju zachovame
              // dosavadni synchronizaci a prepocet.
              upravStanovisteAPrepocitej(
                  $spojeni,
                  $userId,
                  $skupina,
                  $udaje
              );
          }
        } else {

            // Zjistime, zda se zmenila URL fotografie.
            $zmenenaFotografie = (
                is_string($udaje['fotografie']) &&
                $udaje['fotografie'] !== $puvodniFotografie
            );

            if (!$zmenenyUdaje && $zmenenaFotografie) {

                // Zmena pouze URL fotografie - bez prepocetu.
                upravFotografiiStanoviste(
                    $spojeni,
                    $userId,
                    (int) $skupina,
                    $udaje['fotografie']
                );

            } elseif ($zmenenyUdaje) {

                // Zmena ostatnich udaju stanoviste.
                upravStanovisteAPrepocitej(
                    $spojeni,
                    $userId,
                    $skupina,
                    $udaje
                );
            }

            // Pokud se nic nezmenilo, neni potreba zapis.
        }

        // Presmerovani po uspesnem ulozeni.
        header(
            'Location: stanoviste_detail.php?skupina=' .
            (int) $skupina .
            '&ulozeno=1',
            true,
            303
        );
        exit;


    } catch (InvalidArgumentException $e) {
        $zprava = $e->getMessage();

        // Zachovame hodnoty odeslaneho formulare.
        foreach ($udaje as $pole => $hodnota) {
            if (
                array_key_exists($pole, $stanoviste) &&
                is_string($hodnota)
            ) {
                $stanoviste[$pole] = $hodnota;
            }
        }

    } catch (Throwable $e) {

        error_log(
            'SQM: Chyba upravy stanoviste: ' .
            $e->getMessage()
        );

        $zprava = 'Upravu stanoviste se nepodarilo dokoncit.';
    }
}

// Zakaz ukladani stranky do cache.
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail stanoviště</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">

<!-- Leaflet - mapova knihovna -->
<link rel="stylesheet" href="leaflet/leaflet.css">

<script src="leaflet/leaflet.js"></script>


</head>
<body>
<div class="obsah-920 detail-stanoviste">
<h1 class="nadpis1">Detail stanoviště</h1>

<?php if (isset($_GET['ulozeno']) && $_GET['ulozeno'] === '1'): ?>
    <p role="status">Stanoviště bylo úspěšně upraveno.</p>
<?php endif; ?>

<?php if (isset($_GET['zalozeno']) && $_GET['zalozeno'] === '1'): ?>
    <p role="status">Stanoviště bylo úspěšně založeno.</p>
<?php endif; ?>

<?php if (
    isset($_GET['chyba_fotografie']) &&
    $_GET['chyba_fotografie'] === '1'
): ?>
    <p class="upozorneni" role="alert">
        Stanoviště bylo založeno, ale fotografii
        se nepodařilo uložit.
        Fotografii můžete nahrát dodatečně
        pomocí tlačítka "Upravit stanoviště".
    </p>
<?php endif; ?>
<table border='0'>
<tbody>
    <tr><th scope="row" align='left'><strong>Skupina:</strong></th><td><?php echo (int) $stanoviste['stanoviste_skupina']; ?></td><td rowspan='7' valign='bottom'>
<?php 
echo "<a href='https://www.google.com/maps?q=" . $stanoviste['geo_lat'] . "," . $stanoviste['geo_lon'] . "&t=k' target='_blank'>
         <img src='pic/mapa.svg' width='50' height='50' alt='Zobrazit na mapě'></a>";
?>
</TD></tr>
    <tr><th scope="row" align='left'><strong>Název:</strong></th><td><?php
        echo htmlspecialchars(
            $stanoviste['stanoviste_nazev'],
            ENT_QUOTES,
            'UTF-8'
        );
    ?></td></tr>


    <tr>
        <th scope="row" align="left">
            <strong>Založeno:</strong>
        </th>
        <td>
            <?php
            if (!empty($stanoviste['datum_vytvoreni'])) {
                $utcTime = new DateTimeImmutable(
                    $stanoviste['datum_vytvoreni'],
                    new DateTimeZone('UTC')
                );

                $localTime = $utcTime->setTimezone(
                    new DateTimeZone('Europe/Prague')
                );

                echo htmlspecialchars(
                    $localTime->format('d.m.Y'),
                    ENT_QUOTES,
                    'UTF-8'
                );
            } else {
                echo 'Neuvedeno';
            }
            ?>
        </td>
    </tr>

    <tr>
        <th scope="row" align="left">
            <strong>Poslední úprava:</strong>
        </th>
        <td>
            <?php
            if (!empty($stanoviste['posledni_aktualizace'])) {
                $utcTime = new DateTimeImmutable(
                    $stanoviste['posledni_aktualizace'],
                    new DateTimeZone('UTC')
                );

                $localTime = $utcTime->setTimezone(
                    new DateTimeZone('Europe/Prague')
                );

                echo htmlspecialchars(
                    $localTime->format('d.m.Y H:i'),
                    ENT_QUOTES,
                    'UTF-8'
                );
            } else {
                echo 'Neuvedeno';
            }
            ?>
        </td>
    </tr>

    <tr>
        <th scope="row" align="left">
            <strong>Počet skupin měření:</strong>
        </th>
        <td>
            <?php
              echo "&nbsp;&nbsp;" . $pocet_skupin_mereni;
            ?>
        </td>
    </tr>





    <tr><th scope="row" align='left'><strong>Zeměpisná šířka:</strong></th><td><?php echo htmlspecialchars(
        (string) $stanoviste['geo_lat'],
        ENT_QUOTES,
        'UTF-8'
    ); ?></td></tr>
    <tr><th scope="row" align='left'><strong>Zeměpisná délka:</strong></th><td><?php echo htmlspecialchars(
        (string) $stanoviste['geo_lon'],
        ENT_QUOTES,
        'UTF-8'
    ); ?></td></tr>
    <tr><th scope="row" align='left'><strong>Nadmořská výška:</strong></th><td><?php echo (int) $stanoviste['geo_alt']; ?> m</td></tr>
    <tr><th scope="row" align='left'><strong>Poloměr stanoviště:</strong></th><td><?php echo (int) $stanoviste['polomer_m']; ?> m</td></tr>
</tbody>
</table>

<hr>
<h2 class="nadpis2">Popis stanoviště</h2>

<?php if (!empty($stanoviste['html_popis'])): ?>

    <div>
        <?php
            // HTML bylo ocisteno pri ukladani stanoviste.
            echo $stanoviste['html_popis'];
        ?>
    </div>

<?php else: ?>

    <p><i>Popis stanoviště není vyplněn.</i></p>

<?php endif; ?>


<?php
    $fotografie = trim(
        (string) ($stanoviste['fotografie'] ?? '')
    );

    // Povolime pouze absolutni HTTP a HTTPS adresy. 
    $platnaFotografie = overUrlFotografie($fotografie);
?>

<?php if ($fotografie !== '' && $platnaFotografie): ?>

    <hr>

<h2 class="nadpis2">Fotografie stanoviště</h2>

<?php
    $urlFotografie = $fotografie;

    $urlFotografie .= (
        strpos($urlFotografie, '?') === false
        ? '?'
        : '&'
    ) . 'v=' . time();

    $bezpecnaUrl = htmlspecialchars(
        $urlFotografie,
        ENT_QUOTES,
        'UTF-8'
    );
?>

<p class="obal-fotografie">
    <a href="<?= $bezpecnaUrl ?>" target="_blank" rel="noopener">
        <img
            src="<?= $bezpecnaUrl ?>"
            alt="Fotografie stanoviště"
            class="fotografie-stanoviste"
        >
    </a>
</p>

<?php endif; ?>


<p class="akce-stanoviste">
    <a class="tlacitko-formulare odkaz-tlacitko" href="stanoviste_detail.php?skupina=<?php
        echo (int) $stanoviste['stanoviste_skupina'];
    ?>&amp;upravit=1">Upravit stanoviště</a>
</p>

<?php if (
    (isset($_GET['upravit']) && $_GET['upravit'] === '1') ||
    $zprava !== ''
): ?>
    <h2 class="nadpis2">Úprava stanoviště</h2>

    <?php if ($zprava !== ''): ?>
        <p style="color: red;">
            <?php echo htmlspecialchars(
                $zprava,
                ENT_QUOTES,
                'UTF-8'
            ); ?>
        </p>
    <?php endif; ?>


    <form method="post" enctype="multipart/form-data" class="formular-detail-stanoviste">

      <input
          type="hidden"
          name="csrf_token"
          value="<?php echo htmlspecialchars(
              $csrfToken,
              ENT_QUOTES,
              'UTF-8'
          ); ?>"
      >

<div class="stanoviste-rozlozeni-mapy">

    <div class="stanoviste-udaje-editace">

        <p>
            <label>Název stanoviště:<br>
                <input type="text"
                       name="stanoviste_nazev"
                       maxlength="50"
                       required
                       value="<?php echo htmlspecialchars(
                           $stanoviste['stanoviste_nazev'],
                           ENT_QUOTES,
                           'UTF-8'
                       ); ?>">
            </label>
        </p>

        <p>
            <label>Zeměpisná šířka:<br>
                <input type="text"
                       name="geo_lat"
                       required
                       value="<?php echo htmlspecialchars(
                           (string) $stanoviste['geo_lat'],
                           ENT_QUOTES,
                           'UTF-8'
                       ); ?>">
            </label>
        </p>

        <p>
            <label>Zeměpisná délka:<br>
                <input type="text"
                       name="geo_lon"
                       required
                       value="<?php echo htmlspecialchars(
                           (string) $stanoviste['geo_lon'],
                           ENT_QUOTES,
                           'UTF-8'
                       ); ?>">
            </label>
        </p>

        <p>
            <label>Nadmořská výška (m):<br>
                <input type="number"
                       name="geo_alt"
                       required
                       value="<?php echo (int) $stanoviste['geo_alt']; ?>">
            </label>
        </p>

        <p>
            <label>Poloměr přiřazování měření <br><span class="stanoviste-napoveda-mapy">(10 až 200m)</span>:<br>
                <input type="number"
                       name="polomer_m"
                       required
                       value="<?php echo (int) $stanoviste['polomer_m']; ?>">
            </label>
            <br><span class="stanoviste-napoveda-mapy">
                Zadáním poloměru 0m se stanoviště vypne.<br>
                Nebude se pak přiřazovat žádnému měření.
            </span>

        </p>

    </div>

        <div class="stanoviste-obal-mapy">

            <div id="mapa-stanoviste"></div>

            <p class="stanoviste-napoveda-mapy">
                Polohu stanoviště můžete změnit kliknutím
                do mapy nebo přetažením značky.
            </p>

        </div>

    </div>

        <p>
            <label>URL fotografie:<br>
                <input type="text"
                       name="fotografie"
                       size="70"
                       value="<?php echo htmlspecialchars(
                           (string) ($stanoviste['fotografie'] ?? ''),
                           ENT_QUOTES,
                           'UTF-8'
                       ); ?>">
            </label>
        </p>

        <p>
            <span>Nahrát vlastní fotografii (JPEG):</span>
            <br>
            <input
                type="file"
                name="fotografie_soubor"
                accept=".jpg,.jpeg,image/jpeg"
                aria-label="Nahrát vlastní fotografii (JPEG)"
            >
           <div class="stanoviste-pole">
            <p class="stanoviste-napoveda">
                Maximální datový objem: 4 MiB.<br>
                Maximální rozměry: 6000 × 500 pixelů.<br>
                Pokud zadáte URL i vyberete soubor,
                přednost má nahraný soubor.
            </p>
           </div>
        </p>

        <p class="stanoviste-pole">
            <label>HTML popis stanoviště:<br>
                <div class="stanoviste-napoveda">Povolené značky jsou pouze &lt;B&gt;&lt;/B&gt;, &lt;P&gt;&lt;/P&gt; a &lt;A&gt;&lt;/A&gt;</div>

<textarea name="html_popis" rows="10" cols="70"><?php echo htmlspecialchars((string) ($stanoviste['html_popis'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
            </label>
        </p>

        <p class="ulozit-stanoviste">
            <button class="tlacitko-formulare" type="submit" name="ulozit_stanoviste">
                Uložit změny
            </button>
        </p>

    </form>

    <script>

    // Inicializace mapy.
    const mapaStanoviste = L.map(
        'mapa-stanoviste',
        {
            doubleClickZoom: false
        }
    );

    // Odkazy na formularova pole souradnic.
    const poleLat = document.querySelector('input[name="geo_lat"]');
    const poleLon = document.querySelector('input[name="geo_lon"]');
    const polePolomer = document.querySelector('input[name="polomer_m"]');

    // Nacteni aktualnich souradnic stanoviste.
    const geoLat = Number(poleLat.value.trim().replace(',', '.'));
    const geoLon = Number(poleLon.value.trim().replace(',', '.'));

    // Kontrola platnosti souradnic.
    const platneSouradnice =
        poleLat.value.trim() !== '' &&
        poleLon.value.trim() !== '' &&
        Number.isFinite(geoLat) &&
        Number.isFinite(geoLon) &&
        geoLat >= -90 && geoLat <= 90 &&
        geoLon >= -180 && geoLon <= 180;

    // Vychozi poloha a meritko mapy.
    const polohaStanoviste = platneSouradnice
        ? [geoLat, geoLon]
        : [49.8, 15.5];

    mapaStanoviste.setView(
        polohaStanoviste,
        platneSouradnice ? 16 : 7
    );
    // Mapove podklady OpenStreetMap.
    L.tileLayer(
        'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }
    ).addTo(mapaStanoviste);

    // Graficke meritko mapy.
    L.control.scale({
        position: 'bottomleft',
        metric: true,
        imperial: false,
        maxWidth: 150
    }).addTo(mapaStanoviste);

    // Znacka pozorovaciho stanoviste (s moznosti pretahovani). 
    const znackaStanoviste = L.marker(
        polohaStanoviste,
        {
            draggable: true
        }
    );

    if (platneSouradnice) {
        znackaStanoviste.addTo(mapaStanoviste);
    }

    // Kruh oblasti prirazovani mereni.
    const kruhStanoviste = L.circle(
        polohaStanoviste,
        {
            radius: 0,
            color: '#3388ff',
            weight: 2,
            opacity: 0.8,
            fillColor: '#3388ff',
            fillOpacity: 0.15,
            interactive: false
        }
    );


  // Aktualizace polohy a polomeru kruhu.
  function aktualizujKruhStanoviste() {

      const polomer = polePolomer.valueAsNumber;

      // Kontrola platnosti polomeru a existence znacky.
      if (
          !Number.isFinite(polomer) ||
          polomer <= 0 ||
          !mapaStanoviste.hasLayer(znackaStanoviste)
      ) {
          if (mapaStanoviste.hasLayer(kruhStanoviste)) {
              mapaStanoviste.removeLayer(kruhStanoviste);
          }

          return;
      }

      // Aktualizace stredu a polomeru kruhu.
      kruhStanoviste.setLatLng(
          znackaStanoviste.getLatLng()
      );

      kruhStanoviste.setRadius(polomer);

      // Pripadne pridani kruhu do mapy.
      if (!mapaStanoviste.hasLayer(kruhStanoviste)) {
          kruhStanoviste.addTo(mapaStanoviste);
      }
  }

  // Prvotni vykresleni kruhu.
  aktualizujKruhStanoviste();

  // Aktualizace polohy znacky a formularovych poli.
  function nastavPolohuStanoviste(latlng) {

      // Presun znacky.
      znackaStanoviste.setLatLng(latlng);

      // Pripadne pridani dosud nezobrazene znacky.
      if (!mapaStanoviste.hasLayer(znackaStanoviste)) {
          znackaStanoviste.addTo(mapaStanoviste);
      }

      // Aktualizace formularovych poli.
      poleLat.value = latlng.lat.toFixed(6);
      poleLon.value = latlng.lng.toFixed(6);

      // Aktualizace kruhu.
      aktualizujKruhStanoviste();
  }

    // Zmena polohy kliknutim do mapy.
    mapaStanoviste.on('click', function (e) {
        nastavPolohuStanoviste(e.latlng);
    });

    // Zmena polohy pretazenim znacky.
    znackaStanoviste.on('dragend', function () {
        nastavPolohuStanoviste(
            znackaStanoviste.getLatLng()
        );
    });


  // Aktualizace mapy podle rucne zadanych souradnic.
  function aktualizujMapuZeFormulare() {

      const textLat = poleLat.value.trim().replace(',', '.');
      const textLon = poleLon.value.trim().replace(',', '.');

      const lat = Number(textLat);
      const lon = Number(textLon);

      // Kontrola platnosti zadanych souradnic.
      if (
          textLat === '' ||
          textLon === '' ||
          !Number.isFinite(lat) ||
          !Number.isFinite(lon) ||
          lat < -90 || lat > 90 ||
          lon < -180 || lon > 180
      ) {
          return;
      }

      const novaPoloha = L.latLng(lat, lon);

      // Presun znacky.
      znackaStanoviste.setLatLng(novaPoloha);

      // Pripadne pridani dosud nezobrazene znacky.
      if (!mapaStanoviste.hasLayer(znackaStanoviste)) {
          znackaStanoviste.addTo(mapaStanoviste);
      }

      // Vycentrovani mapy pri zachovani meritka.
      mapaStanoviste.panTo(novaPoloha);

      // Aktualizace kruhu.
      aktualizujKruhStanoviste();
  }

    // Sledovani rucnich zmen souradnic.
    poleLat.addEventListener(
        'change',
        aktualizujMapuZeFormulare
    );

    poleLon.addEventListener(
        'change',
        aktualizujMapuZeFormulare
    );

    // Plynuly presun kruhu pri tazeni znacky.
    znackaStanoviste.on('drag', function () {
        aktualizujKruhStanoviste();
    });

    // Sledovani zmen polomeru ve formulari.
    polePolomer.addEventListener(
        'input',
        aktualizujKruhStanoviste
    );

    // Ochrana pred nechtenym odeslanim formulare.
    const formularStanoviste = document.querySelector(
        '.formular-detail-stanoviste'
    );

    formularStanoviste.addEventListener('keydown', function (e) {

        if (
            e.key === 'Enter' &&
            e.target.tagName === 'INPUT' &&
            (
                e.target.type === 'text' ||
                e.target.type === 'number'
            )
        ) {
            e.preventDefault();
            e.target.blur();
        }

    });

    </script>

<?php endif; ?>


<hr>
<p><a class="navrat-menu" href="stanoviste.php">Zpět na seznam stanovišť</a></p>
</div>
</body>
</html>
