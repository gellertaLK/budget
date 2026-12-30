# Budget – a megrendelő kérései a besorolás után (2026-12-30)

Rövid terv. A fő specifikáció (`2026-12-21-penz-design.md`) érvényes; az itt rögzített döntések bekerültek oda is.

## Miért

A megrendelő két napig kézzel sorolta be a tételeit, és három dolog akadt fenn:

1. A CIB-en havonta érkezik egy hiteltörlesztés, amin semmilyen szöveg nincs, csak az összege fix. Szabályt erre nem lehetett írni, mert a „Szöveg” kötelező.
2. A hosszú listák aljáról nehéz visszajutni a tetejére.
3. A napi két lekérés után szeretné tudni, hogy jött új tétel, hogy amit el akar rejteni, azt még azelőtt elrejtse, hogy a tag látná (a tag az admin tételeit 24 óra múlva látja).

Mellékesen: a „Mentve” buborék szabályok sorozatos mentésénél másodpercekig takarta a Mentés gombot.

## Döntések

### 1. Szabály üres szövegre

- Új „Egyezés”: **üres**, a „tartalmazza” és a „pontosan” mellett. A megrendelő választotta (2026-12-30).
- Üresnél a „Szöveg” mező nem kell, ki van szürkítve; a mentett szabályban a szöveg üres.
- A „Mit vizsgáljon” dönti el, minek kell hiányoznia:
    - partner: se partnernév, se partnerkulcs;
    - közlemény: nincs közlemény;
    - bármelyik: üresnél ez „mindkettő”: se partner, se közlemény. A szabálylistában: „Ha a partner és a közlemény is üres”.
- „Üres” az a szöveg, amiből az egységesítés (ékezet, kis-nagybetű, szóközök) után semmi nem marad, tehát a csak szóközből vagy sortörésből álló is.
- A többi feltétel (számla, irány, összegsáv) ugyanúgy szűkít.
- A „Mindig így” egy partner nélküli tételen eleve „üres” egyezéssel tölti ki az űrlapot; ha a közlemény is üres, „mindkettő” mezővel. **(végső ellenőrzés, 2026-12-30)** A megrendelő a hiteltörlesztéshez szűk tól-ig összegsávot ad meg.
- Éles adat (darabszám, 2026-12-30): a CIB-en 6 tételnek nincs se partnere, se közleménye; ebből 3 kiadás, 4 különböző összeggel. A többi banknál ilyen tétel nincs. Az „üres” + kiadás + összegsáv tehát pontosan a törlesztést fogja meg.

### 2. Vissza a lap tetejére

- Kerek, felirat nélküli gomb felfelé mutató nyíllal, jobb alul, minden oldalon (a közös keretben).
- Akkor jelenik meg, ha a lap több mint egy képernyőnyit le van görgetve; koppintásra a lap tetejére gördül.
- iPhone-on a kezdőképernyő-csík fölött marad.
- A lap alján hely marad neki, így nem takarja el az utolsó gombokat (például a „Következő” oldalt).

### 3. Felugró üzenetek

- Felül középen jelennek meg, 1,5 másodpercig (eddig jobb alul, 4 másodpercig). A hibaüzenetek 5 másodpercig maradnak, hogy telefonon is el lehessen olvasni őket. **(végső ellenőrzés, 2026-12-30)**
- Indok: amíg az egér a buborék fölött van, a buborék nem tűnik el, így az alatta lévő gombra célzás közben ott ragadt. Felül nincs alatta gomb, és nem ütközik a nyíllal.

### 4. Értesítés az új tételekről

- A lekérés (06:00 és 18:00) végén, a besorolás után megy ki, felhasználónként egy.
- Csak akkor, ha az adott felhasználónak látható új tétel jött: legalább 1.
- Szövege: „12 új tétel szinkronizálásra került”. Csak a darabszám, név és összeg nem.
- A szám azokat az ebben a lekérésben érkezett tételeket számolja, amelyeket a felhasználó az értesítés pillanatában lát. A tagnál ez a saját számláinak új tételei; az admin tételei neki 24 óra múlva jelennek meg, és azokról nem kap külön értesítést.
- Koppintásra a Tételek lista nyílik, minden hónappal, a legújabbal elöl (hónap elején is ott vannak az előző hónap végi tételek).
- Kapcsoló a Beállítások → Értesítések oldalon. A fiókra vonatkozik, minden eszközre; alapból be van kapcsolva. Inaktív felhasználó nem kap.

## Megközelítések

- **Üres szöveg:** (A) új „üres” egyezés — választott; (B) külön jelölőnégyzet „csak szöveg nélküli tételekre” — elvetve, mert ellentmondó szabályt engedne (tartalmazza „X”-et és üres). Az első ötlet, hogy üres szövegnél a szöveg egyszerűen ne számítson, elmaradt: a megrendelő esetére az „üres” biztonságosabb.
- **Felugró üzenetek:** csak rövidíteni nem elég (a buborék rámutatáskor megáll); ezért rövidebb és felülre kerül.
- **Értesítés:** egy összesítő értesítés a lekérés végén, nem kapcsolatonként; így naponta legfeljebb kettő jön.

## A builderre hagyva

- A gomb pontos mérete, árnyéka, a megjelenés küszöbének finomhangolása.
- A kapcsoló pontos helye és szövege az Értesítések oldalon (a terv rögzít egy javaslatot).
