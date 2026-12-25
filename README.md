# DocMind — AI Document Tool

Upload **PDF, DOCX, TXT or MD**, and DocMind extracts the text, splits it into searchable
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

- Auth (register / login / logout, throttled), documents private to their owner on every endpoint
- Upload PDF / DOCX / TXT / MD (drag & drop, max size configurable via `DOCMIND_MAX_UPLOAD_KB`),
  dependency-free text extraction; the real MIME type decides the type, decompressed
  DOCX/PDF content is size-capped against zip-bombs
- Chunking (~1000 chars, sentence-aware), keyword extraction, case-insensitive full-text + chunk search
- Library with tags, tag filtering and load-more pagination; edit title/tags, download the original file
- Summarize (local extractive or optional remote), export summary as Markdown
- Ask questions — per document or across your whole library (`POST /api/ask`), answers grounded in chunks with source-document citations, history saved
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
`AI_BASE_URL` must be `https` so the key never travels in plain text (plain `http` is only
allowed for localhost, e.g. a local Ollama server). If the key is missing, expired or the
endpoint fails, DocMind silently uses the local engine.

## Tests

```bash
php artisan test     # 22 feature tests: auth + throttling, TXT/DOCX/PDF extraction,
                     # chunking, local summary/Q&A + citations, search, export, usage,
                     # owner isolation on every endpoint, remote-provider fallback,
                     # zip-bomb / MIME-spoof / wildcard-search / email-case regressions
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
- A DOCX body or PDF stream that decompresses past 20 MB is rejected as unsafe to process.
- Local Q&A is keyword retrieval: great for "what does it say about X", not a reasoning model.
  The optional remote provider covers that case with the same citations.
