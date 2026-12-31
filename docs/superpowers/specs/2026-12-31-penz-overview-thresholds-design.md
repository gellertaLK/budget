# Budget – 3a: Áttekintés, bevétel a Tételeken, Küszöbeim – terv

A fő terv (`2026-12-21-penz-design.md`) „Küszöbök és értesítések” és „Képernyők” részének első fele. A 3b (Grafikonok, Spórolás) külön terv lesz.

## Cél és indok

A megrendelő egy pillantással akarja látni, mely kategóriák viszik a pénzt, és hol kell visszafogni. Saját szavaival: ha meglátná, hogy élelmiszerre másfélszer annyit költött egy hónapban, mint tervezte vagy mint az előző hónapban, elkezdene jobban figyelni rá. Ezért a 3a a „kiugrás” észrevételét szolgálja:

- az Áttekintés megmutatja a hónap költését kategóriánként, és egy választott alaphoz mért eltérést;
- a küszöbök (a „terv”) átlépéskor és előtte pusht küldenek;
- a Tételek oldalon a bevétel is látszik, és típusra lehet szűrni (a megrendelő kérése, 2026-12-31).

## Célok

- **Áttekintés oldal**, ez lesz a kezdőlap (`/` ide visz, nem a Tételekre).
- **Kördiagram** (fánk) a hónap összes kiadásáról főkategóriánként.
- **Mihez képest kapcsoló:** előző hónap, tavaly ugyanez a hónap, 12 havi átlag.
- **Küszöbsáv csak ott,** ahol a felhasználónak van küszöbe az adott kategóriára.
- **Tételek:** „Bevétel ebben a hónapban” összegsor és Típus szűrő.
- **Küszöbeim:** felhasználónkénti küszöbök, közös előjelzési százalék, push átlépéskor és az előjelzésnél.

## Nem célok

- Grafikonok és Spórolás oldal (3b).
- Küszöbönként külön előjelzési százalék (a megrendelő döntése: egy százalék mindenre).
- Küszöb alkategóriára, bevételre vagy átvezetésre.
- Push egy már lezárt hónap küszöbére.
- Előre kiszámolt összesítő táblák.

## Anti-célok

- **Elrejtett tétel bármilyen nyoma** a tag Áttekintésén, összegeiben, százalékaiban, a hiányos-hónap jelölésben, a küszöbsávjában vagy a pushában.
- **Hamis kiugrás vagy hamis megnyugvás** hiányos adat miatt: egy hónap, amelyből egy egész számla hiányzik, nem lehet viszonyítási alap.
- **Push-zuhatag:** ugyanarról a küszöbről ugyanabban a hónapban egynél több előjelzés vagy egynél több átlépés-push.

## Megközelítések

- **A) Élő számolás + Recharts – választott.** Minden oldal megnyitáskor számol a tételekből a meglévő `visibleTo` hatókörökön át, így az elrejtés egy helyen érvényesül. Pár ezer tétel/év mellett gyors. A grafikon a Recharts (a starter kit shadcn „chart” elemének alapja).
- **B) Havi összesítő tábla:** gyorsabb, de minden elrejtésnél, besorolásnál és a 24 órás késleltetés leteltekor frissíteni kell; egy elmaradt frissítés rossz számot vagy szivárgást okoz. Elvetve.
- **C) Saját SVG-grafikonok:** nincs új csomag, de a kördiagramot, jelmagyarázatot, érintésre megjelenő részleteket mind meg kell írni. Elvetve.

A megrendelő az A-t választotta (2026-12-31).

## Felépítés

### Közös fogalmak

- **Hónap:** naptári hónap Europe/Budapest szerint, a tétel dátuma (`booked_on`) alapján.
- **Kiadás** (ugyanaz, mint ma a Tételek „Kiadás ebben a hónapban” sora): a látható részek közül a kiadás típusú kategóriák részei és a besorolatlan terhelések, előjelet fordítva. A kiadás-kategóriába sorolt jóváírás (visszatérítés) csökkenti. Átvezetés és bevétel nem számít.
- **Bevétel (új):** a látható részek közül a bevétel típusú kategóriák részei és a besorolatlan jóváírások. Az átvezetés és a kiadás-kategóriába sorolt visszatérítés nem számít bele. **(saját döntés, a megrendelő jóváhagyta)**
- **Főkategória szerinti összeg:** az alkategóriák részei a főkategóriájukhoz számítanak. A besorolatlan kiadás külön „Besorolatlan” sorként/szeletként jelenik meg.
- **Látható:** mindig a `TransactionPart::visibleTo` és a `Transaction::visibleTo` hatókörön át. Az admin mindent lát; a tag nem látja az elrejtett részt, az elrejtett számlát és a 24 órás késleltetés alatti tételt.

### Hiányos hónap

A számlák adatai nem egyforma régiek (2026 végén: Revolut és UniCredit 2025 decemberétől, CIB 2026 júniusától). Egy hónap, amelyből egy számla adata hiányzik, olcsóbbnak látszana a valóságnál.

- **Egy számla lefedettségének kezdete** a legkorábbi tételének dátuma, a számla összes tételéből számolva (elrejtettből is), mert ez a számla adatának kezdete, nem összeg. Csak a követett számlák számítanak; a nem követett számla nem tesz hónapot hiányossá. **(saját döntés)**
- **Egy hónap teljes** egy felhasználónak, ha minden általa látható, követett számla lefedettsége legkésőbb a hónap első napján kezdődik, és a hónap már lezárult. A folyamatban lévő hónap „folyamatban”, nem hiányos.
- A tagnál csak az ő számára látható számlák számítanak, így az elrejtett számla nem árulja el magát azzal, hogy egy hónapot hiányossá tesz.
- **Hiányos hónap nem viszonyítási alap:** az előző hónaphoz vagy tavalyhoz mérve „nincs elég adat” felirat jelenik meg nulla vagy százalék helyett; a 12 havi átlagba nem számít bele.
- Egy hiányos hónap az Áttekintésen megnyitható, de egy „hiányos adat: nem minden számla adata van meg erre a hónapra” jelzés áll a tetején.
- Ha később új számla kerül be (a feleség OTP-je), a korábbi hónapok hiányossá válnak, amíg nincs meg az adatuk. Ez vállalt következmény: a kép így őszinte.

### Áttekintés oldal

Új oldal, a menü első eleme, `/` ide irányít. Telefonra tervezve.

- **Hónapválasztó:** `‹ 2026. december ›`, alapból a folyó hónap. Előre csak a folyó hónapig, hátra a legkorábbi látható tétel hónapjáig lehet lépni. A választott hónap a címben van (`?month=2026-12`), így megosztható és visszalépéskor megmarad.
- **Fejléc:** „Kiadás: 612 400 Ft” és „Bevétel: 890 000 Ft” a hónapra.
- **Kördiagram (fánk):** a hónap kiadása főkategóriánként. A 6 legnagyobb kap saját szeletet, a többi egy „Többi” szeletbe kerül. Mellette (keskeny képernyőn alatta) lista: kategória, százalék, összeg. Ha a hónapban nincs kiadás, a diagram helyén „Ebben a hónapban nincs kiadás.” Negatív nettó kiadású kategória (több visszatérítés, mint költés) nem kerül a diagramba, a listában szerepel. **(saját döntés)**
- **Mihez képest kapcsoló:** „előző hónap” (alap), „tavaly ugyanez a hónap”, „12 havi átlag”. A választás a címben van (`?compare=prev|year|avg`).
    - **Előző hónap / tavaly:** az adott hónap főkategóriás kiadása, ha az a hónap teljes; különben „nincs elég adat”.
    - **12 havi átlag:** a választott hónap előtti utolsó 12 hónapból a teljes hónapok átlaga. Legalább 3 teljes hónap kell, különben „nincs elég adat”. A címke mutatja, hány hónapból számolt: „átlag (6 hó)”.
    - A folyó hónapot a teljes viszonyítási hónaphoz méri (nem arányosítva a hónap eltelt részéhez). **(saját döntés:** egyszerű és őszinte; a hónap közepén az eltérés természetesen negatív)
- **Kategórialista:** minden főkategória, amelynek a hónapban vagy a viszonyítási alapban van kiadása, a hónap kiadása szerint csökkenő sorrendben.
    - Sor: név, összeg, eltérés forintban és százalékban (▲ több, ▼ kevesebb, = nincs változás); „nincs elég adat”, ha nincs alap; nulla alapnál csak a forint-eltérés.
    - **Küszöbsáv csak akkor,** ha a felhasználónak van küszöbe erre a kategóriára. A sáv a küszöb saját hatóköre szerinti összeget méri: „148 900 / 200 000 Ft”. Az előjelzési százalék fölött figyelmeztető, a küszöb fölött hiba-színű. Ha két hatókörben is van küszöb, mindkét sáv megjelenik, a hatókör nevével.
    - Egy sorra koppintva a Tételek nyílik meg erre a hónapra és kategóriára szűrve.
- **Alul:** a besorolatlan tételek száma (link a szűrt Tételekre) és a lejáró vagy hibás saját bankkapcsolatok (link a Bankjaimra), ha vannak.

### Tételek: bevétel és Típus szűrő

- **Új összegsor** a „Kiadás ebben a hónapban” alatt: „Bevétel ebben a hónapban: …”, a fenti definícióval, ugyanazokra a szűrőkre szűkítve, mint a kiadás. „Minden hónap” nézetben a meglévő minta szerint („Kiadás összesen”) „Bevétel összesen”.
- **Új szűrő: Típus** – mind (alap), csak kiadások, csak bevételek, csak átvezetések. A szűrő a részekre hat, mint a kategória-szűrő:
    - kiadás: kiadás-kategóriás rész vagy besorolatlan terhelés;
    - bevétel: bevétel-kategóriás rész vagy besorolatlan jóváírás;
    - átvezetés: átvezetés-kategóriás rész.
- A cím `?type=expense|income|transfer`; ismeretlen érték = mind. A szabály-szűrővel (szem) és a többi szűrővel együtt működik.

### Küszöbeim

Új beállítás-oldal („Küszöbeim”), mindkét felhasználónak, a Beállítások menüben.

- **Küszöb mezői:** felhasználó (mindig a bejelentkezett), főkategória (csak kiadás típusú főkategória), havi összeg forintban (pozitív egész, legfeljebb 100 000 000), hatókör: „háztartás” (alap) vagy „csak az enyém”.
- Egy felhasználónak egy kategóriára hatókörönként legfeljebb egy küszöbe lehet.
- A lista a küszöböket és a folyó havi állásukat mutatja (ugyanaz a sáv, mint az Áttekintésen). Hozzáadás, módosítás, törlés.
- **Előjelzés:** az oldal tetején egy beállítás: „Előjelzés a küszöb ___%-ánál”, ki/be kapcsolóval. Alap: bekapcsolva, 80%. Érvényes érték: 50–99. Felhasználónként egy érték, minden küszöbére.
- **A „háztartás” hatókör** a felhasználónak látható összes kiadást számolja az adott főkategóriában; **a „csak az enyém”** csak azokat a részeket, amelyek „kire ment” jelölése ez a felhasználó (a „közös” nem számít bele).
- A tag küszöbeit csak a tag látja és kezeli; az admin a saját küszöbeit. **(saját döntés:** a fő terv szerint mindenki a sajátját kezeli)

### Küszöb-értesítések

- **Két fajta push**, küszöbönként és hónaponként legfeljebb egy-egy:
    - előjelzés: „Élelmiszer: a havi célösszeg 80%-ánál jársz (193 400 Ft / 240 000 Ft)”;
    - átlépés: „Élelmiszer: túllépted a havi célösszeget (241 300 Ft / 240 000 Ft)”.
    - „Csak az enyém” hatókörnél a név után: „Élelmiszer (saját): …”.
- **Átlépés = az összeg nagyobb a küszöbnél**; előjelzés = eléri a küszöb × százalékot, de nem nagyobb a küszöbnél.
- Ha egy ellenőrzéskor már a küszöb fölött van, csak az átlépés-push megy, és az előjelzés is elküldöttnek számít abban a hónapban.
- Ha az összeg visszaesik (visszatérítés, átsorolás) és újra átlépi, nem megy új push abban a hónapban. Ha a felhasználó a hónap közben megemeli a küszöböt, ugyanabban a hónapban az a küszöb sem küld újra. **(saját döntés:** egyszerű és kiszámítható; a fő terv „egyszer havonta” szabályát követi)
- Csak a folyó hónapot ellenőrzi. Egy késve beérkező tétel, ami egy lezárt hónapot léptetne át, nem küld pusht. **(saját döntés)**
- **Kattintásra** az Áttekintés nyílik meg az adott hónapra.
- **Tartalom:** csak a kategória neve, az összeg és a küszöb – mind olyan, amit a címzett az appban is lát. A tag pushában az összeg az elrejtett tételek nélküli összeg.
- Ha a felhasználónak nincs push-feliratkozása, semmi nem megy ki, de az „elküldve” jelölés rögzül, hogy egy később bekapcsolt eszköz ne kapja meg utólag. **(saját döntés)**
- Az elküldött pushokat egy kis tábla jegyzi (küszöb, hónap, fajta; egyedi).

### Mikor fut az ellenőrzés

- minden bankszinkron végén (az új tételek, átvezetés-felismerés és besorolás után);
- minden fájlbetöltés végén;
- minden besorolás-módosítás után (tétel részeinek mentése, elrejtés, szabály létrehozása/módosítása/törlése, kategória törlése);
- küszöb létrehozása vagy módosítása után (ha már a mentéskor átlépte, rögtön szól);
- **óránként** az ütemezőből, hogy a tag pushai akkor is kimenjenek, amikor a 24 órás késleltetés után válnak láthatóvá tételek. **(a megrendelő döntése, 2026-12-31: óránként elég)**

Az ellenőrzés mindkét felhasználó minden küszöbét nézi, mert egy admin-módosítás a tag összegét is mozgathatja. Egy ellenőrzés hibája nem akaszthatja meg a szinkront vagy a mentést: naplózza, és a következő ellenőrzés pótolja.

### Kategória-változások

- **Kategória törlése:** a küszöbök átkerülnek a helyettesítő kategóriára. Ha a helyettesítő alkategória, a főkategóriájára. Ha a felhasználónak ott már van ugyanilyen hatókörű küszöbe, az áthozott megszűnik (a meglévő marad). Az elküldött-jelölések az áthozott küszöbbel együtt megszűnnek. **(saját döntés)**
- **Főkategória áthelyezése más alá** (alkategóriává válik): a küszöbei ugyanígy átkerülnek az új főkategóriára. **(saját döntés)**
- **Típusváltás** (kiadásból más típus): a küszöb megmarad, de nem számol semmit, és a Küszöbeim jelzi: „ez a kategória már nem kiadás”. **(saját döntés)**

## A builderre hagyva

- Az adatbázis szerkezete (küszöbök, elküldött-jelölések, a felhasználó előjelzési beállítása) és a lekérdezések formája – a feltétel, hogy minden összeg a `visibleTo` hatókörökön át számoljon.
- A Recharts behúzása (a shadcn chart elemen át vagy közvetlenül), színek a meglévő témából, világos és sötét módban is olvashatóan.
- A menü felépítése (Áttekintés első helyen) és a Küszöbeim helye a Beállításokban.
- A viszonyítás számolásának hatékonysága (egy lekérdezés havi-kategóriás bontással elég).

## Kockázatok

- **Lefedettség = legkorábbi tétel:** egy számla, amelynek az első hónapjában ritkán van tétel, rossz kezdetet kaphat. A CIB és a Revolut sűrű, a UniCredit havi törlesztés; elfogadható.
- **A teljes folyó hónap a viszonyítás:** a hónap elején minden kategória „sokkal kevesebb”. Ez szándékos; ha zavaró, később arányosítható.
- **Push iPhone-on** csak kezdőképernyős appnál; ez már ismert.

## Siker

- A megrendelő megnyitja az appot, és az első képernyőn látja, mennyi ment el a hónapban, mire, és hol tér el a szokásostól.
- Egy küszöb előjelzése és átlépése egyszer-egyszer megérkezik a telefonjára.
- A tag semmilyen összegből, százalékból vagy pushból nem tud elrejtett tételre következtetni.
