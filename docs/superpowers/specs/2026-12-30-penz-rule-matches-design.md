# Szabály találatai („szem”) – terv

## Cél és miért

A tulajdonos a meglévő szabályokat akarja ellenőrizni, és szükség esetén finomhangolni:

- látni, mely tételekre illik egy szabály;
- látni, hogy ezek közül melyiket sorolta be ténylegesen ez a szabály;
- a félresorolt tételt helyben javítani;
- a szabályt egy kattintással szerkeszteni.

Nem cél, hogy egy szabály írása közben, mentés előtt előnézet legyen.

## Megközelítések

- **A) Szabály-szűrő a meglévő Tételek oldalon.** Ezt választotta a tulajdonos. A szerkesztő, a lapozás és a sorok megjelenése megvan és be van próbálva, a helyben javítás ingyen jár.
- B) Külön „Találatok” oldal. Vagy le kell másolni a tételszerkesztőt, vagy nem lesz helyben javítás.
- C) Lenyíló lista szabályonként a Szabályok oldalon. 79 szabálynál telefonon zsúfolt, és szerkeszteni sem lehet benne.

## Működés

### Szem gomb

A Szabályok oldalon minden sor kap egy szem ikont (`Eye`, felirata „Találatok”). A ceruza mellé kerül. A Tételek oldalra visz ezzel a címmel: `/transactions?rule={id}&month=all`.

### Szűrés

- A `rule` paraméter csak az adminnak létezik, a tagnál figyelmen kívül marad, ahogy a `hidden`. Nem létező vagy hibás szabályazonosító esetén 404.
- Illeszkedés: `CategorizationRule::matches()`, ugyanaz, mint a besorolásnál, a `hides` nélkül. A program vizsgálja végig a tételeket, nem az adatbázis (élesben 2338 tétel). Ezekből lesz egy azonosítólista, és a meglévő lekérdezés erre szűr.
- A szűrő együtt él a többivel (hónap, számla, kategória, kedvezményezett, rejtett), ezek tovább szűkítenek. A szemről érkezve „összes hónap” van beállítva.
- A költés-összesítő a szűrt tételekre számol, ugyanúgy, mint ma.

### Sáv a lista fölött

- A szabály leírása ugyanazzal a szöveggel, mint a Szabályok oldalon („Ha a partner tartalmazza: „LIDL” → Élelmiszer”), és a találatszám („23 tétel”).
- A találatok bontása, ha nem mind ez a szabályé, például: „20 ez a szabály · 2 másik szabály · 1 kézzel”.
- Két gomb: „Szabály szerkesztése” és „Szűrő törlése”. Ez utóbbi a sima Tételek oldalra visz, a többi szűrő megmarad.

### Jelölés soronként

Csak szabály-szűrő mellett jelenik meg, a kategória mellett, kis jelvényként. Egy tételre pontosan egy jelölés jut, ebben a sorrendben vizsgálva:

| Jelölés         | Mikor                                                                 |
| --------------- | --------------------------------------------------------------------- |
| „bontott”       | több része van; a gép nem sorol be bontott tételt                     |
| „átvezetés”     | a része `transfer`                                                    |
| „kézzel”        | a része `manual`                                                      |
| „másik szabály” | egy feljebb lévő, erre a tételre ható szabály illik rá                |
| „nem hat”       | rejtő szabály a tag számláján, mert ott a rejtő szabály nem hat       |
| „ez a szabály”  | minden más eset; ilyenkor a besorolás ennek a szabálynak az eredménye |

- „Feljebb lévő, erre a tételre ható” ugyanazt jelenti, mint a Categorizerben: rejtő szabály csak az admin számláján hat.
- A „másik szabály” jelvény link: az elvivő szabály találataira visz, így látszik, melyik szabály nyert.
- A „tanult” állapot nem lehet itt, mert a szabály megelőzi a tanulást. Ha mégis előfordul (például a Categorizer még nem futott le), „ez a szabály” jelenik meg.

### Szerkesztés és visszatérés

- A sáv „Szabály szerkesztése” gombja a szerkesztőt egy `back` paraméterrel nyitja meg, amely a mostani Tételek-címet hordozza.
- Mentés után a szabálymentés a szokásos toasttal oda tér vissza, hogy rögtön látszódjon a hatása.
- A `back` csak saját, `/transactions` kezdetű relatív cím lehet, különben a Szabályok oldalra tér vissza.
- Ha a szabályt törlik, a Szabályok oldalra tér vissza.

## Nem cél

- Előnézet új szabályhoz.
- Szabályok közötti tömeges műveletek.
- Új oldal vagy menüpont.

## Builderre hagyva

- A jelölés kiszámításának helye. Saját osztály legyen, ne a vezérlőben.
- Jelvényszínek és a sáv pontos elrendezése a meglévő stílusban, 390 px-en is olvashatóan.
- Lapozás: a meglévő 100-as lapozás marad, a szűrő a lekérdezésben dől el.
