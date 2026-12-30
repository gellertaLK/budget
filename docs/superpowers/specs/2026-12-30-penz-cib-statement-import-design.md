# CIB-kivonat betöltése PDF-ből – rövid terv

A megrendelő döntése, 2026-12-30. A fő terv „Régebbi időszak fájlból” részét pontosítja a CIB-re. Ami ott áll (átfedés, ismételt feltöltés, előnézet, adatvédelem), az érvényes; ez a lap csak a CIB-re szabott részleteket írja le.

## Miért

A CIB a banki lekérésen át csak 2026-09-30-tól adott tételeket. A netbank havi PDF-kivonatot ad, legfeljebb 6 hónapra. Az öt meglévő kivonat (2026 július–november) a július eleje és szeptember vége közötti költéseket hozza be, így a grafikonoknak és a küszöböknek (3. terv) hosszabb múltjuk lesz.

## Cél, nem cél

- **Cél:** az admin a CIB-számlájához feltölti a havi PDF-kivonatokat, és a banki lekérés előtti tételek bekerülnek, pontosan olyan alakban, ahogy a bank adja őket.
- **Nem cél:** más bankok fájljai, szkennelt (képes) PDF, a kivonat összesítő és tájékoztató részei.
- **Kudarc volna:** ha egy tétel kétszer kerülne be, ha egy összeg rossz sorhoz kerülne, vagy ha a meglévő szabályok a betöltött tételekre nem futnának le.

## Amit a maszkolt mintákból tudunk

A kivonat szövege kijelölhető (nem kép), jelszó nincs, havonta egy fájl.

- **Fejléc:** „SZÁMLA:”, „IDŐSZAK: éééé.hh.nn - éééé.hh.nn.”, „DEVIZANEM: HUF”, „IBAN SZÁM: HU.. .... ....”, „NYITÓ EGYENLEG:”, majd oldalanként ismétlődő oszlopfej („KÖNYVELÉSI/ ÉRTÉKNAP”, „TRANZAKCIÓK”, „TERHELÉSEK(-)/ JÓVÁÍRÁSOK”, „EGYENLEG”).
- **Egy tétel:**
    -   1. sor: könyvelés napja (`2026.07.13.`), a tétel fajtája, `;`, a kivonat-azonosító (például `SM208247549`); jobbra az összeg (`-216,00`, ezres pont, tizedesvessző) és a tétel utáni egyenleg.
    -   2. sor: értéknap, utána a leírás első sora.
    - további sorok: a leírás folytatása, a következő dátumos sorig vagy üres sorig.
- **Vége:** „ZÁRÓ EGYENLEG:”, „ÖSSZESEN FORGALOM”, majd összesítő és tájékoztató szöveg, amit a betöltés nem olvas.
- **Fajták:** kimenő azonnali és normál utalás, bejövő jóváírás, „BANKKÁRTYA TERHELÉS”, „Jutalék” (banki díj), „HITEL …” (a hiteltörlesztő), „Elszámolt kamat…” (havi kamat, kamatadó, szocho).
- **Tájékoztató mondat:** „Bank által megfizetett tranzakciós illeték: N HUF” nem tétel és nem része az összegnek.
- **A dátum:** a banki lekérés `booked_on` mezője a könyvelés napja (mind a 76 CIB-tétel hétköznapra esik; a kivonatban az értéknap néha hétvége, a könyvelés napja szinte soha).

## Hogyan adja ugyanezt a bank (maszkolt összevetés, 76 tétel)

| Fajta                  | Partnernév                | Közlemény                                                                                                                                   |
| ---------------------- | ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| Utalás, jóváírás       | a kivonat 3. sora (a név) | partner-számlaszám, név, a „Közlemény:” utáni szöveg és egy rövid banki kód, szóközzel fűzve; a többi sor (illeték, azonosítók) nincs benne |
| Jóváírás IBAN-nal      | mint fent                 | a számlaszám itt is `12345678-12345678-12345678` alakú (az IBAN 24 jegyű belföldi része); a partner IBAN-ja külön mezőben is megvan         |
| Kártyás vásárlás       | nincs                     | a 2. és 3. sor szóközzel fűzve, a kártyaszám közepe csillagozva (`1234 **** **** 5678`), pontosvessző nélkül                                |
| Jutalék                | nincs                     | a 2. sortól a leírás, pontosvesszők és a „Bank által megfizetett …” mondat nélkül                                                           |
| HITEL, Elszámolt kamat | nincs                     | üres                                                                                                                                        |

## Megközelítések

1. **A szöveg kiolvasása**
    - **poppler `pdftotext -bbox-layout` a szerver képében, PHP rendezi sorokba a szavakat a koordinátájuk szerint (választott).** Bevett Debian-csomag, a szavak helyzetéből az összeg biztosan a saját tételéhez kerül.
    - Tiszta PHP PDF-könyvtár: nincs rendszerfüggőség, de a pozíciókat gyengén adja, ennél az elrendezésnél kockázatos.
    - xpdf `-table`: ezzel készült a próba, de nincs a Debian csomagjai között, kézzel letöltött bináris kellene.
    - A sima `-layout` mód nem jó: a próbán az összegek elcsúsztak a tételekhez képest.
2. **A mezők alakja**
    - **Olyan alak, mint a banki lekérésé (választott).** A meglévő szabályok, a partnerkulcs és a CIB-hitel „üres” szabálya ugyanúgy működik a betöltött tételeken.
    - A kivonat szövege változatlanul: egyszerűbb, de a szabályok egy része nem futna le, a hiteltörlesztő és a kamat pedig nem lenne „üres”.

## A működés

- **Hol:** a Bankjaim oldalon, a CIB-számla sorában „Kivonat betöltése” (csak adminnak), külön oldalra visz. Egyszerre több PDF tölthető fel.
- **Ellenőrzés fájlonként:**
    - a fájl CIB-kivonat, és az IBAN-ja a kiválasztott számláé; ha nem, a fájlt elutasítja;
    - egyenleglánc: nyitó egyenleg + minden tétel összege sorban kiadja a tétel melletti egyenleget, a végén a záró egyenleget; ha bárhol nem, a fájlt elutasítja, és megmondja, hányadik tételnél;
    - a pénznem HUF; másra elutasítja.
- **Átfedés:** a számla első banki tételének napja a határ. Ami a kivonatban ezen a napon vagy később van, nem kerül be. A határ előtti 5 napban az a tétel sem kerül be, amelynek ugyanakkora összegű párja ±3 napon belül már megvan a bankból.
- **Előnézet** (a betöltés előtt, fájlonként és összesen): időszak, hány tétel kerül be, hányat hagy ki, mert a bankból megvan, az egyenleg-ellenőrzés eredménye, és az **átfedés-összevetés**: a határ utáni kivonat-tételek közül hánynak van a bankból azonos napú és összegű párja, és ezek közül hánynál egyezik a partnernév és a közlemény (egységesítve, `TextFold`). Csak darabszámok.
- **Betöltés:** a tételek `file` forrással, egy teljes összegű résszel kerülnek be, mint a lekérésnél. Utána lefut az átvezetés-felismerés és az automatikus besorolás. Új-tétel értesítést nem küld.
- **Duplikáció:** a kulcs a kivonat-azonosítóból, a könyvelés napjából és az összegből készül; ugyanaz a kivonat újra feltöltve nem ad új tételt. Az előnézet ezeket „már betöltve” sorban mutatja.
- **A feltöltött fájl:** a feldolgozás után törlődik, a program nem őrzi meg, és a naplóba sem ír belőle tartalmat.

## Adatvédelem

- A builder valódi kivonatot nem olvas. A tesztek kitalált adatokból készülnek: egy fixture a `pdftotext -bbox-layout` kimenetének szerkezetével, kitalált nevekkel, összegekkel, azonosítókkal.
- A valódi fájlokon a builder csak darabszámot és ellenőrzési eredményt futtathat (például: hány tétel, kijön-e az egyenleg), tartalmat nem.

## A builderre bízva

- A sorokba rendezés tűrése, az oszlophatárok megállapítása (az oszlopfej szavainak helyzetéből vagy rögzített arányból).
- A kártyaszám csillagozásának pontos szabálya és a banki rövid kód: ha a kivonatban nincs meg, hiányozhat; a szabályok egységesített „tartalmazza” keresésénél ez nem számít, az előnézet összevetése mutatja, mennyire egyezik.
- Az, hogy az előnézet újra feltöltéssel vagy ideiglenes tárolással megy (a fájl tartalma legfeljebb a kérés idejéig maradhat meg).
