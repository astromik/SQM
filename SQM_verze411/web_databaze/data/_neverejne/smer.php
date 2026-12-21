<?php
/**
 * smer.php
 *
 * Krok 3 (část 1): určení hodnoty sloupce "smer" na základě azimutu a náklonu.
 *
 * Ideální hodnoty měření:
 *   - světové strany: náklon 60°, azimut 0/90/180/270°  (sever/východ/jih/západ)
 *   - zenit:          náklon 90°
 *
 * Tolerance: +/- 10° od ideální hodnoty (pro náklon i pro azimut).
 * Když se do tolerance nevejde, směr se považuje za nerozpoznatelný -> "".
 *
 * V zenitu (náklon 80°-100°) může být naměřený náklon i > 90° - to je v pořádku,
 * do tolerance stále spadá. Pokud navíc azimut odpovídá (+/- 10°) některé
 * světové straně, doplní se do závorky, na jaký displej se měřilo,
 * např. "zenit (displej sever)". Když azimut neodpovídá žádné světové straně,
 * vrací se jen "" (i když je náklon v zenitové toleranci).
 */

declare(strict_types=1);

const SMER_TOLERANCE_STUPNE = 10.0;   // +/- tolerance u azimutu i náklonu
const SMER_NAKLON_STRANY    = 60.0;  // ideální náklon pro světové strany

/**
 * Určí textový popis směru pro sloupec "smer" na základě azimutu a náklonu.
 *
 * @param int $azimut  azimut ve stupních (0°-360°, případně i mimo rozsah - normalizuje se)
 * @param float $naklon  náklon ve stupních (u zenitu může být i > 90°)
 * @return string        "sever" / "východ" / "jih" / "západ" / "zenit (displej ...)" / ""
 */
function urcitSmer(int $azimut, float $naklon): string
{
    $tol = SMER_TOLERANCE_STUPNE;

    // Odstraneni znacky nestabilniho azimutu.
    // Hodnoty 0-359 jsou stabilni.
    // Hodnoty 500-859 obsahuji znacku nestability.

    if ($azimut >= 500 && $azimut <= 859) {
        $azimut -= 500;
    }

    // Kontrola platneho rozsahu azimutu.
    if ($azimut < 0 || $azimut > 359) {
        return '';
    }

    // je náklon v toleranci pro zenit, nebo pro světovou stranu?
    $jeZenit  = ($naklon >= 90.0 - $tol && $naklon <= 90.0 + $tol);
    $jeStrana = (abs($naklon - SMER_NAKLON_STRANY) <= $tol);

    // náklon nesedí ani na jednu variantu -> směr nelze rozpoznat
    if (!$jeZenit && !$jeStrana)
      {
        return '';
      }

    // Kdyz se meri v zenitu, kompas udava smer spodni strany krabicky.
    // Do databaze se ale ma zapsat smer horni strany krabicky (smer displeje)
    // Proto se pri mereni v zenitu azimut pootoci o 180° a z nej se pak teprve urcuje '$svetovaStrana' pomoci sady podminek.
    if ($jeZenit)
      {
        $azimut += 180;
        if ($azimut >= 360) $azimut -= 360;
      }

    

    // podle azimutu urči, o kterou světovou stranu jde (nebo žádnou)
    // sever je zvlášť, protože se "láme" přes hranici 0°/360°
    $svetovaStrana = null;

    if ($azimut >= 360 - $tol || $azimut <=       $tol)     $svetovaStrana = 'sever';
    if ($azimut >=  90 - $tol && $azimut <=  90 + $tol)     $svetovaStrana = 'vychod';
    if ($azimut >= 180 - $tol && $azimut <= 180 + $tol)     $svetovaStrana = 'jih';
    if ($azimut >= 270 - $tol && $azimut <= 270 + $tol)     $svetovaStrana = 'zapad';

    if ($jeZenit)
      {
        return $svetovaStrana !== null ? "zenit (displej {$svetovaStrana})" : 'zenit';
      }

    // $jeStrana === true
    return $svetovaStrana ?? '';
}

