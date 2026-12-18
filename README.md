# kwiz.hu

Kvízplatform – PHP + MySQL backend és Svelte (SvelteKit) frontend.

## Mappák

- `backend/` – natív PHP API, MySQL séma és migrációk, SSE szerver
- `frontend/` – SvelteKit + Tailwind frontend
- `minta_kviz_import.txt` – példa kvíz import formátum

## Beállítás

1. Backend: másold a `backend/.env.example` fájlt `backend/.env` néven, és töltsd ki az adatbázis és a JWT adatokat.
2. Adatbázis: futtasd a `backend/schema.sql`, majd a `backend/migrations/` fájlokat.
3. Frontend: `cd frontend && bun install`, majd `bun run dev`.
