import { useCallback, useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { api, errorMessage, formatBytes, type Chunk, type Dashboard, type Doc, type Question, type Tag, type User } from './lib/api';
import { Badge, Button, Card, GhostButton, Input, Spinner } from './components/ui';

function AuthScreen({ onAuth }: { onAuth: (user: User, token: string) => void }) {
  const [mode, setMode] = useState<'login' | 'register'>('login');
  const [name, setName] = useState('');
  const [email, setEmail] = useState('demo@docmind.test');
  const [password, setPassword] = useState('password');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  async function submit(e: React.FormEvent) {
    e.preventDefault(); setBusy(true); setError('');
    try {
      const { data } = await api.post(`/${mode}`, mode === 'register' ? { name, email, password } : { email, password });
      onAuth(data.data.user, data.data.token);
    } catch (err) { setError(errorMessage(err)); } finally { setBusy(false); }
  }
  return (
    <main className="mx-auto grid min-h-screen max-w-6xl items-center gap-10 px-4 py-12 lg:grid-cols-2">
      <div>
        <p className="text-sm font-bold uppercase tracking-widest text-brand-600">DocMind · AI document tool</p>
        <h1 className="mt-3 text-5xl font-extrabold leading-tight">Upload a document.<br />Ask it anything.</h1>
        <p className="mt-4 max-w-lg text-zinc-600 dark:text-zinc-400">
          PDF, DOCX and TXT files are extracted, split into searchable chunks, summarized and ready for
          questions with citations — using a local AI engine by default. No paid API key required, ever.
          Add your own OpenAI-compatible key later if you want remote answers.
        </p>
        <ul className="mt-6 space-y-2 text-sm font-medium">
          <li>✓ Extractive summary + keyword Q&amp;A, fully local logic</li>
          <li>✓ Library with tags, full-text search and chunk search</li>
          <li>✓ Export summary as Markdown · usage statistics</li>
        </ul>
      </div>
      <Card>
        <h2 className="text-2xl font-bold">{mode === 'login' ? 'Welcome back' : 'Create account'}</h2>
        <p className="mt-1 text-sm text-zinc-500">Demo account is pre-filled after seeding.</p>
        <form onSubmit={submit} className="mt-5 space-y-3">
          {mode === 'register' && <Input placeholder="Your name" value={name} onChange={(e) => setName(e.target.value)} required />}
          <Input type="email" placeholder="Email" value={email} onChange={(e) => setEmail(e.target.value)} required />
          <Input type="password" placeholder="Password (min 8 characters)" value={password} onChange={(e) => setPassword(e.target.value)} required />
          {error && <p className="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{error}</p>}
          <Button className="w-full" disabled={busy}>{busy ? 'Please wait…' : mode === 'login' ? 'Log in' : 'Register'}</Button>
        </form>
        <button className="mt-4 text-sm font-semibold text-brand-600" onClick={() => setMode(mode === 'login' ? 'register' : 'login')}>
          {mode === 'login' ? 'New here? Create an account' : 'Already have an account? Log in'}
        </button>
      </Card>
    </main>
  );
}

function UploadCard({ onUploaded }: { onUploaded: (doc: Doc) => void }) {
  const [tags, setTags] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [drag, setDrag] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);
  async function upload(file: File | undefined) {
    if (!file) return;
    setBusy(true); setError('');
    const form = new FormData();
    form.append('file', file);
    if (tags.trim()) form.append('tags', tags.trim());
    try {
      const { data } = await api.post('/documents', form, { headers: { 'Content-Type': 'multipart/form-data' } });
      onUploaded(data.data); setTags('');
    } catch (err) { setError(errorMessage(err)); } finally { setBusy(false); }
  }
  return (
    <Card>
      <h2 className="text-lg font-bold">Add a document</h2>
      <div
        onDragOver={(e) => { e.preventDefault(); setDrag(true); }}
        onDragLeave={() => setDrag(false)}
        onDrop={(e) => { e.preventDefault(); setDrag(false); void upload(e.dataTransfer.files[0]); }}
        onClick={() => inputRef.current?.click()}
        className={`mt-3 cursor-pointer rounded-2xl border-2 border-dashed p-8 text-center transition ${drag ? 'border-brand-500 bg-brand-50 dark:bg-brand-700/10' : 'border-zinc-300 dark:border-zinc-700'}`}
      >
        <p className="text-4xl">📄</p>
        <p className="mt-2 font-semibold">{busy ? 'Extracting text and chunking…' : 'Drop PDF, DOCX or TXT here, or click to choose'}</p>
        <p className="text-sm text-zinc-500">Max 10 MB · text is extracted on the server, nothing is sent to a paid AI by default</p>
        <input ref={inputRef} type="file" accept=".pdf,.docx,.txt,.md" className="hidden" onChange={(e) => void upload(e.target.files?.[0])} />
      </div>
      <Input className="mt-3" placeholder="Tags, comma separated (optional) — e.g. study, laravel" value={tags} onChange={(e) => setTags(e.target.value)} />
      {error && <p className="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{error}</p>}
    </Card>
  );
}

function DocumentDetail({ docId, onChanged, onDeleted }: { docId: number; onChanged: () => void; onDeleted: () => void }) {
  const [doc, setDoc] = useState<Doc | null>(null);
  const [chunks, setChunks] = useState<Chunk[]>([]);
  const [questions, setQuestions] = useState<Question[]>([]);
  const [provider, setProvider] = useState('local');
  const [question, setQuestion] = useState('');
  const [search, setSearch] = useState('');
  const [searchResults, setSearchResults] = useState<Chunk[] | null>(null);
  const [tags, setTags] = useState('');
  const [busy, setBusy] = useState('');
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    const { data } = await api.get(`/documents/${docId}`);
    setDoc(data.data.document); setChunks(data.data.chunks); setQuestions(data.data.questions);
    setProvider(data.data.provider);
    setTags((data.data.document.tags ?? []).map((t: Tag) => t.name).join(', '));
  }, [docId]);
  useEffect(() => { void load().catch((e) => setError(errorMessage(e))); }, [load]);

  async function act(kind: string, fn: () => Promise<void>) {
    setBusy(kind); setError('');
    try { await fn(); } catch (e) { setError(errorMessage(e)); } finally { setBusy(''); }
  }
  if (!doc) return <Card><Spinner label={error || 'Loading document…'} /></Card>;

  return (
    <div className="space-y-5">
      <Card>
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 className="text-2xl font-bold">{doc.title}</h2>
            <p className="mt-1 text-sm text-zinc-500">{doc.original_name} · {formatBytes(doc.file_size)} · {doc.word_count.toLocaleString()} words · {doc.chunks_count ?? chunks.length} chunks</p>
            <div className="mt-2 flex flex-wrap gap-1.5">
              <Badge>AI provider: {provider}{provider === 'local' ? ' (free, no key)' : ''}</Badge>
              {(doc.tags ?? []).map((t) => <Badge key={t.id}>#{t.name}</Badge>)}
            </div>
          </div>
          <GhostButton className="text-red-600" disabled={busy !== ''} onClick={() => void act('delete', async () => {
            if (!window.confirm('Delete this document and its chunks?')) return;
            await api.delete(`/documents/${doc.id}`); onDeleted();
          })}>Delete</GhostButton>
        </div>
        {doc.keywords.length > 0 && <p className="mt-3 text-sm text-zinc-600 dark:text-zinc-400"><strong>Keywords:</strong> {doc.keywords.join(', ')}</p>}
        <div className="mt-4 flex flex-wrap gap-2">
          <Input className="max-w-sm" placeholder="Tags, comma separated" value={tags} onChange={(e) => setTags(e.target.value)} />
          <GhostButton disabled={busy !== ''} onClick={() => void act('tags', async () => { await api.patch(`/documents/${doc.id}`, { tags }); await load(); onChanged(); })}>Save tags</GhostButton>
        </div>
        {error && <p className="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{error}</p>}
      </Card>

      <Card>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h3 className="text-lg font-bold">Summary</h3>
          <div className="flex gap-2">
            <Button disabled={busy !== ''} onClick={() => void act('summary', async () => {
              const { data } = await api.post(`/documents/${doc.id}/summarize`);
              setDoc({ ...doc, summary: data.data.summary, summary_provider: data.data.provider }); onChanged();
            })}>{busy === 'summary' ? 'Summarizing…' : doc.summary ? 'Re-summarize' : 'Summarize'}</Button>
            <GhostButton disabled={busy !== ''} onClick={() => void act('export', async () => {
              const res = await api.get(`/documents/${doc.id}/export-summary`, { responseType: 'blob' });
              const url = URL.createObjectURL(res.data as Blob);
              const a = document.createElement('a'); a.href = url; a.download = `${doc.title}-summary.md`; a.click();
              URL.revokeObjectURL(url); onChanged();
            })}>Export .md</GhostButton>
          </div>
        </div>
        {doc.summary
          ? <><p className="mt-3 leading-relaxed">{doc.summary}</p><p className="mt-2 text-xs text-zinc-500">Generated by: {doc.summary_provider}</p></>
          : <p className="mt-3 text-sm text-zinc-500">No summary yet. Local extractive summarization picks the most important original sentences — free and instant.</p>}
      </Card>

      <Card>
        <h3 className="text-lg font-bold">Ask this document</h3>
        <form className="mt-3 flex gap-2" onSubmit={(e) => { e.preventDefault(); void act('ask', async () => {
          const { data } = await api.post(`/documents/${doc.id}/ask`, { question });
          setQuestions([data.data, ...questions]); setQuestion(''); onChanged();
        }); }}>
          <Input placeholder="e.g. What does it say about queues?" value={question} onChange={(e) => setQuestion(e.target.value)} required />
          <Button disabled={busy !== ''}>{busy === 'ask' ? 'Thinking…' : 'Ask'}</Button>
        </form>
        <div className="mt-4 space-y-4">
          {questions.map((q) => (
            <article key={q.id} className="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/60">
              <p className="font-semibold">Q: {q.question}</p>
              <p className="mt-1 leading-relaxed">{q.answer}</p>
              <p className="mt-2 text-xs text-zinc-500">Provider: {q.provider}</p>
              {(q.citations ?? []).map((c) => (
                <blockquote key={c.chunk_id} className="mt-2 border-l-4 border-brand-500 pl-3 text-sm text-zinc-600 dark:text-zinc-400">
                  <strong>Chunk {c.position}:</strong> {c.excerpt}…
                </blockquote>
              ))}
            </article>
          ))}
          {questions.length === 0 && <p className="text-sm text-zinc-500">Answers come from the document chunks with citations, so you can verify every claim.</p>}
        </div>
      </Card>

      <Card>
        <h3 className="text-lg font-bold">Search inside chunks</h3>
        <form className="mt-3 flex gap-2" onSubmit={(e) => { e.preventDefault(); void act('search', async () => {
          const { data } = await api.get(`/documents/${doc.id}/search`, { params: { q: search } });
          setSearchResults(data.data); onChanged();
        }); }}>
          <Input placeholder="Keyword to find in this document" value={search} onChange={(e) => setSearch(e.target.value)} required />
          <GhostButton disabled={busy !== ''}>Search</GhostButton>
        </form>
        {searchResults !== null && (
          <div className="mt-4 space-y-3">
            {searchResults.length === 0 && <p className="text-sm text-zinc-500">No chunk contains that keyword.</p>}
            {searchResults.map((c) => <article key={c.id} className="rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60"><strong>Chunk {c.position}</strong> · {c.word_count} words<p className="mt-1">{c.content}</p></article>)}
          </div>
        )}
        <details className="mt-5">
          <summary className="cursor-pointer font-semibold">All {chunks.length} chunks</summary>
          <div className="mt-3 space-y-3">
            {chunks.map((c) => <article key={c.id} className="rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60"><strong>Chunk {c.position}</strong> · {c.word_count} words<p className="mt-1">{c.content}</p></article>)}
          </div>
        </details>
      </Card>
    </div>
  );
}

function App() {
  const [user, setUser] = useState<User | null>(null);
  const [checking, setChecking] = useState(true);
  const [dashboard, setDashboard] = useState<Dashboard | null>(null);
  const [docs, setDocs] = useState<Doc[]>([]);
  const [tags, setTags] = useState<Tag[]>([]);
  const [search, setSearch] = useState('');
  const [activeTag, setActiveTag] = useState('');
  const [selected, setSelected] = useState<number | null>(null);
  const [dark, setDark] = useState(() => localStorage.getItem('docmind_theme') === 'dark');
  const [error, setError] = useState('');

  useEffect(() => {
    document.documentElement.classList.toggle('dark', dark);
    localStorage.setItem('docmind_theme', dark ? 'dark' : 'light');
  }, [dark]);

  const refresh = useCallback(async () => {
    const [dash, list, tagList] = await Promise.all([
      api.get('/dashboard'),
      api.get('/documents', { params: { search: search || undefined, tag: activeTag || undefined } }),
      api.get('/tags'),
    ]);
    setDashboard(dash.data.data);
    setDocs(list.data.data.data ?? list.data.data);
    setTags(tagList.data.data);
  }, [search, activeTag]);

  useEffect(() => {
    if (!localStorage.getItem('docmind_token')) { setChecking(false); return; }
    api.get('/me').then(({ data }) => setUser(data.data)).catch(() => localStorage.removeItem('docmind_token')).finally(() => setChecking(false));
  }, []);
  useEffect(() => { if (user) void refresh().catch((e) => setError(errorMessage(e))); }, [user, refresh]);

  if (checking) return <Spinner />;
  if (!user) return <AuthScreen onAuth={(u, token) => { localStorage.setItem('docmind_token', token); setUser(u); }} />;

  const stats: [string, number][] = dashboard ? [
    ['Documents', dashboard.documents], ['Words indexed', dashboard.words],
    ['Questions asked', dashboard.questions], ['Tags', dashboard.tags],
  ] : [];

  return (
    <div className="mx-auto max-w-7xl px-4 py-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-3xl font-extrabold">📚 DocMind</h1>
          <p className="text-sm text-zinc-500">Hi {user.name} · AI provider: <strong>{dashboard?.provider ?? 'local'}</strong>{dashboard && !dashboard.remote_configured ? ' (free local engine, no key needed)' : ''}</p>
        </div>
        <div className="flex gap-2">
          <GhostButton onClick={() => setDark(!dark)}>{dark ? '☀ Light' : '🌙 Dark'}</GhostButton>
          <GhostButton onClick={() => void api.post('/logout').finally(() => { localStorage.removeItem('docmind_token'); setUser(null); setSelected(null); })}>Log out</GhostButton>
        </div>
      </header>

      {error && <p className="mt-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{error}</p>}

      <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {stats.map(([label, value]) => (
          <Card key={label}><p className="text-sm text-zinc-500">{label}</p><p className="mt-1 text-3xl font-extrabold">{value.toLocaleString()}</p></Card>
        ))}
      </div>
      {dashboard && (
        <Card className="mt-4">
          <h2 className="font-bold">Usage statistics</h2>
          <div className="mt-3 flex flex-wrap gap-2">
            {Object.entries(dashboard.usage).map(([type, total]) => <Badge key={type}>{type}: {total}</Badge>)}
          </div>
        </Card>
      )}

      <div className="mt-6 grid items-start gap-6 lg:grid-cols-[380px_1fr]">
        <div className="space-y-5">
          <UploadCard onUploaded={(doc) => { setSelected(doc.id); void refresh(); }} />
          <Card>
            <h2 className="text-lg font-bold">Library</h2>
            <Input className="mt-3" placeholder="Search title or full text…" value={search} onChange={(e) => setSearch(e.target.value)} />
            {tags.length > 0 && (
              <div className="mt-3 flex flex-wrap gap-1.5">
                <button onClick={() => setActiveTag('')} className={`rounded-full px-3 py-1 text-xs font-semibold ${activeTag === '' ? 'bg-brand-600 text-white' : 'bg-zinc-100 dark:bg-zinc-800'}`}>All</button>
                {tags.map((t) => (
                  <button key={t.id} onClick={() => setActiveTag(t.slug)} className={`rounded-full px-3 py-1 text-xs font-semibold ${activeTag === t.slug ? 'bg-brand-600 text-white' : 'bg-zinc-100 dark:bg-zinc-800'}`}>
                    #{t.name} ({t.documents_count ?? 0})
                  </button>
                ))}
              </div>
            )}
            <div className="mt-4 space-y-2">
              {docs.map((doc) => (
                <button key={doc.id} onClick={() => setSelected(doc.id)} className={`w-full rounded-xl border p-3 text-left transition ${selected === doc.id ? 'border-brand-500 bg-brand-50 dark:bg-brand-700/10' : 'border-zinc-200 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800/60'}`}>
                  <p className="font-semibold">{doc.title}</p>
                  <p className="text-xs text-zinc-500">{doc.extension.toUpperCase()} · {doc.word_count.toLocaleString()} words · {doc.chunks_count ?? 0} chunks{doc.summary ? ' · summarized' : ''}</p>
                  {(doc.tags ?? []).length > 0 && <p className="mt-1 text-xs text-brand-700 dark:text-brand-100">{(doc.tags ?? []).map((t) => `#${t.name}`).join(' ')}</p>}
                </button>
              ))}
              {docs.length === 0 && <p className="text-sm text-zinc-500">No documents match. Upload your first PDF, DOCX or TXT above.</p>}
            </div>
          </Card>
        </div>
        <div>
          {selected
            ? <DocumentDetail key={selected} docId={selected} onChanged={() => void refresh()} onDeleted={() => { setSelected(null); void refresh(); }} />
            : <Card><h2 className="text-xl font-bold">Pick a document</h2><p className="mt-2 text-zinc-600 dark:text-zinc-400">Choose a document from the library to summarize it, ask questions with citations, search its chunks and export the summary.</p></Card>}
        </div>
      </div>
      <footer className="py-8 text-center text-xs text-zinc-500">DocMind · Laravel 13 API + React 19 + TypeScript + Tailwind CSS 4 · Local AI by default — optional OpenAI-compatible provider via .env</footer>
    </div>
  );
}

createRoot(document.getElementById('root')!).render(<App />);
