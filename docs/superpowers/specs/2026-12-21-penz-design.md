# Budget – családi költéskövető – terv

Dátum: 2026-12-21 · Állapot: jóváhagyva (2026-12-21)

Jelölés: ami **(saját döntés)** jelölésű, azt én (Claude) javasoltam vagy döntöttem el. A többit a megrendelő kérte, vagy jóváhagyta.

A szövegben „admin” a megrendelő, „tag” a felesége. Mindketten a háztartás tagjai.

## Cél és indok

A megrendelő hosszabb időtávon szeretné látni, hogy a háztartás pénze mire és mennyi megy el, és hol lehetne spórolni. Kategóriánként szeretne figyelmeztetési küszöböt beállítani, ami átlépéskor értesítést küld a telefonjára. A grafikonok is számítanak.

Ma ez sehol nincs egyben: a költések öt számlán, négy bankban oszlanak meg, két ember között.

## Célok

- **A banki tételek maguktól, naponta beérkeznek** mind az öt számláról:
    - admin: CIB, Revolut, UniCredit (lakáshitel-számla);
    - tag: OTP, Revolut.
- **A régebbi időszak betölthető** a bankokból letöltött fájlokból, hogy a hosszú távú kép az első naptól meglegyen.
- **Minden költés kategóriát kap**, és jelölve van, kire ment: közös, admin vagy tag. A besorolás nagyobbik részét szabályok és a korábbi döntések alapján a program maga végzi.
- **A saját számlák közti mozgás nem számít költésnek.** Ilyen a CIB → Revolut feltöltés, a CIB → UniCredit havi utalás és a házastársak közti utalás.
- **Grafikonok és kimutatások** mutatják, mire mennyi megy el, és hol van spórolási lehetőség.
- **Felhasználónkénti küszöbök:** kategóriánként havi összeg, ami átlépéskor web push értesítést küld.
- **Két felhasználó:**
    - Az admin bármelyik saját tételét vagy saját számláját elrejtheti a tag elől.
    - Az elrejtett tétel a tag számára semmilyen formában nem létezik.

## Nem célok

- Utalás indítása, fizetés (PISP). Csak olvasunk a bankokból.
- Borítékos költségvetés, megtakarítási célok, befektetések, vagyonkimutatás, számlaegyenlegek.
- Blokk- vagy számlafotó feldolgozása.
- Elszámolás a házastársak között („ki mennyivel tartozik”).
- Összevetés a KSH háztartási átlagával. Ez később jöhet, az első változatba nem kell. **(saját döntés)**
- Függőben lévő (még nem könyvelt) kártyás tételek. Az első változat csak a könyvelt tételeket hozza be. **(saját döntés, lásd lent)**
- Natív mobilalkalmazás. Webes alkalmazás lesz, telefonra a kezdőképernyőhöz adható.
- Több háztartás, több mint két felhasználó.

## Anti-célok (ami kudarc volna, még ha működik is)

- **Valódi banki adat a repóban**, tesztadatban, naplóban vagy bármilyen külső szolgáltatónál. Külső szolgáltatónak számít a fejlesztés során Claude is. **(saját döntés)**
    - Az üzemeltetéshez elfogadott szolgáltatók:
        - netcup (a szerver);
        - Cloudflare (alagút és Access; a forgalom náluk visszafejtve halad át, ugyanúgy, mint az Activitynél);
        - Enable Banking (az adat forrása);
        - R2 (csak a titkosított mentés).
- **Az elrejtett tétel a tag számára bármilyen úton kikövetkeztethető.** Ilyen út lehet:
    - egy lista, egy összeg, egy grafikon, egy kimutatás vagy egy értesítés;
    - a szabályok listája;
    - egy számla neve.
- **Kettős számolás:** egy átvezetés költésként is megjelenik.
- **Csendes leállás:** egy számla lekérése (például lejárt banki hozzájárulás miatt) leáll, és ezt senki nem veszi észre. Utána hetekig hiányos a kép.

## Kiindulás (tények)

- **Szerver:** az Activity-vel közös netcup VPS (Debian 13, 2 vCore, 3,8 GB RAM, 2 GB swap). A Cloudflare-alagút (`gellerta-vps`, `edge` compose-projekt) és a közös `edge` Docker-hálózat már működik.
    - **Minta az üzemeltetéshez:** az Activity `deploy/` mappája. Ebben van a frissítés 5 percenként a `master`-ről, a kötelező egészség-ellenőrzés, az éjszakai, age-dzsel titkosított mentés az R2-be, és a vasárnapi képfrissítés.
- **Technika:** ugyanaz, mint az Activitynél: Laravel 13, PHP 8.4, Postgres 18, Inertia + React + TypeScript + Tailwind (Laravel React starter kit), Fortify (belépés felhasználónévvel), Vite+. A fejlesztés Dockerben megy, natív Windowson.
- **Enable Banking** (PSD2 adatgyűjtő):
    - **Ingyenes mód:** a „restricted” mód ingyenes, nem üzleti használatra, és csak a vezérlőpulton előre bekötött („linked”) számlákhoz enged hozzá.
    - **Bankok:** a megrendelő a vezérlőpulton ellenőrizte, hogy mind a négy bank elérhető éles módban, számlainformációval (AISP): CIB Bank (HU), OTP Bank (HU), UniCredit Bank (HU) és Revolut (LT).
    - **Hozzájárulás:** a bankok 90–180 naponként újra belépést kérnek.
    - **Visszamenőleg** a bankok bekötés után jellemzően csak kb. 90 napot adnak.
    - **Lekérési korlát:** a sűrű lekérést korlátozza.
- **Fájlok a régebbi időszakhoz:**
    - Az OTP a számlatörténetet időszakra szűrve xls-ben adja.
    - A Revolut CSV-t ad, egyedi tranzakció-azonosító nélkül, UTC időpontokkal.
    - A CIB és a UniCredit exportformátuma még nem ismert.
    - **Az első szinkron után (2026-12-28):**
        - A Revolut és a UniCredit a banki lekérésen át a teljes 12 hónapot megadta.
        - A CIB a banki lekérésen át csak 89 napot ad.
        - A CIB kivonatot PDF-ben ad, és csak a legutóbbi 6 hónapra.
- **Lakáshitel:** az admin havonta egy összeget utal a CIB-ről a UniCreditre. Onnan vonják le a lakáshitel törlesztőjét és a lakásbiztosítás díját.
- **Más pénzmozgás nincs:** nincs hitelkártya, SZÉP-kártya, közös vagy megszűnt számla. Ez az öt számla a teljes kép.
- **A múlt:** 12 hónap. A CIB legfeljebb egy évre visszamenőleg ad számlatörténetet.
- **Telefonok:** az adminnak iPhone-ja van, a tagnak Pixel 8a.

## Megfontolt megközelítések

1. **Saját alkalmazás, az Activity mintájára. (választott)**
    - Pontosan azt tudja, amit a megrendelő kért: elrejtés, felhasználónkénti küszöb háztartási vagy saját összegre, web push, spórolási kimutatások, magyar felület.
    - Az üzemeltetés a már bevált Activity-mintát követi.
    - Ez a legtöbb munka.
2. **Firefly III egy saját kiegészítővel.** Elvetve.
    - Tételenkénti elrejtést a másik felhasználó elől nem tud: egy könyvelést vagy közösen látnak, vagy külön vezetnek.
    - Két rendszert kellene karbantartani, a felülete könyvelői szemléletű, és nincs „közös vagy személyes” nézete.
3. **Actual Budget.** Elvetve: borítékos költségvetésre épül, és elrejtést sem tud.

## Felépítés

### Projekt és üzemeltetés (saját döntés)

- **Név, cím, repó:**
    - az app neve „Budget”;
    - külön privát repó: `gellertaLK/budget`, helyben `F:\myProjects\Penz`;
    - cím: `budget.gellerta.cc`.
    - A megrendelő bármelyiket átnevezheti.
- **Telepítés:** ugyanarra a szerverre, saját compose-projektként (`budget`), a `/srv/budget` mappába, csak olvasásra jogosult deploy key-jel.
    - A webes konténer az `edge` hálózatra csatlakozik, `budget-web` aliasszal.
    - Az alagút új útvonala: `budget.gellerta.cc` → `http://budget-web:80`.
- **Az Activity mintáját követi:**
    - frissítés 5 percenként a `master`-ről, egészség-ellenőrzésre várva;
    - éjszakai titkosított mentés az R2-be, `budget/` előtaggal, ugyanazzal az age-kulccsal;
    - vasárnapi képfrissítés;
    - http → https átirányítás, Secure süti.
- **A szerver szkriptjei:** az Activity szkriptjeit le lehet másolni, vagy közössé lehet tenni. Ez a builder döntése, de az Activity működése nem változhat.
- **Védelem:**
    - Cloudflare Access a cím előtt. A szabálya két e-mail-címet enged be: az adminét és a tagét. A címeket a megrendelő adja meg a beállításkor.
    - Az Access-munkamenet 30 napig él, hogy a telefonos app ne kérjen gyakran újra belépést.
    - Az Access mögött az app saját belépése (felhasználónév + jelszó).
- **Access és a telepített app (a megrendelő döntése):**
    - **Első feladat:** a megvalósítás első feladata egy próba valódi eszközökön. Az admin iPhone-ján a kezdőképernyőhöz adott appal, a tag Pixel 8a-ján Chrome-mal kell ellenőrizni:
        - a belépést az Access-en át;
        - hogy az Access-süti eljut-e az apphoz;
        - a lejárt Access-munkamenet utáni újrabelépést;
        - a web push értesítést.
    - **A Cloudflare-megoldás, amit először ki kell próbálni:**
        - Bypass-szabály csak a pontos statikus útvonalakra: manifest, ikonok. Mindent mást az Access véd.
        - A service worker csak az értesítéseket kezeli: nincs benne `fetch`-kezelő, nem gyorsítótáraz. Így nem tudja elnyelni az Access átirányítását a belépőoldalra.
        - Ha egy háttérkérés (Inertia) az Access átirányítása miatt elakad, az app teljes oldalbetöltéssel újra az Access belépőoldalára visz. Nem ad csendes hibát.
        - Előtte a builder átnézi a Cloudflare saját dokumentációját.
    - **Ha ez nem megy:** az Access lekerül, és helyette az app saját kétlépcsős belépése védi (jelszó + hitelesítő app kódja, a Fortify beépített funkciója).
- **Titkok:** csak a szerveren vannak, 600-as jogosultságú fájlokban: az Enable Banking alkalmazás-azonosítója és privát kulcsa, a VAPID-kulcsok és az `APP_KEY`.

### Felhasználók és jogosultságok

- **Felhasználók:** kettő van, regisztráció nincs. Egy artisan parancs hozza létre őket; jelszó nem kerül a repóba.
- **Mindketten:**
    - látják a nem elrejtett tételeket mind az öt számláról;
    - besorolhatják a tételeket (kategória, kire ment, megosztás, megjegyzés);
    - kezelik a saját bankkapcsolataikat;
    - kezelik a saját küszöbeiket;
    - bekapcsolják az értesítéseket a saját eszközeiken.
- **Csak az admin:**
    - kezeli a kategóriákat és a szabályokat;
    - tölti be a régebbi időszak fájljait;
    - kezeli a számlák beállításait (követett-e, elrejtett-e, kié);
    - rejt el.
    - **(saját döntés)**

### Elrejtés

- **Mit rejthet el az admin:**
    - egy tételt, ami az ő számláján van, vagy annak csak egy részét. Például a bevásárlás mellett vett ajándékot: ilyenkor a tag a tételt a látható részek összegével látja. **(saját döntés:** az elrejtés a részeken van, nem a tételen; egy tétel elrejtése = minden része elrejtve)
    - egy teljes saját számlát;
    - szabállyal tételeket, például egy bolt minden tételét.
- **24 órás késleltetés:** az admin számláiról érkező új tételek a tagnak csak a beérkezésük után 24 órával jelennek meg. Ez az admin ideje, hogy elrejtse őket, külön jóváhagyás nélkül.
    - Az admin és a tag saját számláinak tételei azonnal látszanak a tulajdonosuknak.
    - Az admin számláinak tételei a tagnál a késleltetés alatt sehol nem számítanak bele semmibe: listába, összegbe, küszöbbe.
    - Ugyanez érvényes a fájlból betöltött tételekre.
- **A tag tételei:** a tag számláin lévő tételt az admin nem rejtheti el. **(saját döntés)**
- **Visszafelé nincs elrejtés:** a tag nem rejthet el semmit. Ha később kell, a tag saját tételeire utólag is hozzáadható.
- **Mit jelent a tagnak:** az elrejtett tétel és az elrejtett számla nem jelenik meg neki:
    - listában, keresésben;
    - összegben, grafikonon, kimutatásban;
    - a küszöbei számításában és az értesítéseiben;
    - átvezetés-párként sem.
    - azonosítóként sem: a tagnak menő adatokban és címekben a tételek, a számlák és a bankkapcsolatok véletlen azonosítóval szerepelnek, nem sorszámmal, mert egy kimaradó sorszám elárulná az elrejtett számlát. **(a megrendelő döntése, 2026-12-29)**
- **A szabályok listája:** a tag nem látja, mert az elárulná az elrejtést.
- **Az admin nézete:** mindent lát, az elrejtett tételeket megjelölve.
- **Hogyan kell megoldani:** a szűrésnek a lekérdezések szintjén, egy helyen kell történnie (például egy közös „látható tételek” lekérdezési hatókörrel), nem a felületen. Minden összesítés erre épüljön.

### Bankkapcsolat (Enable Banking)

- **Előkészítés a vezérlőpulton**, egyszer, a megrendelővel:
    - éles alkalmazás „restricted” módban;
    - visszatérési cím: `https://budget.gellerta.cc/bank/callback` (a pontos útvonal a builderé);
    - mind az öt számla bekötése. A tag a saját bankjaiba maga lép be.
- **Bekötés az appban:**
    - Egy felhasználó a „Bankjaim” oldalon elindítja a bekötést. Kiválasztja a bankot, a bank oldalán belép, majd visszatér.
    - Ezután kiválasztja, mely számlákat kövesse a program.
    - A kapcsolat és a számla tulajdonosa a bekötő felhasználó.
- **Lekérés:**
    - naponta kétszer, 06:00-kor és 18:00-kor (Europe/Budapest), ütemezett feladatként, minden aktív kapcsolatra. **(saját döntés)**
    - Mindig az utolsó lekérés előtti 7 naptól kér, hogy a későn könyvelt tételek is beérjenek.
    - A duplikátumokat a program kiszűri.
- **Csak könyvelt tételek:** az első változat csak a könyvelt tételeket hozza be. **(saját döntés)**
    - Indok: a függő és a könyvelt tételek párosítása bankonként más, és hibalehetőség.
    - Ára: egy kártyás vásárlás 1–3 nap késéssel jelenik meg, a küszöb-értesítés is ennyit késhet.
- **Hozzájárulás lejárata:**
    - Lejárat előtt 10 és 3 nappal web push értesítés megy a kapcsolat tulajdonosának.
    - Lejárat után a program figyelmeztető sávot mutat a tulajdonosnak és az adminnak, amíg a kapcsolatot nem kötik be újra.
- **Hibás lekérés:** ha egy kapcsolat lekérése egymás után háromszor hibát ad, értesítés megy a tulajdonosnak és az adminnak. A hiba oka bekerül a naplóba, tételadat nem.
- **Pénznem:**
    - A tételek a számla pénznemében érkeznek.
    - A nem forintos tételek (Revolut) forintra számolva is tárolódnak, a terhelés napjának MNB-középárfolyamán. **(saját döntés)**
    - Minden összesítés forintban megy.

### Régebbi időszak fájlból

- **Ki és hogyan:** az admin tölti fel, számlánként. A program felismeri a bank formátumát (CIB, OTP, Revolut, UniCredit).
- **Mennyit:** a bekötés előtti 12 hónapot.
- **Átfedés a banki lekéréssel:** egy számlánál a fájlból csak a banki lekérés első napja előtti tételek kerülnek be, az ugyanarra az időszakra eső sorokat kihagyja. Így a fájl és a banki lekérés között nem kell duplikátumot keresni. **(saját döntés)**
- **Többszöri feltöltés:**
    - Ugyanaz a fájl kétszer feltöltve sem ad dupla tételt.
    - Ha egy napon ugyanannál a boltnál ugyanannyi két valódi tétel van, mindkettő megmarad.
- **Mintafájlok a formátumokhoz:** a megrendelő mindegyik bankból letölt egy-egy exportot. **(saját döntés)**
    - **Maszkolás:** a builder ír egy helyben futó maszkoló szkriptet. A szkript megtartja a szerkezetet: oszlopokat, elválasztót, kódolást, dátum- és számformátumot. A neveket, az összegeket, a közleményeket és a számlaszámokat kitalált értékekre cseréli.
    - **Mit lát a builder:** csak a maszkolt kimenetet. Az eredeti fájlt nem olvassa.
    - **A repóban:** sem az eredeti, sem a maszkolt fájl nem kerül be. A tesztekhez a builder a maszkolt minta szerkezete alapján, kitalált adatokból készít mintát.
    - **Sorrend:** minden bank betöltője külön feladat. Amelyik bankból még nincs minta, annak a betöltője a terv végére kerül.
- **Éles hibakeresés:** a builder az éles adatbázisból csak szerkezetet és darabszámot kérdezhet le, tételek tartalmát nem. Kivétel, ha a megrendelő az adott esetre kifejezetten engedélyt ad. **(saját döntés)**
- **Előnézet:** feltöltés előtt a program megmutatja, hány tétel kerül be, mettől meddig, és hány sort hagy ki.
- **Szűkítés (a megrendelő döntése, 2026-12-28):**
    - A Revolut és a UniCredit betöltője nem kell, mert a banki lekérés megadta a teljes évet.
    - Az OTP betöltőjéről akkor születik döntés, amikor a tag csatlakozik.
    - A CIB-nél a havi PDF-kivonat a betöltés útja. **(a megrendelő döntése, 2026-12-30;** részletek: `2026-12-30-penz-cib-statement-import-design.md`**)**
    - A fájlbetöltés ezért külön tervbe kerül, a besorolás után. **(saját döntés)**

### Tételek, kategóriák, „kire ment”

- **Mit tárol a tétel:**
    - számla, dátum, összeg (eredeti pénznemben és forintban), irány (terhelés vagy jóváírás);
    - a partner neve, a közlemény és a bank saját azonosítója, ha van.
    - Dátumnak a vásárlás napját használjuk, ha a bank megadja, különben a könyvelés napját.
- **Megosztás:**
    - Egy tétel egy vagy több részre osztható.
    - Minden résznek saját összege, kategóriája és „kire ment” jelölése van.
    - Alapból egy rész van, és minden összesítés a részekből számol.
    - **(saját döntés:** a megosztás elejétől beépítve olcsó, utólag drága)
- **Kategóriák:** kétszintűek, főkategória és alkategória. Az admin szerkesztheti őket.
    - Minden kategóriának típusa van: kiadás, bevétel vagy átvezetés.
    - **Törlés (a megrendelő kérése, 2026-12-28):**
        - Ha a kategóriát tételek vagy szabályok használják, az admin a törléskor kiválasztja, hová kerüljenek: egy másik, ugyanilyen típusú kategóriába. A tételek és a szabályok egy lépésben átkerülnek oda.
        - A tételek elrejtése, „kire ment” jelölése és összege nem változik, és a kézi besorolás kézi marad.
        - Utána lefut az automatikus besorolás. Így az automatikusan besorolt tételek „kire ment” jelölése az új kategória alapértelmezését követi, ha a szabály nem mond mást.
        - Alkategóriákkal rendelkező főkategória csak az alkategóriák áthelyezése vagy törlése után törölhető. A Bevétel és az Átvezetés nem törölhető.
        - **(saját döntés)** A később jövő küszöböket (3. terv) a törléskor ugyanígy kezelni kell.
    - A kiadás-kategóriába sorolt jóváírás visszatérítés, és csökkenti a kategória költését.
- **Kezdő kategóriák (saját döntés, szerkeszthető):**
    - **Élelmiszer**
    - **Étterem, kávé, kiszállítás**
    - **Rezsi:** áram, gáz, víz, közös költség, internet és telefon
    - **Lakhatás:** lakáshitel, lakásbiztosítás
    - **Háztartási cikk**
    - **Lakberendezés, karbantartás**
    - **Autó, közlekedés:** üzemanyag, szerviz, biztosítás, autópálya, parkolás, bérlet
    - **Ruházat**
    - **Egészség, gyógyszer**
    - **Szórakozás, előfizetések**
    - **Ajándék**
    - **Gyerek**
    - **Utazás**
    - **Adósságrendezés** (a lakáshitelen kívüli tartozások)
    - **Készpénzfelvétel:** kiadásnak számít, mert a pénz ezzel elhagyja a követett számlákat
    - **Egyéb**
    - **Bevétel** (bevétel típusú)
    - **Átvezetés** (átvezetés típusú)
- **„Kire ment”:** közös, admin vagy tag.
    - Minden kiadás-kategóriának van alapértelmezése: „közös” vagy „aki fizette”. Például az Élelmiszer közös, a Ruházat azé, aki fizette.
    - Szabály és kézi besorolás felülírhatja.
    - **(saját döntés)**
- **Besorolatlan tételek:** külön listában jelennek meg, ezeken mindketten dolgozhatnak.

### Automatikus besorolás

A sorrend a következő:

1. **Átvezetés-felismerés.**
    - Átvezetés, ha a partner számlaszáma (IBAN) a háztartás egyik követett számlája.
    - Átvezetés az is, ha az egyik követett számláról ugyanannyi pénz megy ki, amennyi 3 napon belül egy másikra beérkezik.
    - Mindkét láb „Átvezetés” lesz.
    - Ha csak az egyik láb látszik (a másik számla nincs követve), nem átvezetés: besorolásra vár.
2. **Szabályok** (az admin állítja be, sorrendjük számít).
    - **Feltétel:** a partner neve vagy a közlemény tartalmaz vagy egyezik egy szöveggel; ezen felül szűkíthet számlára, irányra és összegsávra.
    - A feltétel lehet az is, hogy a szöveg **üres**: nincs partner, nincs közlemény, vagy egyik sincs. Például a szöveg nélküli hiteltörlesztéshez, összegsávval együtt. **(a megrendelő döntése, 2026-12-30)**
    - **Eredmény:** kategória, „kire ment”, elrejtés.
    - Egy kézi besorolásnál az admin egy kattintással szabályt csinálhat belőle („mindig így”).
3. **Tanulás.** Ha nincs szabály, a program ugyanannak a partnernek a legutóbbi kézzel besorolt tételét követi: ugyanaz a kategória és ugyanaz a „kire ment”. Az elrejtést nem örökíti.
4. **Ha semmi nem illik:** a tétel besorolatlan marad.

Az automatikusan besorolt tétel jelölve van („automatikus”), és bármikor átírható. A kézi besorolást egy későbbi automatikus futás nem írja felül.

**Pontosítások (saját döntés, 2026-12-28):**

- **Mire hat az automatikus besorolás:** csak egyrészes tételre, ha az besorolatlan, vagy korábban szabály vagy tanulás sorolta be. A megosztott tétel kézi besorolásnak számít.
- **Az átvezetés elsőbbsége:** egy később felismert átvezetés-pár felülírja az automatikus besorolást.
- **Elrejtő szabály:** csak az admin saját számláinak tételeire hat. A tag számláinak tételeit semmilyen módon nem érinti, kategóriát sem ad nekik, mert az elárulná a szabályt.
- **Szabály törlése:** egy szabály soha nem tesz láthatóvá tételt. Ha egy elrejtő szabályt törölnek, az általa elrejtett tételek rejtve maradnak.
- **Tanulás:**
    - Csak olyan kézi besorolásból tanul, amelyet a tétel számlájának tulajdonosa is láthat.
    - Az admin nem elrejtett tétele csak nem elrejtett tételből tanul: elrejtett rész és elrejtett számla tétele nem forrás. Az elrejtett tétele bármelyik saját kézi besorolásából tanulhat. **(a megrendelő döntése, 2026-12-29)**
    - Megosztott tételből nem tanul.
    - A „kire ment” értéke így öröklődik:
        - a közös közös marad;
        - az „aki fizette” az új tétel fizetője lesz;
        - egy konkrét másik személy ugyanaz a személy marad.
- **A partner kulcsa:** a tanulás az egységesített partnernévre épül. Ha a partner neve hiányzik, a kulcs a közlemény első olyan sorából készül, amely nem a bank saját szövege.

### Küszöbök és értesítések

- **A küszöb mezői:** felhasználó, főkategória, havi összeg forintban, és hatókör.
    - A hatókör „háztartás” (alapértelmezett) vagy „csak az enyém”. A „csak az enyém” azokat a részeket számolja, amelyek „kire ment” jelölése az adott felhasználó.
    - A küszöböt mindenki magának állítja be. Ugyanarra a kategóriára a két felhasználó más-más összeget adhat meg.
- **A „háztartás” hatókör** minden látható kiadás-részt számol az adott naptári hónapban. A tagnál ez az elrejtett tételek nélküli összeget jelenti.
- **Ellenőrzés és értesítés:**
    - A program minden lekérés, fájlbetöltés és besorolás-módosítás után ellenőrzi a küszöböket. Akkor is ellenőriz, amikor a tagnál tételek válnak láthatóvá a 24 órás késleltetés után.
    - Átlépéskor egyszer küld web push értesítést küszöbönként és hónaponként, például: „Élelmiszer: 241 300 Ft – a küszöböd 240 000 Ft”.
    - Ha ugyanabban a hónapban újra átlépi, nem küld újat. **(saját döntés)**
- **Web push:**
    - VAPID-kulcsokkal működik, eszközönként kell bekapcsolni.
    - Az app telepíthető webalkalmazás (manifest + service worker), offline működés nélkül.
    - iPhone-on csak akkor kap értesítést, ha az oldal a kezdőképernyőhöz van adva (iOS 16.4 vagy újabb).
- **Egyéb értesítések:** a hozzájárulás lejárata és a hibás lekérés (lásd fent).
- **Új tételek:** a lekérés végén, ha a felhasználónak látható új tétel érkezett, egy értesítés megy neki a darabszámmal: „12 új tétel szinkronizálásra került”. Célja, hogy az admin a 24 órás késleltetés alatt elrejthesse, amit kell. A tagnak csak a saját számláinak új tételei számítanak. A fiók beállításaiban kikapcsolható, alapból be van kapcsolva. **(a megrendelő döntése, 2026-12-30)**
- **Hasznos tartalom:** az értesítés szövege és adata csak azt tartalmazza, amit a címzett az appban is láthat.

### Képernyők (saját döntés)

Telefonra tervezve; a grafikonok asztali gépen is jól olvashatók. A felület magyar. A számok magyar formátumúak (`241 300 Ft`), az időzóna Europe/Budapest.

1. **Áttekintés:**
    - a mostani hónap költése főkategóriánként, a saját küszöbökhöz mért sávval;
    - összevetés a saját 12 havi átlaggal;
    - a besorolatlan tételek száma;
    - a lejáró vagy hibás bankkapcsolatok.
2. **Tételek:**
    - Lista szűrőkkel: hónap, számla, kategória, kire ment, besorolatlan; az adminnál elrejtett is.
    - Szerkesztés: kategória, kire ment, megosztás, megjegyzés; az adminnál elrejtés és „mindig így”.
3. **Grafikonok:**
    - havi költés főkategóriánként, egymásra rakott oszlopokban, 12 vagy 24 hónapra, illetve a teljes időszakra;
    - egy kategória alakulása havonta;
    - megoszlás kire ment szerint (közös, admin, tag);
    - bevétel és kiadás havonta.
4. **Spórolás:**
    - **Rendszeres terhelések:** ugyanannál a partnernél, nagyjából havonta, hasonló összeggel, legalább háromszor. Havi és éves összeggel jelennek meg.
    - **Átlag fölötti kategóriák:** ahol az utolsó 3 hónap átlaga legalább 15%-kal a saját 12 havi átlag fölött van.
    - **Toplisták:** a legtöbb pénzt kapó partnerek, választható időszakra.
    - **„Sok kis tétel”:** az 5 000 Ft alatti tételek havi száma és összege partnerenként és kategóriánként. A 15% és az 5 000 Ft beállítható. **(saját döntés)**
5. **Beállítások:**
    - Bankjaim, Küszöbeim, Értesítések ezen az eszközön;
    - az adminnak még: Kategóriák, Szabályok, Számlák, Fájlbetöltés (a Bankjaim oldalon a CIB-számlánál), Felhasználók.

A megrendelő kérésére (2026-12-30): hosszú lapon görgetés után jobb alul egy felirat nélküli „vissza a tetejére” nyíl jelenik meg; a felugró üzenetek („Mentve”) felül középen, rövid ideig látszanak.

A megjelenés a builderé. Az Activity-vel azonos alapokra épül (starter kit, Tailwind), a grafikonkönyvtárat a builder választja.

### Adatvédelem és mentés

- **Tesztadat:** valódi banki adat nem kerül a repóba, a tesztekbe, a mintafájlok közé vagy a naplókba.
- **Tesztek:** az Enable Banking válaszait a tesztekben kitalált adatokkal kell utánozni. Az Enable Banking sandboxa kézi próbára használható.
- **Mentés:** az adatbázis mentése éjszakánként titkosítva megy az R2-be, 30 napig marad meg, ugyanúgy, mint az Activitynél.
- **Megőrzés:** az adat korlátlan ideig megmarad, mert a cél a hosszú távú kép.

## A builderre hagyva

- Az adatbázis szerkezete, a kódszerkezet és az Enable Banking-kliens felépítése.
    - Az Enable Banking API részleteit (JWT-aláírás az app privát kulcsával, bekötés, munkamenet, tételek lapozása, mezőnevek) a hivatalos API-leírás alapján kell ellenőrizni.
- A duplikátumszűrés kulcsa banki lekérésnél. Ahol van banki azonosító, az a kulcs; ahol nincs, a builder választ megbízható kulcsot.
- A partnernevek egységesítése (például „LIDL 0123 BUDAPEST” → „LIDL”) a szabályokhoz és a tanuláshoz.
- A grafikonkönyvtár, a web push csomag és az MNB-árfolyam lekérésének módja.
- A szerver szkriptjeinek közösítése vagy másolása (az Activity működése nem változhat).

## Kockázatok

- **Telepített app és Cloudflare Access iPhone-on:** a kezdőképernyőhöz adott app és a Cloudflare Access belépése együtt még nincs kipróbálva. Más projektek tapasztalata szerint a manifest és az ikonok, a service worker és a lejárt munkamenet okozhat gondot. Ezért az első feladat a próba, és a tartalékmegoldás is el van döntve (lásd „Access és a telepített app”).
- **A „restricted” mód feltételei:** csak saját, nem üzleti használatra szól. A tag számláinak bekötése családi használatban szürke zóna. A megrendelő ezt vállalja.
- **Ismeretlen formátumok:** a CIB és a UniCredit exportja még ismeretlen. A fájlbetöltés ezeknél a mintafájlokon múlik.
- **A banki adatok minősége:** bankonként eltérhet. Lehet, hogy hiányzik a partnernév, vagy a közlemény az egyetlen támpont. Ez az automatikus besorolás arányát rontja, nem a működést.

## Siker

- Két-három hónap után a tételek legalább 90%-a magától kap kategóriát.
- A „mire mennyi” kérdésre egy pillantás a választ: hónapra, évre, kategóriára és arra, kire ment.
- A Spórolás oldal legalább pár konkrét, megfogható tételt mutat, például előfizetéseket vagy átlag fölötti kategóriákat.
- Egy átlépett küszöbről a felhasználó a könyveléstől számítva fél napon belül értesítést kap. A tagnál az admin tételei a 24 órás késleltetés miatt egy nappal később számítanak bele.
- Egy elakadt bankkapcsolat napokon belül kiderül, nem hetek múlva.
