<?php
namespace App\Services;
use App\Models\Document;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Pluggable AI provider. Default is the local engine (no key, no cost).
 * If AI_PROVIDER=openai_compatible and AI_API_KEY is set, an OpenAI-compatible
 * chat endpoint is used; any failure silently falls back to local so the app
 * never breaks because a key is missing, expired or out of credit.
 */
class AiService
{
    public function __construct(private LocalAiService $local) {}

    public function providerName(): string
    {
        return $this->remoteConfigured() ? (string) config('ai.provider') : 'local';
    }

    public function remoteConfigured(): bool
    {
        return config('ai.provider') === 'openai_compatible' && filled(config('ai.api_key'));
    }

    /** @return array{text:string,provider:string} */
    public function summarize(Document $document): array
    {
        $remote = $this->chat(
            'Summarize the document in 5-8 clear sentences. Only use facts from the document.',
            mb_substr((string) $document->extracted_text, 0, 12000)
        );
        if ($remote !== null) return ['text' => $remote, 'provider' => $this->providerName()];
        return ['text' => $this->local->summarize((string) $document->extracted_text), 'provider' => 'local'];
    }

    /** @return array{answer:string,provider:string,citations:array} */
    public function answer(Document $document, string $question): array
    {
        $local = $this->local->answer($document, $question);
        if ($local['citations'] === []) return [...$local, 'provider' => 'local'];
        $context = implode("\n\n", array_map(fn ($c) => '[Chunk ' . $c['position'] . '] ' . $c['excerpt'], $local['citations']));
        $remote = $this->chat(
            'Answer the question using only the document excerpts. If the excerpts do not contain the answer, say so. Cite chunk numbers like [Chunk 2].',
            "Excerpts:\n{$context}\n\nQuestion: {$question}"
        );
        if ($remote !== null) return ['answer' => $remote, 'provider' => $this->providerName(), 'citations' => $local['citations']];
        return [...$local, 'provider' => 'local'];
    }

    private function chat(string $system, string $user): ?string
    {
        if (!$this->remoteConfigured()) return null;
        try {
            $response = Http::timeout((int) config('ai.timeout'))
                ->withToken((string) config('ai.api_key'))
                ->acceptJson()
                ->post(rtrim((string) config('ai.base_url'), '/') . '/chat/completions', [
                    'model' => config('ai.model'),
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                    'temperature' => 0.2,
                ]);
            if (!$response->successful()) return null;
            $text = trim((string) $response->json('choices.0.message.content'));
            return $text === '' ? null : $text;
        } catch (Throwable) {
            return null;
        }
    }
}
