<?php
/**
 * skupina.php
 *
 * Krok 3 (část 3): určení hodnoty sloupce "skupina" na základě časových
 * odstupů mezi měřeními (sloupec "sek_1970").
 *
 * Pravidla:
 *   - nový import souboru vždy začíná novou skupinou (MAX(skupina) v DB + 1)
 *   - uvnitř souboru se skupina zvyšuje o 1, kdykoli je mezera mezi dvěma
 *     po sobě jdoucími měřeními delší než 5 minut (300 s)
 *
 * priraditSkupiny() předpokládá, že záznamy dostane ve vzestupném
 * chronologickém pořadí (tak, jak jsou normálně v CSV souboru). Protože
 * teoreticky může dojít k ručnímu přenastavení RTC v přístroji a tím
 * k porušení časové posloupnosti, je tu navíc zkontrolujChronologickyPoradek() -
 * ta se má zavolat PŘED priraditSkupiny() a při nálezu problému import
 * zastavit (oprava pak musí proběhnout ručně v CSV souboru nebo v databázi).
 *
 * zjistiPocatecniSkupinu() je jediné místo, kde se v tomhle souboru sahá
 * do databáze (přes mysqli) - zjistí, jakým číslem skupiny se má nový
 * import začít.
 */

declare(strict_types=1);

const SKUPINA_MEZERA_S = 5 * 60;   // 5 minut v sekundách

/**
 * Zkontroluje, že jsou hodnoty sek_1970 seřazené vzestupně (čas jde stále
 * dopředu, případně zůstává stejný - dvě měření mohou spadnout do stejné
 * sekundy). Za normálního provozu k porušení nedochází, ale teoreticky může
 * (ruční přenastavení RTC v přístroji), a spoléhat se na to naslepo by mohlo
 * pokazit navazující výpočet skupin.
 *
 * @param int[] $casySek1970  hodnoty sek_1970 v pořadí, v jakém jdou v CSV souboru
 * @return array  seznam nalezených problémů; každý prvek obsahuje index a
 *                hodnotu předchozího i aktuálního záznamu. Prázdné pole = v pořádku.
 */
function zkontrolujChronologickyPoradek(array $casySek1970): array
  {
    $chyby          = [];
    $predchoziCas   = null;
    $predchoziIndex = null;

    foreach ($casySek1970 as $index => $cas)
      {
        if ($predchoziCas !== null && $cas < $predchoziCas) 
          {
            $chyby[] = [
                'index'           => $index,          // pořadí (0, 1, 2, ...) záznamu, kde nastal problém
                'predchozi_index' => $predchoziIndex,
                'cas'             => $cas,
                'predchozi_cas'   => $predchoziCas,
                'rozdil_s'        => $cas - $predchoziCas,   // záporné číslo = skok zpátky v čase
            ];
          }
        $predchoziCas   = $cas;
        $predchoziIndex = $index;
      }
    return $chyby;
  }

/**
 * Rezervuje nove jedinecne cislo merici skupiny.
 *
 * Funkce musi byt volana uvnitr databazove transakce.
 * Pri rollbacku se rezervace zrusi.
 *
 * Vraci identifikator nove skupiny.
 */
function rezervujMericiSkupinu(mysqli $spojeni): int
{
    $sql = 'INSERT INTO SQM_merici_skupiny () VALUES ()';

    if (!mysqli_query($spojeni, $sql)) {
        throw new RuntimeException(
            'Nepodarilo se rezervovat merici skupinu: '
            . mysqli_error($spojeni)
        );
    }

    return (int) mysqli_insert_id($spojeni);
}

/**
 * Priradi zaznamum jedinecna cisla mericich skupin.
 *
 * Nova skupina zacina na zacatku souboru a vzdy,
 * kdyz je mezera mezi merenimi delsi nez 300 sekund.
 *
 * Funkce musi byt volana uvnitr databazove transakce.
 *
 * @param mysqli $spojeni Databazove spojeni
 * @param array $casySek1970 Chronologicky serazene casy
 * @return array Cisla skupin pro jednotlive zaznamy
 */
function priraditSkupiny(
    mysqli $spojeni,
    array $casySek1970
): array {
    $vysledek = [];
    $predchoziCas = null;
    $aktualniSkupina = null;

    foreach ($casySek1970 as $index => $cas) {

        if (
            $predchoziCas === null ||
            ($cas - $predchoziCas) > SKUPINA_MEZERA_S
        ) {
            $aktualniSkupina = rezervujMericiSkupinu($spojeni);
        }

        $vysledek[$index] = $aktualniSkupina;
        $predchoziCas = $cas;
    }

    return $vysledek;
}
