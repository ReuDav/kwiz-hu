# kwiz.hu

Kvízplatform – PHP + MySQL backend és Svelte (SvelteKit) frontend.

## Mappák

- `backend/` – natív PHP API, MySQL séma és migrációk, SSE szerver
- `frontend/` – SvelteKit + Tailwind frontend
- `minta_kviz_import.txt` – példa kvíz import formátum

## Beállítás

1. Backend: másold a `backend/.env.example` fájlt `backend/.env` néven, majd töltsd ki a kötelező értékeket (lásd lent).
2. Adatbázis: futtasd a `backend/schema.sql`, majd a `backend/migrations/` fájlokat.
3. Frontend: `cd frontend && bun install`, majd `bun run dev`.
4. Valós idejű frissítés (SSE): külön folyamatként `php backend/sse-server.php` (alapból `127.0.0.1:8001`). Enélkül a játék pollinggal működik, csak lassabban frissül.

## Kötelező .env beállítások (`backend/.env`)

A backend minden kérésnél és CLI indításnál ellenőrzi a beállításokat. Hiba esetén webes kérésnél 500-as JSON hiba, CLI-ben 1-es kilépési kód jön a hiba leírásával.

- `JWT_SECRET` – kötelező saját, legalább 32 karakteres véletlen titok. A mintaérték és a rövid titok elutasított. Generálás: `php -r "echo bin2hex(random_bytes(32));"`. Saját titok nélkül a backend nem indul el.
- `APP_DEBUG` – csak `0` fogadható el. `1` vagy bármilyen más érték esetén a backend nem indul el.
- `CORS_ALLOWED_ORIGINS` – pontos kliens eredetek vesszővel elválasztva (protokoll + hoszt + opcionális port), pl. helyben `http://localhost:5173,http://127.0.0.1:5173`, élesben `https://kviz.hu`. A `*` wildcard, a záró perjeles vagy hibás cím elutasított. Csak a felsorolt eredetek kapnak CORS engedélyt, az SSE kiszolgáló is ezt a listát használja.
- SMTP / e-mail – helyi fejlesztéshez `MAIL_DRIVER=log` (a levél a `backend/storage/mails` mappába kerül). Élesben `MAIL_DRIVER=smtp`, és kötelező: `MAIL_HOST`, `MAIL_PORT` (1–65535), `MAIL_SECURE` (`tls`, `ssl` vagy `none`), érvényes `MAIL_FROM`, valamint nem üres `MAIL_FROM_NAME`. Ha `MAIL_USER` be van állítva, `MAIL_PASS` is kell, és fordítva. Az SMTP beállításokat induláskor ellenőrzi a backend; hiányos vagy hibás értéknél nem indul el.
- Adatbázis: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.
- Egyéb: `FRONTEND_URL` (jelszó-visszaállító link), `BACKEND_URL` (feltöltött média URL-ek), `TINYPNG_API_KEY` (képtömörítés), `OLLAMA_URL` és `AI_MODEL` (AI kvízgenerátor).
- A `backend/.env` fájl nincs verziókövetve; ne oszd meg és ne commitold.

## Takarítás

A régi adatok törlésére takarító szkript használható:

- próba: `php backend/scripts/cleanup.php --dry-run`
- törlés: `php backend/scripts/cleanup.php`

Alapból 30 napnál régebbi munkameneteket, résztvevőket és válaszokat, a lejárt vagy felhasznált jelszó-visszaállító tokeneket, valamint a lejárt/elavult rate limit sorokat törli. A megőrzési idők opciókkal állíthatók (pl. `--days=30`, `--rate-days=7`), a részleteket a `--help` mutatja. Élesben érdemes napi cron feladatként futtatni.

## Médiafeltöltés

- A képek feltöltése a szerkesztőben feltöltőgombbal történik (JPG/PNG/WebP, max. 10 MB), a mentés WebP formátumban történik.
- A rajzok (max. 5 MB), hangválaszok (max. 15 MB) és videóválaszok (max. 30 MB) fájlként, nem base64-ként tárolódnak. A hang és videó az eredeti formátumában tárolódik.
- A fájlok a `backend/storage/media/` mappába kerülnek, kiszolgálásuk a `backend/api/media/file.php` végponton át történik, a fájlhoz tartozó MIME-típussal.
- A képek WebP-be konvertálása a TinyPNG API-val történik, ha a `TINYPNG_API_KEY` be van állítva a `backend/.env` fájlban. Kulcs nélkül a GD könyvtár végzi a konverziót.
- A média URL-jeihez a `BACKEND_URL` változó állítja be a backend nyilvános alapcímét (alapból `http://127.0.0.1:8000`).
