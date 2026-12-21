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
