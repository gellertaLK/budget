# Budget

Kétszemélyes családi költéskövető (Laravel 13, Inertia 3, React 19, Postgres, Docker).
A terv: [docs/superpowers/specs/2026-12-21-penz-design.md](docs/superpowers/specs/2026-12-21-penz-design.md).

## Fejlesztői környezet

Minden php/composer/artisan/npm parancs a konténerben fut: `docker compose exec app <parancs>`.

```bash
docker compose up -d
```

Első indítás előtt (egyszer):

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
```

Admin felhasználó létrehozása (a jelszót interaktívan kéri):

```bash
docker compose exec app php artisan app:create-admin --name=Fejlesztő --username=dev
```

## Portok

| Szolgáltatás  | Cím                   |
| ------------- | --------------------- |
| Webalkalmazás | http://localhost:8081 |
| Postgres      | 127.0.0.1:5434        |
| Vite          | localhost:5175        |

## Ellenőrzések

```bash
docker compose exec app php artisan test
docker compose exec app composer types:check
docker compose exec app php artisan wayfinder:generate --with-form
docker compose exec app npm run types:check
docker compose exec app npm run check
docker compose exec app npm run test:js
```

A `composer lint` és az `npm run check:fix` után a fa tiszta marad.

## Éles szerver (budget.gellerta.cc)

Az alkalmazás ugyanazon a netcup szerveren fut (Debian 13, `37.120.160.252`), mint az Activity: https://budget.gellerta.cc. A szerver fájljai a `deploy/` mappában vannak (`deploy/budget` az alkalmazás képe és compose fájlja, `deploy/server` a szkriptek és a systemd egységek). A sima `http://` címről az nginx átirányít a `https://` címre (a bejelentkezési süti csak https-en működik). A szolgáltatások: `app` (php-fpm), `web` (nginx, `budget-web` aliasszal az `edge` hálózaton), `scheduler` (`php artisan schedule:work`, a bankszinkronokhoz) és `postgres`.

**Belépés a Cloudflare Accessen át:** az oldalt nem lehet közvetlenül elérni, a Cloudflare Access védi.

1. A `gellerta-vps` alagútban a `budget.gellerta.cc` nyilvános útvonala a `http://budget-web:80` címre mutat.
2. Zero Trust → Access → Applications → önkiszolgáló alkalmazás a `budget.gellerta.cc` címre.
3. Egyetlen „Allow” szabály a két családtag e-mail-címével (a címek csak a Cloudflare felületén vannak, a repóban nem).
4. Munkamenet hossza: 1 hónap. Belépési mód: One-time PIN (a Cloudflare e-mailben küld kódot).
5. „Public path overrides” (belépés nélkül elérhető útvonalak, hogy a telefonra telepített alkalmazás működjön): `/manifest.webmanifest`, `/apple-touch-icon.png`, `/icon-192.png`, `/icon-512.png`, `/favicon.ico`, `/favicon.svg`.

Az Access mögött az alkalmazásnak saját belépése is van (felhasználónév és jelszó): két réteg védi.

**Frissítés:** a `master`-re feltöltött változást a szerver 5 percen belül magától élesíti (`deploy/server/update.sh`, systemd időzítő). Előtte adatbázismentést készít, aztán felépíti és elindítja az új változatot, és megvárja, hogy az állapotellenőrzés rendben legyen (a migrációk lefutottak, az oldal válaszol). A frissítés csak ezután számít késznek. Ha az építés bukik el, a régi változat fut tovább. Ha az indítás (pl. egy migráció), akkor az oldal leáll, a napló hibát mutat, és a szerver 5 percenként újrapróbálja, amíg javítás nem érkezik. Ezért a `master`-be csak ellenőrzött, működő kód kerüljön. Kézi frissítés: `systemctl start budget-update`.

**Biztonsági frissítések:** a szerver rendszerét az unattended-upgrades frissíti. A konténereket vasárnaponként 04:15-kor a `deploy/server/refresh.sh` építi újra friss alapképekből (PHP, nginx, Postgres). Az `edge` (cloudflared) frissítését az Activity heti frissítése végzi.

Hasznos parancsok a szerveren:

```bash
cd /srv/budget
journalctl -u budget-update -n 50          # frissítések naplója
journalctl -u budget-backup -n 20          # mentések naplója
journalctl -u budget-refresh -n 20         # heti konténerfrissítés naplója
systemctl list-timers 'budget-*'           # mikor fut legközelebb
docker compose -f deploy/budget/compose.yml ps
docker compose -f deploy/budget/compose.yml logs --tail 100 app
docker compose -f deploy/budget/compose.yml logs --tail 100 scheduler
```

**Mentések:**

- Minden frissítés előtt: `/srv/backups/budget/pre-deploy/`, az utolsó 5 marad meg.
- Minden éjjel 03:30-kor: `/srv/backups/budget/nightly/`, 7 napig marad meg. Ugyanez titkosítva a Cloudflare R2 `gellerta-backups` bucketjébe is felkerül a `budget/` előtag alá.
- Az R2-ben lévő mentések csak az `age` privát kulccsal fejthetők vissza. Ez a jelszókezelőben van, a szerveren nincs.

Visszaállítás a szerveren egy helyi mentésből:

```bash
cd /srv/budget
systemctl stop budget-update.timer           # közben ne induljon frissítés
dc="docker compose -f deploy/budget/compose.yml"
$dc stop app web scheduler
$dc exec -T postgres sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner --no-privileges' < /srv/backups/budget/nightly/<fájl>.dump
$dc start app web scheduler
systemctl start budget-update.timer
```

Visszaállítás az R2-ből:

1. Töltsd le a `.dump.age` fájlt (Cloudflare → R2 → `gellerta-backups` → `budget/`).
2. Fejtsd vissza a saját gépeden: `age -d -i age-key.txt -o mentes.dump <fájl>.dump.age`.
3. Másold fel `scp`-vel a szerverre, és állítsd vissza a fenti paranccsal.

**Titkok:** csak a szerveren vannak, 600-as joggal, a Gitben nem.

- `/srv/budget/.env`: APP_KEY és az adatbázis jelszava (később a bankkapcsolat és az értesítések kulcsai is).
- `/etc/gellerta/backup.env`: az R2-kulcsok (közös az Activityvel).
- `/srv/edge/.env`: a `gellerta-vps` alagút tokenje (az Activity kezeli).
- `/etc/gellerta/budget-enablebanking.pem`: az Enable Banking privát kulcsa (lásd lent).

## Bankok bekötése

A bankadatokat az Enable Banking szolgáltatja (PSD2). A beállítás egyszeri, a kapcsolatot időnként meg kell újítani.

1. **Alkalmazás a Control Panelben:** production környezet, restricted mód, az átirányítási cím pontosan `https://budget.gellerta.cc/bank/callback`. A Control Panel a létrehozáskor letölthető privát kulcsot ad, és megmutatja az alkalmazás azonosítóját (az nem titok).
2. **A kulcs helye:** a szerveren `/etc/gellerta/budget-enablebanking.pem`, `640 root:33` joggal (`chown root:33 ... && chmod 640 ...`; a 33 a `www-data` csoport a konténerben). A compose csak olvasható módban csatolja be az `app` és a `scheduler` konténerbe `/run/secrets/enablebanking.pem` néven. A kulcs sosem kerül a Gitbe, és nem nyitjuk meg.
3. **Beállítás a `/srv/budget/.env` fájlban:** `ENABLE_BANKING_APP_ID=<az alkalmazás azonosítója>` és `ENABLE_BANKING_KEY_PATH=/run/secrets/enablebanking.pem`.
4. **Sorrend:** a kulcsfájlnak már léteznie kell a szerveren, mielőtt ez a compose-változás élesedik, mert a csatolás szándékosan hangos hibával leáll, ha a fájl hiányzik.
5. **Számlák bekötése:** a Control Panelben az „Activate by linking accounts” lépéssel mind az öt számlát be kell kötni. Mindkét házastárs a saját bankjába lép be a saját telefonján (a feleség az OTP-ba és a saját Revolutjába).
6. **Megújítás:** a bank hozzáférése 90–180 naponként lejár. Ilyenkor az alkalmazás „Bankok” oldalán újra be kell kötni a kapcsolatot.
7. **Szinkron figyelése:** naponta kétszer fut, 06:00-kor és 18:00-kor. A futás kimenete (az összegző `N kapcsolat, M új tétel, K hiba` sor és a hibakódok) a scheduler konténer naplójába kerül: `docker compose -f deploy/budget/compose.yml logs --since 24h scheduler`. A futás végén mindenki kap egy push értesítést („12 új tétel szinkronizálásra került”), akinek látható új tétel érkezett; a kimenet utolsó sora (`N értesítés az új tételekről`) ezt számolja. Kikapcsolni a Beállítások → Értesítések oldalon lehet, fiókonként. A `journalctl -u budget-update` csak a telepítések naplója, a szinkroné nem. Kézi futtatás: `docker compose -f deploy/budget/compose.yml exec scheduler php artisan budget:sync`.
8. **PSD2-korlát:** számlánként naponta legfeljebb 4 felügyelet nélküli lekérés engedélyezett. A napi két futás ez alatt marad.

## CIB-kivonat betöltése

A banki lekérés (PSD2) csak a közelmúltat adja vissza; a régebbi tételek a CIB netbankból letöltött havi PDF-kivonatokból tölthetők be.

- **Hol:** az admin a „Bankok” oldalon a CIB-számla sorában a „Kivonat betöltése” hivatkozásra kattint. Egyszerre legfeljebb 12 PDF (egyenként legfeljebb 10 MB) választható, de a fájlok együtt legfeljebb 20 MB-osak lehetnek (ennyit enged át a kiszolgáló egy kérésben).
- **Mi kerül be:** csak a banki lekérés első tétele előtti időszak. Ami ugyanazon a napon vagy utána van, az már megvan a bankból, azt a kivonatból sosem töltjük be. Ha a számlának még nincs banki tétele, a kivonat minden tétele betölthető. A kivonat IBAN-jának egyeznie kell a számláéval.
- **Előnézet:** a „Betöltés” előtt az „Előnézet” megmutatja fájlonként az időszakot és a tételszámokat. A „betöltendő” az új tételek száma; a „már megvan a bankból” a banki tétellel párosított vagy a banki időszakba eső tételeké; a „már betöltve” a korábban betöltött tételeké. Az „összevetés” sor azt mutatja, hogy a banki időszakba eső kivonati tételekből hány talált azonos napú és összegű banki tételt, és ezek közül hány egyezik szövegre és partnerkulcsra is. Hibás fájlnál (például más számlához tartozik, vagy az egyenleg nem stimmel) a „Betöltés” le van tiltva.
- **Újrafeltöltés biztonságos:** ugyanazt a hónapot kétszer feltöltve nem keletkezik duplikátum, a már betöltött tételeket az előnézet „már betöltve”-ként jelzi.
- **A fájl nem marad meg:** a PDF csak a feltöltés idejére kerül a szerver ideiglenes mappájába; sem a fájl, sem a szövege nem kerül tárolásra vagy naplóba.
- **Betöltés közben:** ha épp banki lekérés fut, a betöltés üzenettel elutasítja a kérést; pár perc múlva újra lehet próbálni.
- **Helyi ellenőrzés:** `php artisan budget:statement-check <fájlok>` kiírja fájlonként a tételek számát, az időszakot és az egyenleg-ellenőrzés eredményét, a kivonat szövegét nem.

## Besorolás

Minden bankszinkron után az automatika ebben a sorrendben fut:

1. **Átvezetés-felismerés:** a saját számlák közti mozgások párját megtalálja, és átvezetésnek jelöli.
2. **Szabályok:** sorrendben haladnak, az első illeszkedő nyer.
3. **Tanulás:** ugyanannak a partnernek a legutóbbi kézi besorolását követi.
4. **Ami marad,** besorolatlan.

Az automatika csak az egyrészes, besorolatlan vagy automatikusan besorolt tételekhez nyúl. A kézzel besorolt és a megosztott tételeket, valamint az átvezetések két oldalát sosem írja felül.

Újrafuttatás: `php artisan budget:categorize` (élesben a `scheduler` vagy az `app` konténerben, mint a fenti parancsok: `docker compose -f deploy/budget/compose.yml exec scheduler php artisan budget:categorize`).

A szabály „üres” egyezése a szöveg nélküli tételekre illik (például a partner és a közlemény nélküli hiteltörlesztés); összegsávval és iránnyal együtt érdemes használni.

Az „Elrejtés” szabály csak az admin saját számláin hat, a családtag számláin soha. A szabály törlése nem teszi újra láthatóvá azt, amit már elrejtett.

Használatban lévő kategória törlésekor az alkalmazás megkérdezi, hová kerüljenek a tételei és a szabályai (csak azonos típusú kategóriába), majd újra lefuttatja az automatikát.
