
'use strict';

// Vyhledani spolecneho formulare.
const formular = document.getElementById('formular-mereni');


// Priznak probihajiciho ukladani.
let ukladaniProbiha = false;


if (formular !== null) {

    // Zachyceni odeslani formulare.
    formular.addEventListener('submit', function (udalost) {

        // Docasne zabranime odeslani na server.
        udalost.preventDefault();

        
        // Zamezeni opakovanemu odeslani.
        if (ukladaniProbiha) {
            return;
        }


        console.log('Bylo stisknuto tlacitko pro hromadne ulozeni.');


        // Vyhledani vsech vyberovych seznamu smeru.
        const poleSmeru = document.querySelectorAll(
            'select[form="formular-mereni"][name^="smer["]'
        );

        console.log('Pocet nalezenych poli smeru:', poleSmeru.length);


        // Seznam identifikatoru zmenenych mereni.
        const zmenenaMereni = [];



        // Priznak chyby pri kontrole jednotlivych mereni.
        let chybaPriKontroleMereni = false;


        // Prochazeni jednotlivych mereni.
        poleSmeru.forEach(function (poleSmeruJednohoMereni) {

            // Napriklad "smer[125]" -> "125".
            const shoda = poleSmeruJednohoMereni.name.match(
                /^smer\[([1-9][0-9]*)\]$/
            );


            if (shoda === null) {
                console.error('Neplatny nazev pole smeru.');
                chybaPriKontroleMereni = true;
                return;
            }

            const mereniId = shoda[1];

            console.log('Nalezeno mereni ID:', mereniId);

            // Vyhledani puvodni hodnoty smeru.
            const puvodniPoleSmeru = formular.elements.namedItem(
                'puvodni_smer[' + mereniId + ']'
            );


            if (puvodniPoleSmeru === null) {
                console.error(
                    'Chybi puvodni smer pro mereni ID:',
                    mereniId
                );
                chybaPriKontroleMereni = true;
                return;
            }

            // Nacteni puvodni a nove hodnoty.
            const puvodniSmer = puvodniPoleSmeru.value;
            const novySmer = poleSmeruJednohoMereni.value;

            // Kontrola, zda uzivatel zmenil smer.
            const smerZmenen = (puvodniSmer !== novySmer);

            console.log(
                'Mereni ID:', mereniId,
                'Zmena smeru:', smerZmenen
            );


            // Vyhledani puvodni hodnoty vylouceni.
            const puvodniPoleVylouceni = formular.elements.namedItem(
                'puvodni_vyloucit[' + mereniId + ']'
            );

            // Vyhledani zaskrtavaciho policka.
            const poleVylouceni = formular.elements.namedItem(
                'vyloucit[' + mereniId + ']'
            );


            if (puvodniPoleVylouceni === null || poleVylouceni === null) {
                console.error(
                    'Chybi pole vylouceni pro mereni ID:',
                    mereniId
                );
                chybaPriKontroleMereni = true;
                return;
            }


            // Puvodni hodnota je retezec "0" nebo "1".
            const puvodniVyloucit = puvodniPoleVylouceni.value;

            // Checkbox ma vlastnost checked (true nebo false).
            const noveVyloucit = poleVylouceni.checked ? '1' : '0';

            // Kontrola, zda uzivatel zmenil vylouceni.
            const vylouceniZmeneno = (
                puvodniVyloucit !== noveVyloucit
            );

            console.log(
                'Mereni ID:', mereniId,
                'Zmena vylouceni:', vylouceniZmeneno
            );


            // Zaznamename mereni, pokud se zmenila
            // alespon jedna z jeho hodnot.
            if (smerZmenen || vylouceniZmeneno) {
                zmenenaMereni.push(mereniId);
            }



        });


        console.log(
            'Pocet zmenenych mereni:',
            zmenenaMereni.length
        );


        // Pri chybe kontroly nesmime odeslat neuplna data.
        if (chybaPriKontroleMereni) {
            alert(
                'Pri kontrole mereni nastala chyba. ' +
                'Ukladani bylo zastaveno.'
            );
            return;
        }


        console.log('ID zmenenych mereni:', zmenenaMereni);



        // Pokud nebylo nic zmeneno, neni co ukladat.
        if (zmenenaMereni.length === 0) {
            alert('Nebyla provedena zadna zmena.');
            return;
        }


        // Kontrola maximalniho poctu zmen v jedne davce.
        if (zmenenaMereni.length > 200) {
            alert(
                'V jedne davce lze upravit nejvyse 200 mereni. ' +
                'Prosim ulozte mensi pocet zmen.'
            );
            return;
        }



        // Priprava noveho obsahu pro odeslani.
        const odesilanaData = new FormData();

        // Spolecne udaje formulare.
        const spolecnaPole = [
            'akce',
            'csrf_token',
            'sqm_id',
            'stranka'
        ];


        // Pocet skutecne odesilanych zmenenych mereni.
        odesilanaData.append(
            'pocet_mereni',
            String(zmenenaMereni.length)
        );



        // Kontrola a pridani spolecnych udaju.
        let spolecnaDataJsouUplna = true;

        spolecnaPole.forEach(function (nazev) {

            const pole = formular.elements.namedItem(nazev);

            if (pole === null) {
                console.error('Chybi spolecny udaj:', nazev);
                spolecnaDataJsouUplna = false;
                return;
            }

            odesilanaData.append(nazev, pole.value);
        });

        if (!spolecnaDataJsouUplna) {
            alert('Nepodarilo se pripravit udaje formulare.');
            return;
        }



        console.log(
            'Pocet pripravenych udaju pred pridanim mereni:',
            Array.from(odesilanaData.keys()).length
        );




        // Pridani pouze skutecne zmenenych mereni.

        try {

        zmenenaMereni.forEach(function (mereniId) {

            const puvodniSmer = formular.elements.namedItem(
                'puvodni_smer[' + mereniId + ']'
            );

            const novySmer = formular.elements.namedItem(
                'smer[' + mereniId + ']'
            );

            const puvodniVyloucit = formular.elements.namedItem(
                'puvodni_vyloucit[' + mereniId + ']'
            );

            const noveVyloucit = formular.elements.namedItem(
                'vyloucit[' + mereniId + ']'
            );


            // Kontrola existence vsech poli mereni.
            if (
                puvodniSmer === null ||
                novySmer === null ||
                puvodniVyloucit === null ||
                noveVyloucit === null
            ) {
                throw new Error(
                    'Chybi udaje pro mereni ID: ' + mereniId
                );
            }


            odesilanaData.append(
                'puvodni_smer[' + mereniId + ']',
                puvodniSmer.value
            );

            odesilanaData.append(
                'smer[' + mereniId + ']',
                novySmer.value
            );

            odesilanaData.append(
                'puvodni_vyloucit[' + mereniId + ']',
                puvodniVyloucit.value
            );

            if (noveVyloucit.checked) {
                odesilanaData.append(
                    'vyloucit[' + mereniId + ']',
                    '1'
                );
            }
        });


        } catch (chyba) {
            console.error(
                'Chyba pri priprave udaju mereni:',
                chyba
            );

            alert(
                'Nepodarilo se pripravit udaje vsech ' +
                'zmenenych mereni. Ukladani bylo zastaveno.'
            );

            return;
        }

        // Kontrola poctu povinnych udaju.
        const povinnaPoleMereni = [
            'puvodni_smer',
            'smer',
            'puvodni_vyloucit'
        ];

        let dataJsouUplna = true;


        // Kontrola uplnosti udaju jednotlivych mereni.
        zmenenaMereni.forEach(function (mereniId) {
            povinnaPoleMereni.forEach(function (nazev) {

                const uplnyNazev = nazev + '[' + mereniId + ']';

                if (!odesilanaData.has(uplnyNazev)) {
                    console.error('Chybi udaj:', uplnyNazev);
                    dataJsouUplna = false;
                }
            });
        });

        if (!dataJsouUplna) {
            alert('Nepodarilo se pripravit vsechny udaje.');
            return;
        }


        // Koncovy kontrolni udaj odesilane davky.
        // Musi byt pridan az za vsechny udaje mereni.
        odesilanaData.append('konec_davky', '1');



        // Oznaceni zacatku ukladani.
        ukladaniProbiha = true;


        // Odeslani pripravenych dat na server.
        fetch(formular.action, {
            method: 'POST',
            body: odesilanaData,
            credentials: 'same-origin',
            cache: 'no-store'
        })

        .then(function (odpoved) {



            if (!odpoved.ok) {
                const chyba = new Error(
                    'Server vratil chybu pri ukladani mereni.'
                );
                chyba.httpStatus = odpoved.status;
                throw chyba;
            }


            // Po uspesnem ulozeni ocekavame presmerovani.
            if (!odpoved.redirected) {
                throw new Error(
                    'Server nepotvrdil ulozeni presmerovanim.'
                );
            }


            // Kontrola cilove stranky po pripadnem presmerovani.
            const cilovaAdresa = new URL(odpoved.url);

            if (
                cilovaAdresa.origin !== window.location.origin ||
                !cilovaAdresa.pathname.endsWith('/mereni.php')
            ) {
                throw new Error(
                    'Server presmeroval pozadavek na neocekavanou stranku.'
                );
            }


            // Po uspesnem ulozeni zobrazime cilovou stranku.
            window.location.replace(cilovaAdresa.href);
        })
        .catch(function (chyba) {

            // Po chybe povolime dalsi pokus o ulozeni.
            ukladaniProbiha = false;

            console.error('Chyba pri ukladani mereni:', chyba);

            if (chyba.httpStatus === 409) {
                alert(
                    'Měření se mezitím změnilo nebo jej již nelze upravit.\n' +
                    'Žádná změna z této dávky nebyla uložena.\n' +
                    'Obnovte stránku a zkontrolujte aktuální údaje.'
                );

            } else if (chyba.httpStatus === 400) {
                alert(
                    'Server odmítl neplatné údaje formuláře.\n' +
                    'Žádná změna z této dávky nebyla uložena.\n' +
                    'Obnovte stránku a zkuste úpravu znovu.'
                );

            } else {
                alert(
                    'Při ukládání měření nastala chyba.\n' +
                    'Výsledek ukládání nemusí být jistý.\n' +
                    'Před opakováním zkontrolujte aktuální údaje.'
                );
            }


        });



    });
}
