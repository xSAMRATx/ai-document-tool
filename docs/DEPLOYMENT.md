# DocMind deployment (free demo)

Same pattern as SamMart: Render free web service (Docker) + Neon free PostgreSQL.

## 1. Neon database
1. Create a free project at neon.tech, copy the connection string.
2. It becomes `DB_URL` on Render (`DB_CONNECTION=pgsql` is already in `render.yaml`).

## 2. Render web service
1. New → Web Service → connect `xSAMRATx/ai-document-tool` → runtime **Docker**, plan **Free**.
   `render.yaml` in the repo root pre-fills name, health check (`/up`) and env vars.
2. Set the secret env vars Render asks for:
   - `APP_KEY` — generate locally with `php artisan key:generate --show`
   - `APP_URL` — your Render URL, e.g. `https://docmind.onrender.com`
   - `DB_URL` — Neon connection string
   - `SEED_DEMO=true` only for the first deploy if you want the demo account/document, then set back to `false`.
   - AI stays free: `AI_PROVIDER=local` (default). Add `AI_API_KEY` only if you choose a remote provider.
3. Deploy. Migrations run automatically (`RUN_MIGRATIONS=true`, see `docker/entrypoint.sh`).

## 3. CI/CD (optional, manual copy)
The assistant GitHub token cannot push workflow files, so copy once by hand:
`docs/github-actions/ci.yml` → `.github/workflows/ci.yml`, and
`docs/github-actions/deploy.yml` → `.github/workflows/deploy.yml`, then push.
For CD, add the Render deploy-hook URL as the `RENDER_DEPLOY_HOOK_URL` Actions secret.

## Notes
- Free Render sleeps when idle; first request can take ~30s.
- Uploaded original files are on ephemeral disk and reset on redeploy. Extracted text,
  chunks, summaries, tags and Q&A history live in PostgreSQL and survive.
- Never put a real `AI_API_KEY` in git — Render env vars / local `.env` only.
