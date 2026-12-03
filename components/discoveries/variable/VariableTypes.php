<?php

namespace app\components\discoveries\variable;

/**
 * The glossary of the variable star types: the main categories (the five groups of the SZTE astrophysics notes,
 * chapter 3, plus the X-ray binaries and the unclassified ones of VSX) and the VSX type codes, with Hungarian texts for
 * the info tips and the glossary page (/muhely/valtozocsillagok/tipusok).
 *
 * A VSX type string can be compound: "|" or (uncertain between them), "+" and (both in the system), "/" a subtype
 * (EA/RS, CTTS/ROT), ":" uncertain, "(B)" double mode. parse() splits it; the category is the one of its first known
 * type.
 *
 * Sources: Szatmáry K., Vinkó J. et al.: Asztrofizika (SZTE), 3. fejezet, https://www.astro.u-szeged.hu/oktatas/asztrofizika/html/node61.html;
 * AAVSO VSX: https://vsx.aavso.org/index.php?view=about.vartypes
 */
class VariableTypes
{
    const PULSATING = 'pulzalo';
    const ECLIPSING = 'fedesi';
    const ROTATING = 'forgasi';
    const ERUPTIVE = 'eruptiv';
    const CATACLYSMIC = 'kataklizmikus';
    const XRAY = 'rontgen';
    const UNCLASSIFIED = 'nincs';

    const SOURCE_URL = 'https://www.astro.u-szeged.hu/oktatas/asztrofizika/html/';

    /** key => [label, short label, text, source page (SOURCE_URL) or null] */
    const CATEGORIES = [
        self::PULSATING => ['Pulzáló változók', 'Pulzáló',
            'A csillag ritmikusan tágul és összehúzódik, vagy a felszíne hullámzik, ezért változik a mérete és a felszíni '
            . 'hőmérséklete, így a kisugárzott fénye is. A rezgést többnyire egy részlegesen ionizált réteg tartja fenn, '
            . 'amely összenyomva átlátszatlanabb lesz, és „szelepként” visszatartja a hőt (κ-mechanizmus). Ide tartoznak '
            . 'a cefeidák, az RR Lyrae-, a δ Scuti- és a mira-csillagok. A változás belső eredetű.',
            'node64.html'],
        self::ECLIPSING => ['Fedési kettőscsillagok', 'Fedési kettős',
            'Két (vagy több) egymás körül keringő csillag, amelyek pályasíkját majdnem élével látjuk, ezért keringés '
            . 'közben rendszeresen eltakarják egymást. A csillagok fénye nem változik, csak az, hogy mennyi jut el belőle '
            . 'hozzánk: a fénygörbén a fedéseknél minimumok vannak, a periódus a keringési idő. A változás külső, '
            . 'geometriai eredetű.',
            'node75.html'],
        self::ROTATING => ['Forgási változók', 'Forgási',
            'A csillag felszíne nem egyformán fényes (sötét foltok, a mágneses tér miatt egyes elemekben dúsult foltok), '
            . 'vagy az alakja nem gömb (szoros kettősben az árapály megnyújtja), ezért forgás közben hol fényesebb, hol '
            . 'halványabb oldalát fordítja felénk. A periódus a forgási (vagy keringési) idő, a változás többnyire kicsi, '
            . 'néhány század–tized magnitúdó.',
            'node76.html'],
        self::ERUPTIVE => ['Eruptív változók', 'Eruptív',
            'A fényváltozást a csillag légkörében, kromoszférájában vagy koronájában zajló heves, szabálytalan '
            . 'folyamatok okozzák: kitörések (flerek), anyagkidobás, a csillag körüli gáz- és porkorong változása. Ide '
            . 'tartoznak a fiatal, még összehúzódó csillagok (T Tauri-, Orion-változók), a flercsillagok és az '
            . 'R Coronae Borealis-csillagok.',
            'node78.html'],
        self::CATACLYSMIC => ['Kataklizmikus változók', 'Kataklizmikus',
            'Szoros kettősök, amelyekben egy fehér törpe anyagot szív el a társától, és az anyag akkréciós korongban '
            . 'gyűlik. Az energia hirtelen felszabadulása több magnitúdós kitörést okoz: törpenóvánál a korong '
            . 'instabilitása, nóvánál termonukleáris robbanás a fehér törpe felszínén. Tágabb értelemben ide tartoznak a '
            . 'szimbiotikus csillagok és a szupernóvák is.',
            'node79.html'],
        self::XRAY => ['Röntgenkettősök', 'Röntgenkettős',
            'Kettős rendszerek, amelyekben egy neutroncsillag vagy fekete lyuk nyel el anyagot a társától, a beáramló '
            . 'anyag röntgensugárzást kelt. Optikailag a társ besugárzása, az akkréciós korong és a kitörések miatt '
            . 'változnak.',
            null],
        self::UNCLASSIFIED => ['Nem besorolt változók', 'Nem besorolt',
            'A csillag fényessége változik, de a típusa még nincs meghatározva. Többségük egy automatikus égboltfelmérésből '
            . '(Gaia, ZTF, ASAS-SN, Kepler) került a VSX-be, részletes vizsgálat nélkül.',
            null],
    ];

    /** VSX code => [category, name, text] */
    const TYPES = [
        // pulzáló
        'CEP' => [self::PULSATING, 'Cefeida',
            'Radiálisan pulzáló sárga óriás vagy szuperóriás, 1–135 napos periódussal és 0,1–2 magnitúdós változással; '
            . 'maximumban F, minimumban G–K színképű. A periódusa és a valódi fényessége szorosan összefügg '
            . '(periódus–fényesség reláció), ezért távolságmérésre használják.'],
        'DCEP' => [self::PULSATING, 'Klasszikus (δ Cephei) cefeida',
            'Fiatal, nagy tömegű (I. populációs) szuperóriás, amely alapmódusban, radiálisan pulzál: 1–135 nap, 0,1–2 mag. '
            . 'Szigorú periódus–fényesség reláció érvényes rájuk, ezért a kozmikus távolságlétra alapkövei.'],
        'DCEPS' => [self::PULSATING, 'Kis amplitúdójú klasszikus cefeida',
            'Klasszikus cefeida 0,5 mag alatti változással, közel szimmetrikus fénygörbével és többnyire 7 napnál rövidebb '
            . 'periódussal; az első felhangban pulzál.'],
        'CW' => [self::PULSATING, 'W Virginis-csillag (II. típusú cefeida)',
            'Öreg, kis tömegű (II. populációs) pulzáló csillag 0,8–35 napos periódussal és 0,3–1,2 mag változással. Azonos '
            . 'periódusnál 0,7–2 magnitúdóval halványabb a klasszikus cefeidáknál.'],
        'CWA' => [self::PULSATING, 'W Virginis-csillag (hosszú periódusú)', 'W Virginis-csillag 8 napnál hosszabb periódussal.'],
        'CWB' => [self::PULSATING, 'BL Herculis-csillag',
            'Rövid, 1–8 napos periódusú II. típusú cefeida; a fénygörbe leszálló ágán gyakran púp látszik.'],
        'ACEP' => [self::PULSATING, 'Anomális cefeida',
            'Fémszegény, A–korai F színképű pulzáló csillag 0,6–3 napos periódussal és aszimmetrikus, nagy amplitúdójú '
            . 'fénygörbével; azonos periódusnál kb. 1 magnitúdóval fényesebb a W Virginis-csillagoknál. Főleg törpe '
            . 'galaxisokban gyakori.'],
        'RV' => [self::PULSATING, 'RV Tauri-csillag',
            'Öreg, radiálisan pulzáló szuperóriás, a fénygörbén váltakozva mélyebb és sekélyebb minimumokkal; 30–150 napos '
            . 'periódus, legfeljebb 3–4 mag. Maximumban F–G, minimumban K–M színképű.'],
        'RVA' => [self::PULSATING, 'RV Tauri-csillag (állandó átlagfényességű)', 'RV Tauri-csillag, amelynek átlagfényessége nem változik.'],
        'RVB' => [self::PULSATING, 'RV Tauri-csillag (változó átlagfényességű)',
            'RV Tauri-csillag, amelynek az átlagfényessége is periodikusan változik, 600–1500 napos ciklussal, akár 2 magnitúdóval.'],
        'RR' => [self::PULSATING, 'RR Lyrae-csillag',
            'Öreg (II. populációs), A–F színképű óriás 0,2–1 napos periódussal és 0,2–2 mag változással; gömbhalmazokban '
            . 'gyakori. Valódi fényességük szinte egyforma, ezért jó távolságjelzők. Sokuknál a fénygörbe alakja is lassan, '
            . 'ciklikusan változik (Blazskó-effektus).'],
        'RRAB' => [self::PULSATING, 'RR Lyrae-csillag (RRab)',
            'RR Lyrae-csillag aszimmetrikus fénygörbével (gyors felfényesedés, lassú halványodás); 0,3–1 napos periódus, '
            . '0,5–2 mag; alapmódusban pulzál.'],
        'RRC' => [self::PULSATING, 'RR Lyrae-csillag (RRc)',
            'RR Lyrae-csillag közel szinuszos fénygörbével; 0,16–0,5 napos periódus, legfeljebb 0,8 mag; az első felhangban pulzál.'],
        'RRD' => [self::PULSATING, 'Kétmódusú RR Lyrae-csillag (RRd)',
            'RR Lyrae-csillag, amely egyszerre pulzál alapmódusban és az első felhangban (periódusarány kb. 0,74).'],
        'DSCT' => [self::PULSATING, 'δ Scuti-csillag',
            'A0–F5 színképű, fősorozati vagy kissé fejlettebb csillag 0,01–0,2 napos (kb. 15 perc–5 óra) periódussal és '
            . '0,003–0,9 mag változással. Gyakran egyszerre több módusban pulzál, radiálisan és nemradiálisan is.'],
        'DSCTC' => [self::PULSATING, 'Kis amplitúdójú δ Scuti-csillag',
            '0,1 mag alatti változású δ Scuti-csillag; a VSX-ben elavult jelölés, ma DSCT.'],
        'DSCTr' => [self::PULSATING, 'δ Scuti-csillag (ASAS-3)',
            'Az ASAS-3 felmérés δ Scuti-altípusa; sokuk valójában érintkező kettős, a katalógusbeli periódus kétszeresével.'],
        'HADS' => [self::PULSATING, 'Nagy amplitúdójú δ Scuti-csillag',
            'Radiálisan pulzáló δ Scuti-csillag 0,15 mag fölötti változással és aszimmetrikus, meredeken felszálló fénygörbével.'],
        'SXPHE' => [self::PULSATING, 'SX Phoenicis-csillag',
            'A δ Scuti-csillagok öreg (II. populációs), fémszegény megfelelője a gömbhalmazokban és a halóban; 1–2 órás '
            . 'periódus, legfeljebb 0,7 mag.'],
        'GDOR' => [self::PULSATING, 'γ Doradus-csillag',
            'A7–F7 színképű fősorozati csillag, amelyben a felhajtóerő által hajtott (g-módusú) nemradiális rezgések '
            . 'futnak; 0,25–4 napos periódusok, többnyire 0,1 mag alatti változás. A δ Scuti-csillagok hidegebb szomszédai, '
            . 'sokan mindkét fajta pulzációt mutatják (hibrid csillagok).'],
        'roAp' => [self::PULSATING, 'Gyorsan oszcilláló Ap-csillag (roAp)',
            'Erős mágneses terű, vegyileg különleges (pekuliáris) A színképű csillag, amely 4–21 perces periódussal, nagyon '
            . 'kis, kb. 0,01 mag amplitúdóval pulzál; a rezgés tengelye a mágneses tengelyhez igazodik.'],
        'roAm' => [self::PULSATING, 'Gyorsan oszcilláló Am-csillag (roAm)',
            'Fémvonalas A színképű csillag 8–22 perces, 0,01 mag alatti pulzációval.'],
        'BCEP' => [self::PULSATING, 'β Cephei-csillag',
            'Forró, nagy tömegű O8–B6 színképű csillag néhány órás (0,1–0,6 napos) periódussal és 0,01–0,3 mag változással, '
            . 'gyakran több periódussal. A pulzációt a vascsoport elemeinek ionizációs zónája hajtja.'],
        'BCEPS' => [self::PULSATING, 'Rövid periódusú β Cephei-csillag', 'β Cephei-csillag a csoport legrövidebb periódusaival.'],
        'SPB' => [self::PULSATING, 'Lassan pulzáló B csillag (SPB)',
            'B2–B9 színképű fősorozati csillag (3–9 naptömeg) nagy rendű g-módusú pulzációval; 0,4–5 napos periódusok, '
            . '0,1 mag alatti változás.'],
        'SPBe' => [self::PULSATING, 'Pulzáló Be-csillag', 'Gyorsan forgó Be-csillag g-módusú, nemradiális pulzációval.'],
        'ACYG' => [self::PULSATING, 'α Cygni-csillag',
            'Nemradiálisan pulzáló B–A színképű szuperóriás; sok periódus egymásra rakódásából szabálytalannak tűnő, '
            . 'kb. 0,1 mag-os változás napos–hetes ciklusokkal.'],
        'BLAP' => [self::PULSATING, 'Kék, nagy amplitúdójú pulzátor (BLAP)',
            'Kb. 30 000 K-es, kis felszíni gravitációjú csillag 20–40 perces periódussal és 0,2–0,4 mag változással.'],
        'V361HYA' => [self::PULSATING, 'Gyorsan pulzáló forró szubtörpe (EC 14026)',
            'Forró (sdB) szubtörpe 90–600 másodperces, nyomásmódusú pulzációval és néhány század magnitúdós változással.'],
        'V1093HER' => [self::PULSATING, 'Lassan pulzáló forró szubtörpe (PG 1716)', 'Forró (sdB) szubtörpe 45–180 perces, g-módusú pulzációval.'],
        'ZZ' => [self::PULSATING, 'ZZ Ceti-csillag (pulzáló fehér törpe)',
            'Nemradiálisan pulzáló fehér törpe 30 másodperc–25 perces periódusokkal és 0,001–0,2 mag változással.'],
        'ZZA' => [self::PULSATING, 'Hidrogénlégkörű pulzáló fehér törpe (DAV)', 'DA színképű (hidrogénlégkörű) pulzáló fehér törpe, a klasszikus ZZ Ceti-csillagok.'],
        'ZZB' => [self::PULSATING, 'Héliumlégkörű pulzáló fehér törpe (DBV)', 'DB színképű (héliumlégkörű) pulzáló fehér törpe (V777 Her-csillag).'],
        'ZZO' => [self::PULSATING, 'GW Virginis-csillag (DOV)', 'Nagyon forró, DO színképű, éppen fehér törpévé váló pulzáló csillag.'],
        'ZZA/O' => [self::ERUPTIVE, 'Kitörő pulzáló fehér törpe', 'Hidrogénlégkörű pulzáló fehér törpe, amely néhány naponta órákig tartó kitöréseket mutat.'],
        'PVTEL' => [self::PULSATING, 'PV Telescopii-csillag',
            'Hidrogénhiányos szuperóriás kis amplitúdójú pulzációval; a periódus az altípustól függően 0,5–100 nap.'],
        'M' => [self::PULSATING, 'Mira-csillag',
            'Pulzáló, késői (M, C, S) színképű vörös óriás 80–1000 napos periódussal és nagy, 2,5–11 magnitúdós vizuális '
            . 'változással; halvány fázisában a hűvös légkörben képződő molekulák (TiO) is elnyelik a fényt. Névadója a '
            . 'Mira (ο Ceti).'],
        'SR' => [self::PULSATING, 'Félszabályos változó',
            'Késői színképű óriás vagy szuperóriás, amelynek pulzációja periodikus, de szabálytalanságokkal tarkított; '
            . '20–2000 napos periódus, többnyire 1–2 mag változás.'],
        'SRA' => [self::PULSATING, 'Félszabályos változó (SRa)',
            'Késői (M, C, S) színképű félszabályos óriás tartós periodicitással, 35–1200 napos periódussal és 2,5 mag alatti '
            . 'változással; a mira-csillagok kisebb amplitúdójú rokonai.'],
        'SRB' => [self::PULSATING, 'Félszabályos változó (SRb)',
            'Késői színképű félszabályos óriás gyengén meghatározott, 20–2300 napos periódussal; periodikus és szabálytalan '
            . 'szakaszok, néha állandó fényességű időszakok váltják egymást, gyakran két periódussal.'],
        'SRC' => [self::PULSATING, 'Félszabályos szuperóriás (SRc)',
            'Félszabályos, késői színképtípusú pulzáló szuperóriás kb. 1 magnitúdós változással, 30 naptól több ezer napig '
            . 'terjedő periódussal (pl. μ Cephei).'],
        'SRD' => [self::PULSATING, 'Félszabályos sárga óriás (SRd)',
            'Félszabályos F, G vagy K színképű óriás vagy szuperóriás, néha emissziós vonalakkal; 30–1100 napos periódus, '
            . '0,1–4 mag változás.'],
        'SRS' => [self::PULSATING, 'Rövid periódusú félszabályos változó',
            'Pulzáló vörös óriás néhány naptól kb. egy hónapig terjedő periódussal; valószínűleg magas felhangban pulzál.'],
        'L' => [self::PULSATING, 'Lassú, szabálytalan változó',
            'Lassan változik, periodicitás nélkül vagy csak alkalmanként, bizonytalanul periodikusan. Gyakran kevéssé '
            . 'vizsgált csillag, sokuk valójában félszabályos vagy más típusú.'],
        'LB' => [self::PULSATING, 'Lassú, szabálytalan vörös óriás', 'Késői (K, M, C, S) színképű, lassan és szabálytalanul változó óriás.'],
        'LC' => [self::PULSATING, 'Szabálytalan vörös szuperóriás', 'Késői színképű, szabálytalanul, kb. 1 magnitúdót változó szuperóriás.'],
        'ORG' => [self::PULSATING, 'Oszcilláló vörös óriás',
            'Vörös óriás kis amplitúdójú, nemradiális rezgésekkel, amelyeket a konvekció turbulenciája gerjeszt (mint a '
            . 'Napban); percektől napokig terjedő periódusok, nagy pontosságú űrfotometriával (Kepler, TESS) látszanak.'],
        'LPV' => [self::PULSATING, 'Hosszú periódusú vörös változó', 'Közelebbről be nem sorolt hosszú periódusú vörös változó (mira, félszabályos vagy szabálytalan).'],
        'PUL' => [self::PULSATING, 'Pulzáló változó', 'Közelebbről meg nem határozott típusú pulzáló változó.'],

        // fedési
        'E' => [self::ECLIPSING, 'Fedési kettős',
            'Két csillag, amelyek pályasíkját majdnem élével látjuk, ezért keringés közben rendszeresen eltakarják egymást; '
            . 'a fényváltozás periódusa a keringési idő.'],
        'EA' => [self::ECLIPSING, 'Algol-típusú fedési kettős',
            'Gömb alakú vagy alig lapult csillagok: a fedések között a fényesség szinte állandó, a fedések eleje és vége jól '
            . 'látszik. Periódus 0,2 naptól több tízezer napig, a változás akár több magnitúdó.'],
        'EB' => [self::ECLIPSING, 'β Lyrae-típusú fedési kettős',
            'Az árapály ellipszoid alakúra torzítja a csillagokat, ezért a fényesség folyamatosan változik, a fedések '
            . 'kezdete nem jelölhető ki; mindig van sekélyebb mellékminimum. Periódus többnyire 0,5 nap fölött, a változás '
            . 'általában 2 mag alatt.'],
        'EW' => [self::ECLIPSING, 'W Ursae Majoris-típusú fedési kettős',
            'Szinte érintkező, torzult alakú csillagok közös burokkal; periódus általában 1 nap alatt, a két minimum közel '
            . 'egyforma mély, a változás 0,8 mag alatti.'],
        'EC' => [self::ECLIPSING, 'Érintkező fedési kettős',
            'Mindkét csillag kitölti (vagy majdnem kitölti) a Roche-térfogatát, közös burokkal; többnyire W UMa-típusú.'],
        'ED' => [self::ECLIPSING, 'Elvált fedési kettős',
            'A két csillag távol van egymástól, egyik sem tölti ki a Roche-térfogatát; Algol-típusú fénygörbe.'],
        'ESD' => [self::ECLIPSING, 'Félig elvált fedési kettős',
            'Az egyik csillag kitölti a Roche-térfogatát, és anyagot ad át a társának; Algol- vagy β Lyrae-típusú fénygörbe.'],
        'EP' => [self::ECLIPSING, 'Bolygótranzit',
            'Egy exobolygó halad el a csillag korongja előtt, és rövid időre kitakarja a fényének kis részét (többnyire 1% alatt).'],

        // forgási
        'ROT' => [self::ROTATING, 'Foltos, forgó csillag',
            'A felszínén sötét (vagy fényes) foltok vannak, ezért forgás közben változik a felénk forduló fényesség; a '
            . 'periódus a forgási idő. Ide kerülnek a máshova nem sorolható foltos csillagok.'],
        'BY' => [self::ROTATING, 'BY Draconis-csillag',
            'Késői (K–M) színképű, aktív, emissziós vonalas törpecsillag; a Napénál jóval nagyobb foltjai miatt '
            . 'kvázi-periodikusan, 1–120 napos forgási periódussal, néhány század–0,5 magnitúdót változik.'],
        'RS' => [self::ROTATING, 'RS Canum Venaticorum-csillag',
            'Szoros kettős, amelyben egy aktív, késői F–K óriás vagy szubóriás nagy foltjai okozzák a szinuszos '
            . 'fényváltozást (legfeljebb 0,5 mag); erős kromoszferikus aktivitás, rádió- és röntgenkitörések.'],
        'ACV' => [self::ROTATING, 'α² Canum Venaticorum-csillag',
            'Erős mágneses terű, vegyileg különleges (B8p–A7p) fősorozati csillag: a felszínén egyes elemek (Si, Sr, Cr, '
            . 'ritkaföldfémek) foltokban dúsulnak, ezért forgás közben 0,01–0,1 magnitúdót változik, 0,5–160 napos periódussal.'],
        'SXARI' => [self::ROTATING, 'SX Arietis-csillag',
            'Az α² CVn-csillagok forróbb, B színképű, héliumban különleges megfelelője; kb. 1 napos periódus, kb. 0,1 mag.'],
        'SXARI/E' => [self::ROTATING, 'σ Orionis E-típusú csillag',
            'Héliumban gazdag, mágneses forró csillag, amelyet a mágneses tér által fogva tartott anyagfelhők forgás közben '
            . 'részben eltakarnak.'],
        'ELL' => [self::ROTATING, 'Ellipszoidális változó',
            'Szoros kettős fedés nélkül: az árapály tojás alakúra nyújtja a csillagokat, ezért keringés közben változik a '
            . 'felénk forduló felületük; egy keringés alatt két maximum és két minimum, többnyire 0,1 mag alatt.'],
        'FKCOM' => [self::ROTATING, 'FK Comae-csillag',
            'Nagyon gyorsan forgó, magányos G–K óriás erős mágneses aktivitással és foltokkal; néhány napos periódus, '
            . 'néhány tized magnitúdós változás.'],
        'R' => [self::ROTATING, 'Reflexiós változó',
            'Szoros kettős, amelyben a forró csillag felmelegíti a hűvösebb társ felé néző oldalát; ahogy ez a fényes oldal '
            . 'keringés közben felénk fordul, nő a fényesség (akár 1 magnitúdóval).'],
        'HB' => [self::ROTATING, 'Szívverés-csillag',
            'Erősen elnyúlt pályájú kettős, amelyben a csillagokat a legnagyobb közelségnél az árapály torzítja; ez a '
            . 'fénygörbén szívverésszerű jelet okoz, többnyire 0,01 mag alatt.'],
        'LERI' => [self::ROTATING, 'λ Eridani-csillag', 'Be-csillag, amelynek fényessége a forgás vagy nemradiális pulzáció miatt 0,3–3 napos periódussal változik.'],
        'CPV' => [self::ROTATING, 'Kagylóhéj-alakú fénygörbéjű M törpe', 'Fiatal, gyorsan (1 napnál rövidebb periódussal) forgó M törpe, amelyet a vele együtt forgó anyagfelhők részben eltakarnak.'],
        'PSR' => [self::ROTATING, 'Optikailag változó pulzár',
            'Gyorsan forgó, erős mágneses terű neutroncsillag: a nyalábja a forgással söpör végig az égen, így a '
            . 'fényimpulzusok periódusa a forgási idő (0,004–4 s).'],

        // eruptív
        'TTS' => [self::ERUPTIVE, 'T Tauri-csillag',
            'Fiatal (néhány millió éves), még összehúzódó, Naphoz hasonló tömegű csillag, gyakran a születési ködében. '
            . 'Szabálytalanul változik a foltjai, a körülötte lévő korongból ráhulló anyag és a porfelhők miatt.'],
        'CTTS' => [self::ERUPTIVE, 'Klasszikus T Tauri-csillag',
            'T Tauri-csillag kiterjedt koronggal és erős Hα-emisszióval; a korongból ráhulló anyag forró foltjai és a por '
            . 'miatt szabálytalanul változik.'],
        'WTTS' => [self::ERUPTIVE, 'Gyenge vonalú T Tauri-csillag',
            'T Tauri-csillag már szinte korong nélkül („csupasz” T Tauri); a fényváltozását főleg a hideg foltok forgása okozza.'],
        'YSO' => [self::ERUPTIVE, 'Fiatal csillagszerű objektum (YSO)',
            'Közelebbről meg nem határozott típusú, fősorozat előtti fiatal csillag, valószínűleg T Tauri-csillag.'],
        'IN' => [self::ERUPTIVE, 'Orion-változó',
            'Fényes vagy sötét diffúz ködökhöz kötődő, szabálytalanul változó fiatal csillag; a változás több magnitúdó is lehet.'],
        'INA' => [self::ERUPTIVE, 'Korai típusú Orion-változó', 'B–A színképű Orion-változó, alkalmi, Algol-szerű hirtelen elhalványulásokkal.'],
        'INB' => [self::ERUPTIVE, 'Késői típusú Orion-változó', 'F–M színképű Orion-változó; a K–M típusúaknál flerek is előfordulnak.'],
        'INT' => [self::ERUPTIVE, 'T Tauri-típusú Orion-változó', 'Diffúz ködben lévő T Tauri-csillag (régi GCVS-jelölés, ma CTTS).'],
        'INS' => [self::ERUPTIVE, 'Gyorsan változó Orion-változó', 'Orion-változó, amely 1–10 nap alatt akár 1 magnitúdót is változik.'],
        'IS' => [self::ERUPTIVE, 'Gyors szabálytalan változó', 'Ködhöz nem köthető csillag, amely órák vagy napok alatt 0,5–1 magnitúdót változik.'],
        'I' => [self::ERUPTIVE, 'Szabálytalan változó', 'Ködhöz nem köthető, kevéssé vizsgált, szabálytalanul változó csillag (régi GCVS-jelölés).'],
        'IA' => [self::ERUPTIVE, 'Korai típusú szabálytalan változó', 'O–A színképű, szabálytalanul változó csillag (régi GCVS-jelölés).'],
        'IB' => [self::ERUPTIVE, 'Késői típusú szabálytalan változó', 'F–M színképű, szabálytalanul változó csillag (régi GCVS-jelölés).'],
        'UXOR' => [self::ERUPTIVE, 'UX Orionis-csillag',
            'Fiatal (többnyire Herbig Ae/Be) csillag, amelyet a körülötte keringő korong porfelhői időnként eltakarnak; '
            . 'ilyenkor akár 4 magnitúdót is halványodik.'],
        'DIP' => [self::ERUPTIVE, 'Elhalványuló („dipper”) fiatal csillag',
            'Fiatal K–M csillag, amelynek fényességében a korong anyaga miatt rövid, néha kvázi-periodikus elhalványulások '
            . 'vannak (akár 1 mag fölött).'],
        'FUOR' => [self::ERUPTIVE, 'FU Orionis-csillag',
            'Fiatal csillag, amely néhány hónap alatt 4–6 magnitúdót fényesedik, és évtizedekig fényes marad, mert a '
            . 'korongból hirtelen megnő a ráhulló anyag mennyisége.'],
        'FU' => [self::ERUPTIVE, 'FU Orionis-csillag', 'A FU Orionis-csillagok régi GCVS-jelölése (ma FUOR).'],
        'EXOR' => [self::ERUPTIVE, 'EX Lupi-csillag',
            'Fiatal K–M csillag ismétlődő, hónapoktól évekig tartó, néhány magnitúdós kitörésekkel (kisebb FU Ori-szerű események).'],
        'UV' => [self::ERUPTIVE, 'UV Ceti-típusú flercsillag',
            'Vörös (K–M) emissziós törpe, amelyen mágneses kitörések (flerek) zajlanak: másodpercek alatt akár 6 magnitúdós '
            . 'felfényesedés, majd percek alatti lecsengés; ultraibolyában a legerősebb.'],
        'UVN' => [self::ERUPTIVE, 'Flerező Orion-változó', 'A UV Ceti-csillagokhoz hasonló, de fiatalabb és fényesebb csillag lassabb flerekkel.'],
        'GCAS' => [self::ERUPTIVE, 'γ Cassiopeiae-csillag',
            'Gyorsan forgó, emissziós vonalas B csillag (Be-csillag), amely az egyenlítőjénél anyagot dob le egy korongba; '
            . 'a korong épülése és fogyása miatt szabálytalanul, legfeljebb 1,5 magnitúdót változik.'],
        'BE' => [self::ERUPTIVE, 'Be-csillag', 'Emissziós vonalas, gyorsan forgó B csillag kitörések nélküli, kis fényváltozással (régi GCVS-jelölés).'],
        'RCB' => [self::ERUPTIVE, 'R Coronae Borealis-csillag',
            'Hidrogénszegény, szénben gazdag szuperóriás, amely kiszámíthatatlanul 1–9 magnitúdót halványodik, amikor a '
            . 'légköréből kidobott szén porrá kondenzálódik és eltakarja; a minimum hetektől évekig tart.'],
        'DYPer' => [self::ERUPTIVE, 'DY Persei-csillag', 'Az R CrB-csillagok hidegebb, halványabb rokona lassabb és kisebb elhalványulásokkal.'],
        'SDOR' => [self::ERUPTIVE, 'S Doradus-csillag (fényes kék változó, LBV)',
            'Rendkívül fényes, nagy tömegű kék csillag, amely szabálytalanul vagy ciklikusan 1–7 magnitúdót változik, nagy '
            . 'tömegvesztéssel (pl. P Cygni, η Carinae).'],
        'WR' => [self::ERUPTIVE, 'Wolf–Rayet-csillag', 'Erős csillagszelű, forró, nagy tömegű csillag kis (0,1 mag alatti), szabálytalan változással.'],
        'FSCMa' => [self::ERUPTIVE, 'FS Canis Majoris-csillag', 'B[e]-csillag erős emisszióval és infravörös többlettel; hosszú távon legfeljebb 2 magnitúdót változik.'],
        'YHG' => [self::ERUPTIVE, 'Sárga hiperóriás', 'Rendkívül fényes, 4000–8000 K-es csillag évtizedenként előforduló kitörésekkel (pl. ρ Cassiopeiae).'],

        // kataklizmikus
        'CV' => [self::CATACLYSMIC, 'Kataklizmikus változó', 'Közelebbről meg nem határozott típusú kataklizmikus változó.'],
        'UG' => [self::CATACLYSMIC, 'Törpenóva (U Geminorum-csillag)',
            'Szoros kettős, amelyben egy fehér törpe korongjába áramlik a K–M társ anyaga; a korong időnként instabillá '
            . 'válik, és a rendszer néhány napra 2–6 magnitúdót fényesedik. A kitörések napoktól évekig terjedő '
            . 'időközönként ismétlődnek.'],
        'UGSS' => [self::CATACLYSMIC, 'SS Cygni-típusú törpenóva',
            '1–2 nap alatt 2–6 magnitúdót fényesedik, majd néhány nap alatt visszahalványodik; a kitörések 10 naptól több '
            . 'ezer napig terjedő időközönként jönnek.'],
        'UGSU' => [self::CATACLYSMIC, 'SU Ursae Majoris-típusú törpenóva',
            'A normál kitörések mellett ritkább, kb. 2 magnitúdóval fényesebb és ötször hosszabb szupermaximumai is vannak; '
            . 'keringési periódusa 2 óránál rövidebb.'],
        'UGER' => [self::CATACLYSMIC, 'ER Ursae Majoris-típusú törpenóva', 'Idejének kb. harmadát szupermaximumban tölti, 20–90 napos szuperciklussal.'],
        'UGWZ' => [self::CATACLYSMIC, 'WZ Sagittae-típusú törpenóva', 'Évekenként egy, 7 magnitúdó fölötti szupermaximum, alig vagy egyáltalán nincsenek normál kitörései.'],
        'UGZ' => [self::CATACLYSMIC, 'Z Camelopardalis-típusú törpenóva',
            '10–40 napos ciklus, 2–5 magnitúdó; időnként több cikluson át egy közbenső fényességen „megáll” (standstill).'],
        'N' => [self::CATACLYSMIC, 'Nóva',
            'Szoros kettős, amelyben a fehér törpe felszínén felgyűlt hidrogén termonukleáris robbanással ég el: a rendszer '
            . 'napok alatt 7–19 magnitúdót fényesedik, majd hónapok–évtizedek alatt halványul vissza.'],
        'NA' => [self::CATACLYSMIC, 'Gyors nóva', 'Nóva, amely a maximum után 140 napon belül 3 magnitúdót halványodik.'],
        'NB' => [self::CATACLYSMIC, 'Lassú nóva', 'Nóva, amely a maximum után 140 napnál lassabban halványodik 3 magnitúdót.'],
        'NC' => [self::CATACLYSMIC, 'Nagyon lassú nóva', 'Nóva, amely egy évtizednél tovább marad maximumban.'],
        'NR' => [self::CATACLYSMIC, 'Visszatérő nóva', 'Több, 10–80 évenként ismétlődő nóvakitörés (pl. T CrB, RS Oph).'],
        'NL' => [self::CATACLYSMIC, 'Nóvaszerű változó',
            'Kataklizmikus kettős olyan nagy anyagátadással, hogy a korong stabil marad, ezért nincsenek törpenóva-kitörései.'],
        'VY' => [self::CATACLYSMIC, 'VY Sculptoris-csillag',
            'Nóvaszerű változó, amelynél az anyagátadás időnként leáll, és napokra–évekre 1 magnitúdónál többet halványodik.'],
        'NL/VY' => [self::CATACLYSMIC, 'VY Sculptoris-csillag',
            'Nóvaszerű változó, amelynél az anyagátadás időnként leáll, és napokra–évekre 1 magnitúdónál többet halványodik.'],
        'AM' => [self::CATACLYSMIC, 'AM Herculis-csillag (polár)',
            'Kataklizmikus kettős nagyon erős mágneses terű fehér törpével: nincs korong, az anyag a mágneses erővonalak '
            . 'mentén a pólusokra hullik; erősen polarizált fény, 4–5 magnitúdós változás.'],
        'DQ' => [self::CATACLYSMIC, 'DQ Herculis-csillag (köztes polár)',
            'Kataklizmikus kettős közepesen mágneses fehér törpével, amelynek forgása nem szinkron a keringéssel.'],
        'IBWD' => [self::CATACLYSMIC, 'AM Canum Venaticorum-csillag',
            'Két fehér törpéből (vagy fehér törpéből és héliumcsillagból) álló, 5–70 perces keringésű kettős; héliumot ad '
            . 'át, hidrogénvonalak nélkül, törpenóva-szerű kitörésekkel.'],
        'ZAND' => [self::CATACLYSMIC, 'Z Andromedae-típusú szimbiotikus csillag',
            'Hideg vörös óriás és forró kísérő (többnyire fehér törpe) közös ködös burokban; a színkép a kettő keveréke, '
            . 'szabálytalanul, legfeljebb 4 magnitúdót változik.'],
        'SN' => [self::CATACLYSMIC, 'Szupernóva',
            'Egy csillag végső robbanása: legalább 20 magnitúdós felfényesedés, majd lassú halványulás. Az Ia típus egy '
            . 'fehér törpe termonukleáris robbanása, a II típus egy nagy tömegű csillag magjának összeomlása.'],
        'V838MON' => [self::CATACLYSMIC, 'Vörös nóva', 'Kitöréskor vörösebbé váló, 9–13 magnitúdót fényesedő objektum, valószínűleg két csillag összeolvadása.'],

        // röntgen
        'X' => [self::XRAY, 'Röntgenforrás', 'Erős, változó röntgenforrás, még be nem sorolt kettős rendszer.'],
        'HMXB' => [self::XRAY, 'Nagy tömegű röntgenkettős', 'Egy O, B vagy Be csillag szelét nyeli el egy neutroncsillag vagy fekete lyuk.'],
        'IMXB' => [self::XRAY, 'Közepes tömegű röntgenkettős', 'Kompakt objektum, amely egy A vagy F színképű társ anyagát nyeli el.'],
        'LMXB' => [self::XRAY, 'Kis tömegű röntgenkettős', 'Neutroncsillag vagy fekete lyuk, amely egy kis tömegű társ anyagát szívja el a Roche-térfogaton át.'],
        'XB' => [self::XRAY, 'Röntgenkitörő', 'Szoros kettős másodpercektől 10 percig tartó röntgen- és optikai kitörésekkel.'],
        'XN' => [self::XRAY, 'Röntgennóva', 'Röntgenkettős, amely a röntgenkitörésekkel együtt optikailag is 1–9 magnitúdót fényesedik.'],
        'XP' => [self::XRAY, 'Röntgenpulzár', 'Röntgenkettős pulzárral; az optikai fényváltozás 1–10 napos, néhány tized magnitúdós.'],

        // nem besorolt
        'VAR' => [self::UNCLASSIFIED, 'Ismeretlen típusú változó',
            'Ismert változó, de a típusa még nincs meghatározva; többnyire égboltfelmérésből bekerült, részletesen nem vizsgált csillag.'],
        'MISC' => [self::UNCLASSIFIED, 'Egyéb változó',
            'Az égboltfelmérés automatikus elemzése nem tudta tovább osztályozni; többnyire vörös (lassú vagy félszabályos) '
            . 'vagy szabálytalan csillag.'],
        'CST' => [self::UNCLASSIFIED, 'Állandó csillag', 'Változónak gyanított, de a megfigyelések szerint állandó fényességű csillag.'],
        'S' => [self::UNCLASSIFIED, 'Gyorsan változó, vizsgálatlan csillag', 'Gyors fényváltozású, közelebbről nem vizsgált változó.'],
        'PER' => [self::UNCLASSIFIED, 'Periodikus változó', 'Periodikus, közelebbről be nem sorolt változó (OGLE).'],
        'APER' => [self::UNCLASSIFIED, 'Nem periodikus változó', 'Nem periodikus, közelebbről be nem sorolt változó (OGLE).'],
        'NSIN' => [self::UNCLASSIFIED, 'Nem szinuszos periodikus változó', 'Szigorúan periodikus, nem szinuszos fénygörbéjű változó (OGLE).'],
        'SIN' => [self::UNCLASSIFIED, 'Szinuszos periodikus változó', 'Egyetlen periódusú, szinuszos fénygörbéjű változó (OGLE).'],
        '*' => [self::UNCLASSIFIED, 'Egyedi változó', 'Egyetlen ismert típusba sem illő, egyedi változó.'],
        'Microlens' => [self::UNCLASSIFIED, 'Gravitációs mikrolencse',
            'Nem maga a csillag változik: egy előtte elhaladó égitest gravitációja lencseként rövid időre felerősíti a fényét.'],
        'AGN' => [self::UNCLASSIFIED, 'Aktív galaxismag', 'Nem csillag: egy galaxis központi fekete lyukának változó sugárzása.'],
        'QSO' => [self::UNCLASSIFIED, 'Kvazár', 'Nem csillag: távoli, nagyon fényes aktív galaxismag.'],
        'BLLAC' => [self::UNCLASSIFIED, 'BL Lacertae-objektum', 'Nem csillag: aktív galaxismag, amelynek a jetjét majdnem szemből látjuk.'],
    ];

    /** what the subtypes after "/" add (when they are not types of their own) */
    const SUBTYPES = [
        'RS' => 'kromoszferikusan aktív (RS CVn-szerű) komponens',
        'ROT' => 'a foltok forgása is változtatja',
        'D' => 'elvált rendszer',
        'SD' => 'félig elvált rendszer: az egyik csillag anyagot ad át',
        'K' => 'érintkező rendszer',
        'KE' => 'érintkező rendszer korai színképű csillagokkal',
        'KW' => 'érintkező W UMa-típusú rendszer',
        'DM' => 'fősorozati csillagok',
        'DS' => 'egy szubóriás komponens',
        'DW' => 'W UMa-szerű, de nem érintkező rendszer',
        'GS' => 'óriás vagy szuperóriás komponens',
        'AR' => 'két szubóriás (AR Lacertae-típus)',
        'PN' => 'planetáris köd központi csillaga',
        'WD' => 'fehér törpe komponens',
        'BD' => 'barna törpe komponens',
        'HW' => 'forró szubtörpe és M törpe (HW Virginis-típus)',
        'BL' => 'Blazskó-effektus: a fénygörbe alakja ciklikusan változik',
        'E' => 'fedéseket is mutat',
        'O' => 'kitörései is vannak',
        'EMT' => 'megnövekedett anyagátadású szakaszok',
        'IW' => 'IW Andromedae-típus (rendhagyó Z Cam)',
        'AE' => 'AE Aquarii-típus (propeller)',
        'PSR' => 'pulzár komponens',
    ];

    /** key => label */
    public static function getLabels(): array
    {
        return array_map(function ($category) { return $category[0]; }, self::CATEGORIES);
    }

    public static function getLabel(string $category): string
    {
        return self::CATEGORIES[$category][0] ?? $category;
    }

    public static function getShortLabel(string $category): string
    {
        return self::CATEGORIES[$category][1] ?? $category;
    }

    public static function getText(string $category): string
    {
        return self::CATEGORIES[$category][2] ?? '';
    }

    /** the chapter of the SZTE notes about the category, with figures */
    public static function getSourceUrl(string $category): ?string
    {
        $page = self::CATEGORIES[$category][3] ?? null;
        return $page ? self::SOURCE_URL . $page : null;
    }

    /**
     * The parts of a VSX type string.
     * @return array[] code (as written), type ([category, name, text] or null), subtypes (texts), uncertain, doubleMode,
     * joiner (null, 'vagy' or 'és': how it joins the previous part)
     */
    public static function parse(?string $type): array
    {
        $type = trim((string)$type);
        if ($type === '') {
            return [];
        }
        $parts = [];
        $tokens = preg_split('/([|+])/', $type, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $joiner = null;
        foreach ($tokens as $token) {
            if ($token === '|' || $token === '+') {
                $joiner = $token === '|' ? 'vagy' : 'és';
                continue;
            }
            $code = trim($token);
            if ($code === '') {
                continue;
            }
            $parts[] = self::parsePart($code) + ['joiner' => $parts ? $joiner : null];
        }
        return $parts;
    }

    private static function parsePart(string $code): array
    {
        $bare = $code;
        $uncertain = substr($bare, -1) === ':';
        $bare = rtrim($bare, ':');
        $doubleMode = strpos($bare, '(B)') !== false;
        // (B) double mode, (YY) infall, -pec, ASAS-3 -FO/-FU, the cycle of UG in parentheses
        $bare = trim(preg_replace(['/\([^)]*\)/', '/-(pec|FO|FU)$/i'], '', $bare));

        $type = self::find($bare);
        $subtypes = [];
        if ($type === null && strpos($bare, '/') !== false) {
            $pieces = explode('/', $bare);
            $type = self::find(array_shift($pieces));
            foreach ($pieces as $piece) {
                $key = strtoupper(rtrim($piece, ':'));
                if (isset(self::SUBTYPES[$key])) {
                    $subtypes[] = self::SUBTYPES[$key];
                } elseif (($sub = self::find($piece)) !== null) {
                    $subtypes[] = mb_strtolower(mb_substr($sub[1], 0, 1)) . mb_substr($sub[1], 1) . ' is';
                }
            }
        }
        if ($type === null && preg_match('/^SN\b/i', $bare)) {
            // SN Ia, SN II-P, …
            $type = self::TYPES['SN'];
        }

        return ['code' => $code, 'type' => $type, 'subtypes' => $subtypes, 'uncertain' => $uncertain,
            'doubleMode' => $doubleMode];
    }

    /** a type by its code, case insensitive (VSX writes roAp, DYPer) */
    private static function find(string $code): ?array
    {
        static $upper;
        if ($upper === null) {
            $upper = array_change_key_case(self::TYPES, CASE_UPPER);
        }
        $code = trim($code);
        return self::TYPES[$code] ?? $upper[strtoupper($code)] ?? null;
    }

    /** the category of a VSX type string: the one of its first known type */
    public static function categoryOf(?string $type): string
    {
        foreach (self::parse($type) as $part) {
            if ($part['type'] !== null) {
                return $part['type'][0];
            }
        }
        return self::UNCLASSIFIED;
    }

    /** the text of the info tip of one part of a type string */
    public static function describe(array $part): string
    {
        if ($part['type'] === null) {
            return $part['code'] . ': ehhez a VSX-típushoz még nincs leírásunk.';
        }
        [, $name, $text] = $part['type'];
        $notes = $part['subtypes'];
        if ($part['doubleMode']) {
            $notes[] = 'kétmódusú: egyszerre két módusban pulzál';
        }
        if ($part['uncertain']) {
            $notes[] = 'a besorolás bizonytalan';
        }
        return $name . ': ' . $text . ($notes ? ' (' . implode('; ', $notes) . '.)' : '');
    }

    /**
     * The types of the list that belong to a category.
     * @param array $types strings and nulls
     */
    public static function filter(array $types, string $category): array
    {
        return array_values(array_filter($types, function ($type) use ($category) {
            return self::categoryOf($type) === $category;
        }));
    }

    /** the types of a category for the glossary: code => [category, name, text], without the duplicates */
    public static function ofCategory(string $category): array
    {
        $types = array_filter(self::TYPES, function ($type) use ($category) { return $type[0] === $category; });
        unset($types['NL/VY'], $types['FU']);
        return $types;
    }
}
