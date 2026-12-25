import { useCallback, useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { api, errorMessage, formatBytes, type Chunk, type Dashboard, type Doc, type Question, type Tag, type User } from './lib/api';
import { Badge, Button, Card, GhostButton, Input, Spinner } from './components/ui';

// Honest provider label: the local engine is extractive summary + keyword
// search, not a language model. A remote provider is named as configured.
function providerLabel(provider: string): string {
  return provider === 'local' ? 'local (extractive + keyword search, free, no key)' : provider;
}

function AuthScreen({ onAuth }: { onAuth: (user: User, token: string) => void }) {
  const [mode, setMode] = useState<'login' | 'register'>('login');
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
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
          PDF, DOCX, TXT and MD files are extracted, split into searchable chunks, summarized and ready for
          questions with citations. The default engine is local and extractive — most important original
          sentences plus keyword search, not a language model — so no paid API key is required, ever.
          Add your own OpenAI-compatible key later if you want remote model answers.
        </p>
        <ul className="mt-6 space-y-2 text-sm font-medium">
          <li>✓ Extractive summary + keyword Q&amp;A, fully local logic</li>
          <li>✓ Library with tags, full-text search, chunk search and ask-across-library</li>
          <li>✓ Export summary as Markdown · usage statistics</li>
        </ul>
      </div>
      <Card>
        <h2 className="text-2xl font-bold">{mode === 'login' ? 'Welcome back' : 'Create account'}</h2>
        <p className="mt-1 text-sm text-zinc-500">After seeding, the demo account from the README can log in here.</p>
        <form onSubmit={submit} className="mt-5 space-y-3">
          {mode === 'register' && <Input aria-label="Your name" autoComplete="name" placeholder="Your name" value={name} onChange={(e) => setName(e.target.value)} required />}
          <Input aria-label="Email" autoComplete="email" type="email" placeholder="Email" value={email} onChange={(e) => setEmail(e.target.value)} required />
          <Input aria-label="Password" autoComplete={mode === 'register' ? 'new-password' : 'current-password'} type="password" placeholder="Password (min 8 characters)" value={password} onChange={(e) => setPassword(e.target.value)} required />
          {error && <p role="alert" className="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{error}</p>}
          <Button className="w-full" disabled={busy}>{busy ? 'Please wait…' : mode === 'login' ? 'Log in' : 'Register'}</Button>
        </form>
        <button type="button" className="mt-4 text-sm font-semibold text-brand-600" onClick={() => setMode(mode === 'login' ? 'register' : 'login')}>
          {mode === 'login' ? 'New here? Create an account' : 'Already have an account? Log in'}
        </button>
      </Card>
    </main>
  );
}

function UploadCard({ maxUploadKb, onUploaded }: { maxUploadKb: number; onUploaded: (doc: Doc) => void }) {
  const [tags, setTags] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [drag, setDrag] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);
  async function upload(file: File | undefined) {
    if (!file) return;
    // Friendly client check first; the server re-validates type and size.
    if (!/\.(pdf|docx|txt|md)$/i.test(file.name)) { setError('Only PDF, DOCX, TXT and MD files are supported.'); return; }
    if (file.size > maxUploadKb * 1024) { setError(`File is larger than the ${formatBytes(maxUploadKb * 1024)} limit.`); return; }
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
      <button
        type="button"
        aria-label="Choose a PDF, DOCX, TXT or MD file to upload"
        onDragOver={(e) => { e.preventDefault(); setDrag(true); }}
        onDragLeave={() => setDrag(false)}
        onDrop={(e) => { e.preventDefault(); setDrag(false); void upload(e.dataTransfer.files[0]); }}
        onClick={() => inputRef.current?.click()}
        className={`mt-3 w-full cursor-pointer rounded-2xl border-2 border-dashed p-8 text-center transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500 ${drag ? 'border-brand-500 bg-brand-50 dark:bg-brand-700/10' : 'border-zinc-300 dark:border-zinc-700'}`}
      >
        <span className="block text-4xl" aria-hidden="true">📄</span>
        <span className="mt-2 block font-semibold">{busy ? 'Extracting text and chunking…' : 'Drop PDF, DOCX, TXT or MD here, or click to choose'}</span>
        <span className="block text-sm text-zinc-500">Max {formatBytes(maxUploadKb * 1024)} · text is extracted on the server, nothing is sent to a paid AI by default</span>
      </button>
      <input ref={inputRef} type="file" accept=".pdf,.docx,.txt,.md" className="hidden" aria-label="Document file" onChange={(e) => void upload(e.target.files?.[0])} />
      <Input aria-label="Tags, comma separated (optional)" className="mt-3" placeholder="Tags, comma separated (optional) — e.g. study, laravel" value={tags} onChange={(e) => setTags(e.target.value)} />
      {error && <p role="alert" className="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{error}</p>}
    </Card>
  );
}

function DocumentDetail({ docId, onChanged, onLibraryChanged, onDeleted }: { docId: number; onChanged: () => void; onLibraryChanged: () => void; onDeleted: () => void }) {
  const [doc, setDoc] = useState<Doc | null>(null);
  const [chunks, setChunks] = useState<Chunk[]>([]);
  const [chunksTotal, setChunksTotal] = useState(0);
  const [questions, setQuestions] = useState<Question[]>([]);
  const [provider, setProvider] = useState('local');
  const [question, setQuestion] = useState('');
  const [search, setSearch] = useState('');
  const [searchResults, setSearchResults] = useState<Chunk[] | null>(null);
  const [title, setTitle] = useState('');
  const [tags, setTags] = useState('');
  const [busy, setBusy] = useState('');
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    const { data } = await api.get(`/documents/${docId}`);
    setDoc(data.data.document); setChunks(data.data.chunks); setChunksTotal(data.data.chunks_total ?? data.data.chunks.length); setQuestions(data.data.questions);
    setProvider(data.data.provider);
    setTitle(data.data.document.title);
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
              <Badge>Provider: {providerLabel(provider)}</Badge>
              {(doc.tags ?? []).map((t) => <Badge key={t.id}>#{t.name}</Badge>)}
            </div>
          </div>
          <div className="flex gap-2">
            {doc.has_file && (
              <GhostButton type="button" disabled={busy !== ''} onClick={() => void act('download', async () => {
                const res = await api.get(`/documents/${doc.id}/download`, { responseType: 'blob' });
                const url = URL.createObjectURL(res.data as Blob);
                const a = document.createElement('a'); a.href = url; a.download = doc.original_name; a.click();
                URL.revokeObjectURL(url);
              })}>Download original</GhostButton>
            )}
            <GhostButton type="button" className="text-red-600" disabled={busy !== ''} onClick={() => void act('delete', async () => {
              if (!window.confirm('Delete this document and its chunks?')) return;
              await api.delete(`/documents/${doc.id}`); onDeleted();
            })}>Delete</GhostButton>
          </div>
        </div>
        {doc.keywords.length > 0 && <p className="mt-3 text-sm text-zinc-600 dark:text-zinc-400"><strong>Keywords:</strong> {doc.keywords.join(', ')}</p>}
        <div className="mt-4 flex flex-wrap gap-2">
          <Input aria-label="Document title" className="max-w-sm" placeholder="Document title" value={title} onChange={(e) => setTitle(e.target.value)} />
          <GhostButton type="button" disabled={busy !== '' || !title.trim()} onClick={() => void act('title', async () => { await api.patch(`/documents/${doc.id}`, { title: title.trim() }); await load(); onLibraryChanged(); })}>Save title</GhostButton>
        </div>
        <div className="mt-2 flex flex-wrap gap-2">
          <Input aria-label="Tags, comma separated" className="max-w-sm" placeholder="Tags, comma separated" value={tags} onChange={(e) => setTags(e.target.value)} />
          <GhostButton type="button" disabled={busy !== ''} onClick={() => void act('tags', async () => { await api.patch(`/documents/${doc.id}`, { tags }); await load(); onLibraryChanged(); })}>Save tags</GhostButton>
        </div>
        {error && <p role="alert" className="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{error}</p>}
      </Card>

      <Card>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h3 className="text-lg font-bold">Summary</h3>
          <div className="flex gap-2">
            <Button type="button" disabled={busy !== ''} onClick={() => void act('summary', async () => {
              const { data } = await api.post(`/documents/${doc.id}/summarize`);
              setDoc({ ...doc, summary: data.data.summary, summary_provider: data.data.provider }); onChanged();
            })}>{busy === 'summary' ? 'Summarizing…' : doc.summary ? 'Re-summarize' : 'Summarize'}</Button>
            <GhostButton type="button" disabled={busy !== ''} onClick={() => void act('export', async () => {
              const res = await api.get(`/documents/${doc.id}/export-summary`, { responseType: 'blob' });
              const url = URL.createObjectURL(res.data as Blob);
              const a = document.createElement('a'); a.href = url; a.download = `${doc.title || 'document'}-summary.md`; a.click();
              URL.revokeObjectURL(url); onChanged();
            })}>Export .md</GhostButton>
          </div>
        </div>
        {doc.summary
          ? <><p className="mt-3 leading-relaxed">{doc.summary}</p><p className="mt-2 text-xs text-zinc-500">Generated by: {providerLabel(doc.summary_provider ?? 'local')}</p></>
          : <p className="mt-3 text-sm text-zinc-500">No summary yet. Local extractive summarization picks the most important original sentences — free and instant.</p>}
      </Card>

      <Card>
        <h3 className="text-lg font-bold">Ask this document</h3>
        <form className="mt-3 flex gap-2" onSubmit={(e) => { e.preventDefault(); void act('ask', async () => {
          const { data } = await api.post(`/documents/${doc.id}/ask`, { question });
          setQuestions([data.data, ...questions]); setQuestion(''); onChanged();
        }); }}>
          <Input aria-label="Question about this document" minLength={3} placeholder="e.g. What does it say about queues?" value={question} onChange={(e) => setQuestion(e.target.value)} required />
          <Button disabled={busy !== ''}>{busy === 'ask' ? 'Searching…' : 'Ask'}</Button>
        </form>
        <div className="mt-4 space-y-4">
          {questions.map((q) => (
            <article key={q.id} className="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/60">
              <p className="font-semibold">Q: {q.question}</p>
              <p className="mt-1 leading-relaxed">{q.answer}</p>
              <p className="mt-2 text-xs text-zinc-500">Provider: {providerLabel(q.provider)}</p>
              {(q.citations ?? []).map((c) => (
                <blockquote key={c.chunk_id} className="mt-2 border-l-4 border-brand-500 pl-3 text-sm text-zinc-600 dark:text-zinc-400">
                  <strong>{c.document_title ? `${c.document_title} · ` : ''}Chunk {c.position}:</strong> {c.excerpt}…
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
          <Input aria-label="Keyword to find in this document" minLength={2} placeholder="Keyword to find in this document" value={search} onChange={(e) => setSearch(e.target.value)} required />
          <GhostButton disabled={busy !== ''}>Search</GhostButton>
        </form>
        {searchResults !== null && (
          <div className="mt-4 space-y-3">
            {searchResults.length === 0 && <p className="text-sm text-zinc-500">No chunk contains that keyword.</p>}
            {searchResults.map((c) => <article key={c.id} className="rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60"><strong>Chunk {c.position}</strong> · {c.word_count} words<p className="mt-1">{c.content}</p></article>)}
          </div>
        )}
        <details className="mt-5">
          <summary className="cursor-pointer font-semibold">{chunks.length < chunksTotal ? `First ${chunks.length} of ${chunksTotal} chunks (search above for the rest)` : `All ${chunks.length} chunks`}</summary>
          <div className="mt-3 space-y-3">
            {chunks.map((c) => <article key={c.id} className="rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60"><strong>Chunk {c.position}</strong> · {c.word_count} words<p className="mt-1">{c.content}</p></article>)}
          </div>
        </details>
      </Card>
    </div>
  );
}

function LibraryAsk({ onSelectDocument, onChanged }: { onSelectDocument: (id: number) => void; onChanged: () => void }) {
  const [question, setQuestion] = useState('');
  const [history, setHistory] = useState<Question[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  useEffect(() => {
    api.get('/ask').then(({ data }) => setHistory(data.data)).catch(() => undefined);
  }, []);
  async function ask(e: React.FormEvent) {
    e.preventDefault(); setBusy(true); setError('');
    try {
      const { data } = await api.post('/ask', { question });
      setHistory([data.data, ...history]); setQuestion(''); onChanged();
    } catch (err) { setError(errorMessage(err)); } finally { setBusy(false); }
  }
  return (
    <Card>
      <h2 className="text-lg font-bold">Ask your whole library</h2>
      <p className="mt-1 text-sm text-zinc-500">Searches every document you own and cites the source document for each excerpt.</p>
      <form className="mt-3 flex gap-2" onSubmit={ask}>
        <Input aria-label="Question across all your documents" minLength={3} placeholder="e.g. What do my notes say about queues?" value={question} onChange={(e) => setQuestion(e.target.value)} required />
        <Button disabled={busy}>{busy ? 'Searching…' : 'Ask library'}</Button>
      </form>
      {error && <p role="alert" className="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{error}</p>}
      <div className="mt-4 space-y-4">
        {history.map((q) => (
          <article key={q.id} className="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/60">
            <p className="font-semibold">Q: {q.question}</p>
            <p className="mt-1 leading-relaxed">{q.answer}</p>
            <p className="mt-2 text-xs text-zinc-500">Provider: {providerLabel(q.provider)}</p>
            {(q.citations ?? []).map((c) => (
              <blockquote key={c.chunk_id} className="mt-2 border-l-4 border-brand-500 pl-3 text-sm text-zinc-600 dark:text-zinc-400">
                {c.document_id
                  ? <button type="button" className="font-semibold text-brand-700 underline dark:text-brand-100" onClick={() => onSelectDocument(c.document_id!)}>{c.document_title ?? 'Document'} · Chunk {c.position}</button>
                  : <strong>Chunk {c.position}</strong>}
                : {c.excerpt}…
              </blockquote>
            ))}
          </article>
        ))}
      </div>
    </Card>
  );
}

function App() {
  const [user, setUser] = useState<User | null>(null);
  const [checking, setChecking] = useState(true);
  const [dashboard, setDashboard] = useState<Dashboard | null>(null);
  const [docs, setDocs] = useState<Doc[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [tags, setTags] = useState<Tag[]>([]);
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [activeTag, setActiveTag] = useState('');
  const [selected, setSelected] = useState<number | null>(null);
  const [dark, setDark] = useState(() => localStorage.getItem('docmind_theme') === 'dark');
  const [error, setError] = useState('');

  useEffect(() => {
    document.documentElement.classList.toggle('dark', dark);
    localStorage.setItem('docmind_theme', dark ? 'dark' : 'light');
  }, [dark]);

  // Debounce library search so typing does not fire a request per keystroke.
  useEffect(() => {
    const t = setTimeout(() => setDebouncedSearch(search.trim()), 300);
    return () => clearTimeout(t);
  }, [search]);

  const refreshStats = useCallback(async () => {
    const [dash, tagList] = await Promise.all([api.get('/dashboard'), api.get('/tags')]);
    setDashboard(dash.data.data);
    setTags(tagList.data.data);
  }, []);

  const loadLibrary = useCallback(async (targetPage: number, append: boolean) => {
    const { data } = await api.get('/documents', {
      params: { search: debouncedSearch || undefined, tag: activeTag || undefined, page: targetPage },
    });
    const paginator = data.data;
    setDocs((prev) => (append ? [...prev, ...paginator.data] : paginator.data));
    setPage(paginator.meta.current_page);
    setLastPage(paginator.meta.last_page);
  }, [debouncedSearch, activeTag]);

  useEffect(() => {
    if (!localStorage.getItem('docmind_token')) { setChecking(false); return; }
    api.get('/me').then(({ data }) => setUser(data.data)).catch(() => localStorage.removeItem('docmind_token')).finally(() => setChecking(false));
  }, []);
  useEffect(() => { if (user) void refreshStats().catch((e) => setError(errorMessage(e))); }, [user, refreshStats]);
  useEffect(() => { if (user) void loadLibrary(1, false).catch((e) => setError(errorMessage(e))); }, [user, loadLibrary]);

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
          <p className="text-sm text-zinc-500">Hi {user.name} · Provider: <strong>{providerLabel(dashboard?.provider ?? 'local')}</strong></p>
        </div>
        <div className="flex gap-2">
          <GhostButton type="button" aria-pressed={dark} onClick={() => setDark(!dark)}>{dark ? '☀ Light' : '🌙 Dark'}</GhostButton>
          <GhostButton type="button" onClick={() => void api.post('/logout').finally(() => { localStorage.removeItem('docmind_token'); setUser(null); setSelected(null); })}>Log out</GhostButton>
        </div>
      </header>

      {error && <p role="alert" className="mt-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{error}</p>}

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
          <UploadCard maxUploadKb={dashboard?.max_upload_kb ?? 10240} onUploaded={(doc) => { setSelected(doc.id); void refreshStats(); void loadLibrary(1, false); }} />
          <Card>
            <h2 className="text-lg font-bold">Library</h2>
            <Input aria-label="Search title or full text" className="mt-3" placeholder="Search title or full text…" value={search} onChange={(e) => setSearch(e.target.value)} />
            {tags.length > 0 && (
              <div className="mt-3 flex flex-wrap gap-1.5">
                <button type="button" aria-pressed={activeTag === ''} onClick={() => setActiveTag('')} className={`rounded-full px-3 py-1 text-xs font-semibold ${activeTag === '' ? 'bg-brand-600 text-white' : 'bg-zinc-100 dark:bg-zinc-800'}`}>All</button>
                {tags.map((t) => (
                  <button type="button" key={t.id} aria-pressed={activeTag === t.slug} onClick={() => setActiveTag(t.slug)} className={`rounded-full px-3 py-1 text-xs font-semibold ${activeTag === t.slug ? 'bg-brand-600 text-white' : 'bg-zinc-100 dark:bg-zinc-800'}`}>
                    #{t.name} ({t.documents_count ?? 0})
                  </button>
                ))}
              </div>
            )}
            <div className="mt-4 space-y-2">
              {docs.map((doc) => (
                <button type="button" key={doc.id} aria-pressed={selected === doc.id} onClick={() => setSelected(doc.id)} className={`w-full rounded-xl border p-3 text-left transition ${selected === doc.id ? 'border-brand-500 bg-brand-50 dark:bg-brand-700/10' : 'border-zinc-200 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800/60'}`}>
                  <p className="font-semibold">{doc.title}</p>
                  <p className="text-xs text-zinc-500">{doc.extension.toUpperCase()} · {doc.word_count.toLocaleString()} words · {doc.chunks_count ?? 0} chunks{doc.summary ? ' · summarized' : ''}</p>
                  {(doc.tags ?? []).length > 0 && <p className="mt-1 text-xs text-brand-700 dark:text-brand-100">{(doc.tags ?? []).map((t) => `#${t.name}`).join(' ')}</p>}
                </button>
              ))}
              {docs.length === 0 && <p className="text-sm text-zinc-500">No documents match. Upload your first PDF, DOCX, TXT or MD above.</p>}
              {page < lastPage && (
                <GhostButton type="button" className="w-full" onClick={() => void loadLibrary(page + 1, true).catch((e) => setError(errorMessage(e)))}>
                  Load more documents
                </GhostButton>
              )}
            </div>
          </Card>
        </div>
        <div className="space-y-5">
          <LibraryAsk onSelectDocument={setSelected} onChanged={() => void refreshStats()} />
          {selected
            ? <DocumentDetail key={selected} docId={selected} onChanged={() => void refreshStats()} onLibraryChanged={() => { void refreshStats(); void loadLibrary(1, false); }} onDeleted={() => { setSelected(null); void refreshStats(); void loadLibrary(1, false); }} />
            : <Card><h2 className="text-xl font-bold">Pick a document</h2><p className="mt-2 text-zinc-600 dark:text-zinc-400">Choose a document from the library to summarize it, ask questions with citations, search its chunks and export the summary.</p></Card>}
        </div>
      </div>
      <footer className="py-8 text-center text-xs text-zinc-500">DocMind · Laravel 13 API + React 19 + TypeScript + Tailwind CSS 4 · Local extractive engine by default — optional OpenAI-compatible provider via .env</footer>
    </div>
  );
}

createRoot(document.getElementById('root')!).render(<App />);
