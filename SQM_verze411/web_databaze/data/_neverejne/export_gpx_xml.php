<?php

/**
 * Vytvori obsah GPX 1.1 souboru z mericich skupin.
 *
 * Kazda skupina vytvori jeden waypoint (wpt).
 * Datum a cas v nazvu bodu jsou lokalni udaje
 * prevzate primo z databaze.
 *
 * Vraci kompletni XML dokument jako retezec.
 */
function vytvorGpxXml(array $skupiny): string
{
    $xml = new XMLWriter();

    if (!$xml->openMemory()) {
        throw new RuntimeException(
            'Nepodarilo se inicializovat GPX.'
        );
    }

    $xml->startDocument('1.0', 'UTF-8');

    $xml->startElement('gpx');
    $xml->writeAttribute('version', '1.1');
    $xml->writeAttribute('creator', 'SQM');
    $xml->writeAttribute(
        'xmlns',
        'http://www.topografix.com/GPX/1/1'
    );
    $xml->writeAttribute(
        'xmlns:xsi',
        'http://www.w3.org/2001/XMLSchema-instance'
    );
    $xml->writeAttribute(
        'xsi:schemaLocation',
        'http://www.topografix.com/GPX/1/1 '
        . 'http://www.topografix.com/GPX/1/1/gpx.xsd'
    );

    foreach ($skupiny as $skupina) {

        $xml->startElement('wpt');

        $xml->writeAttribute(
            'lat',
            (string) $skupina['geo_lat']
        );

        $xml->writeAttribute(
            'lon',
            (string) $skupina['geo_lon']
        );

        $nazev = 'Skupina '
            . $skupina['mereni_skupina']
            . ' - '
            . $skupina['datum']
            . ' '
            . $skupina['cas'];

        $xml->writeElement('name', $nazev);

        $xml->endElement(); // wpt
    }

    $xml->endElement(); // gpx
    $xml->endDocument();

    return $xml->outputMemory();
}
