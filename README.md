# DocMind — AI Document Tool

Upload **PDF, DOCX or TXT**, and DocMind extracts the text, splits it into searchable
chunks, summarizes it and answers questions with chunk citations.

**No paid AI key is required.** The default provider is a local engine:
extractive summarization (most important original sentences) + keyword retrieval
over chunks. If you later want remote answers, set your own OpenAI-compatible
key in `.env` — any failure falls back to local automatically.

Built by MD. ABDUL AZIZ SAMRAT — Software Engineer · Laravel Backend & Vue/React Frontend.

## Stack

- **Backend:** Laravel 13 raw API + Sanctum token auth, PHP 8.3+
- **Frontend:** React 19 + TypeScript + Tailwind CSS 4 (Vite), reusable UI/API helpers
- **Database:** SQLite locally, PostgreSQL/MySQL in production
- **AI:** pluggable provider (`config/ai.php`) — `local` default, optional `openai_compatible`

## Features

- Auth (register / login / logout), documents private to their owner
- Upload PDF / DOCX / TXT (drag & drop, max 10 MB configurable), dependency-free text extraction
- Chunking (~1000 chars, sentence-aware), keyword extraction, full-text + chunk search
- Library with tags and tag filtering
- Summarize (local extractive or optional remote), export summary as Markdown
- Ask questions — answers grounded in chunks with citations, history saved
- Usage statistics dashboard (uploads, summaries, questions, searches, exports)
- Dark mode, responsive Tailwind UI

## Quick start

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm install
npm run build        # or: npm run dev
php artisan serve
```

Demo login after seeding: `demo@docmind.test` / `password`
(includes a sample document to summarize and ask about).

> Home PC note: Laravel 13 needs PHP 8.3+. On PHP 8.2 use the office PC / Docker.

## Optional remote AI provider

```env
AI_PROVIDER=openai_compatible
AI_BASE_URL=https://api.openai.com/v1
AI_API_KEY=your-own-key
AI_MODEL=gpt-4o-mini
```

Works with any OpenAI-compatible `/chat/completions` endpoint. Never commit a real key.
If the key is missing, expired or the endpoint fails, DocMind silently uses the local engine.

## Tests

```bash
php artisan test     # 8 feature tests: auth, TXT/DOCX/PDF extraction, chunking,
                     # local summary/Q&A + citations, search, export, usage,
                     # owner isolation, remote-provider fallback
npm run typecheck
npm run build
```

## CI / free demo

- CI template: `docs/github-actions/ci.yml` — copy to `.github/workflows/ci.yml` and push
  (the assistant GitHub token has no workflow scope, so this one copy is manual).
- Free demo: Render (Docker, `render.yaml`) + Neon PostgreSQL — see `docs/DEPLOYMENT.md`.
  Uploaded files live on the container disk, so on free Render they reset on redeploy;
  extracted text, chunks and summaries stay in the database.

## Known limits

- Scanned/image PDFs need OCR — DocMind reports "no readable text" instead of guessing.
- Local Q&A is keyword retrieval: great for "what does it say about X", not a reasoning model.
  The optional remote provider covers that case with the same citations.
