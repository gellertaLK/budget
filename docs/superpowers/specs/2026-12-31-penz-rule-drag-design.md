# Budget – szabályok átrendezése fogd-és-vidd módon – rövid terv

## Cél és indok

A megrendelő (2026-12-31): a Szabályok oldalon a fel-nyíl egy koppintásra kb. 10 másodpercig „gondolkozik”. Fogd és vidd kell, hogy egy szabály egy mozdulattal bárhová kerülhessen, az újraszámolás csak az elengedéskor fusson, és közben egy „dolgozom” réteg jelezze, hogy az app nem fagyott le.

**Ok (a szerver naplója szerint):** minden nyíl-koppintás külön kérés volt, és mindegyik lefuttatta az egész besorolást. A futások egymásra vártak, és visszajelzés híján a felhasználó újra koppintott; 8 koppintás után az utolsó kb. 17 másodperc múlva ért véget. Egy futás valós méretű kitalált adaton (2400 tétel, 87 szabály) helyben 0,6 s.

## Megközelítések

- **@dnd-kit (sortable), egy „teljes sorrend” kérés az elengedéskor – választott.** Érintéssel és billentyűzettel is működik.
- A böngésző saját húzása iPhone-on érintéssel nem működik – elvetve.
- „Hányadik helyre” mező – nem a kért élmény – elvetve.

## Döntések

- Minden sor bal szélén ⋮⋮ fogantyú; csak ezzel lehet húzni (a görgetés nem akad össze vele). Billentyűzettel: szóköz a fogantyún, nyilak, szóköz.
- Elengedéskor a lista azonnal az új sorrendben látszik, és egyetlen `PUT /admin/rules/order` kérés megy a teljes sorrenddel (`ids`).
- A szerver ellenőrzi, hogy az `ids` pontosan a meglévő szabályokat tartalmazza, mindegyiket egyszer. Ha nem (közben változott a lista), nem ment semmit, hibaüzenetet ad („A szabályok listája közben megváltozott, frissítettem.”), és a lista a szerver szerinti sorrendben töltődik újra.
- Mentés: `sort` = (helyezés + 1) × 10, egy tranzakcióban, zárolással; utána egyszer fut a besorolás. Üzenet: „Sorrend mentve, N tétel besorolva.”
- A fel-le nyilak és a régi `move` végpont megszűnnek (a kategóriák nyilai maradnak).
- „Szabályok újrafuttatása…” réteg (áttetsző, forgó jel, a teljes képernyőn, minden kattintást elnyel), amíg a kérés tart: sorrend mentésekor, és a szabály-űrlapon mentéskor és törléskor is.
- Ha nem változott a sorrend (ugyanoda engedte), nem megy kérés.
