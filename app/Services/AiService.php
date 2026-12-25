<?php
namespace App\Services;
use App\Enums\AiProvider;
use App\Models\Document;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Pluggable provider. Default is the local extractive/keyword engine
 * (no key, no cost, not a language model). If AI_PROVIDER=openai_compatible
 * and AI_API_KEY is set, an OpenAI-compatible chat endpoint is used; any
 * failure silently falls back to local so the app never breaks because a
 * key is missing, expired or out of credit. The key lives only in .env /
 * config and is never returned by the API.
 */
class AiService
{
    public function __construct(private LocalAiService $local) {}

    public function provider(): AiProvider
    {
        return $this->remoteConfigured() ? AiProvider::OpenAiCompatible : AiProvider::Local;
    }

    public function remoteConfigured(): bool
    {
        return AiProvider::tryFrom((string) config('ai.provider')) === AiProvider::OpenAiCompatible
            && filled(config('ai.api_key'))
            && $this->baseUrlIsSafe((string) config('ai.base_url'));
    }

    // The API key must never travel over plain HTTP to a remote host.
    // Loopback HTTP stays allowed for a local model server (e.g. Ollama).
    private function baseUrlIsSafe(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($scheme === 'https' && $host !== '') return true;
        return $scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    /** @return array{text:string,provider:AiProvider} */
    public function summarize(Document $document): array
    {
        $remote = $this->chat(
            'Summarize the document in 5-8 clear sentences. Only use facts from the document.',
            mb_substr((string) $document->extracted_text, 0, 12000)
        );
        if ($remote !== null) return ['text' => $remote, 'provider' => AiProvider::OpenAiCompatible];
        return ['text' => $this->local->summarize((string) $document->extracted_text), 'provider' => AiProvider::Local];
    }

    /** @return array{answer:string,provider:AiProvider,citations:array} */
    public function answer(Document $document, string $question): array
    {
        $local = $this->local->answer($document, $question);
        if ($local['citations'] === []) return [...$local, 'provider' => AiProvider::Local];
        $context = implode("\n\n", array_map(fn ($c) => '[Chunk ' . $c['position'] . '] ' . $c['excerpt'], $local['citations']));
        $remote = $this->chat(
            'Answer the question using only the document excerpts. If the excerpts do not contain the answer, say so. Cite chunk numbers like [Chunk 2].',
            "Excerpts:\n{$context}\n\nQuestion: {$question}"
        );
        if ($remote !== null) return ['answer' => $remote, 'provider' => AiProvider::OpenAiCompatible, 'citations' => $local['citations']];
        return [...$local, 'provider' => AiProvider::Local];
    }

    private function chat(string $system, string $user): ?string
    {
        if (!$this->remoteConfigured()) return null;
        try {
            $response = Http::timeout((int) config('ai.timeout'))
                ->withToken((string) config('ai.api_key'))
                ->acceptJson()
                // Never follow a redirect with the Authorization header attached.
                ->withoutRedirecting()
                ->post(rtrim((string) config('ai.base_url'), '/') . '/chat/completions', [
                    'model' => config('ai.model'),
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                    'temperature' => 0.2,
                    'max_tokens' => 800,
                ]);
            if (!$response->successful()) return null;
            $text = trim((string) $response->json('choices.0.message.content'));
            return $text === '' ? null : $text;
        } catch (Throwable) {
            return null;
        }
    }
}
