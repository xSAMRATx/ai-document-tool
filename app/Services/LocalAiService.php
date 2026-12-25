<?php
namespace App\Services;
use App\Models\Document;

/**
 * Zero-cost, zero-key intelligence: extractive summarization and keyword
 * retrieval over chunks. This is the default provider and the fallback
 * whenever an optional remote provider is not configured or fails.
 */
class LocalAiService
{
    private const STOP = ['the','and','for','with','that','this','from','are','was','were','will','has','have','had','not','but','all','can','its','into','than','then','them','they','their','there','these','those','what','when','where','which','who','whom','how','why','about','after','before','between','each','other','some','such','only','also','more','most','very','just','over','under','per','via','you','your','our','out','any','one','two','get','use','using','used','may','should','would','could','been','being','does','did','done','an','as','at','be','by','do','if','in','is','it','of','on','or','to','a','i'];

    public function summarize(string $text, int $maxSentences = 5): string
    {
        $sentences = $this->sentences($text);
        if (count($sentences) <= $maxSentences) return implode(' ', $sentences);
        $freq = $this->frequencies($text);
        $scored = [];
        foreach ($sentences as $i => $sentence) {
            $words = $this->words($sentence);
            if (count($words) < 4) continue;
            $score = 0;
            foreach ($words as $w) $score += $freq[$w] ?? 0;
            $score = $score / max(1, count($words));
            if ($i < 3) $score *= 1.25; // lead sentences usually carry the topic
            $scored[] = ['i' => $i, 's' => $sentence, 'score' => $score];
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $picked = array_slice($scored, 0, $maxSentences);
        usort($picked, fn ($a, $b) => $a['i'] <=> $b['i']);
        return implode(' ', array_column($picked, 's'));
    }

    /** @return string[] Question words worth searching for (stop-words removed). */
    public function questionTerms(string $question): array
    {
        return array_values(array_unique(array_diff($this->words($question), self::STOP)));
    }

    /** @return array{answer:string,citations:array<int,array{chunk_id:int,document_id:?int,document_title:?string,position:int,excerpt:string}>} */
    public function answer(Document $document, string $question): array
    {
        $hint = 'Try different keywords from the document, or ask about one of its main topics: '
            .implode(', ', array_slice($document->keywords ?? [], 0, 5)).'.';

        return $this->answerFromChunks($document->chunks, $question, "I could not find anything about that in this document. {$hint}");
    }

    /**
     * Same ranking for one document or the whole library: caller supplies
     * the candidate chunks (library ask pre-filters in the database), this
     * scores, picks the best excerpts and cites their source document.
     *
     * @param  iterable<\App\Models\DocumentChunk>  $chunks
     * @return array{answer:string,citations:array<int,array{chunk_id:int,document_id:?int,document_title:?string,position:int,excerpt:string}>}
     */
    public function answerFromChunks(iterable $chunks, string $question, string $emptyAnswer): array
    {
        $terms = $this->questionTerms($question);
        $ranked = [];
        foreach ($chunks as $chunk) {
            $lower = mb_strtolower($chunk->content);
            $score = 0;
            foreach ($terms as $term) $score += substr_count($lower, $term) * (mb_strlen($term) > 5 ? 2 : 1);
            if ($score > 0) $ranked[] = ['chunk' => $chunk, 'score' => $score];
        }
        usort($ranked, fn ($a, $b) => $b['score'] <=> $a['score']);
        $top = array_slice($ranked, 0, 3);
        if ($top === []) {
            return ['answer' => $emptyAnswer, 'citations' => []];
        }
        $sentences = [];
        foreach ($top as $row) {
            foreach ($this->sentences($row['chunk']->content) as $sentence) {
                $lower = mb_strtolower($sentence);
                foreach ($terms as $term) {
                    if (str_contains($lower, $term)) { $sentences[] = $sentence; break; }
                }
                if (count($sentences) >= 4) break 2;
            }
        }
        if ($sentences === []) $sentences = [mb_substr($top[0]['chunk']->content, 0, 400)];
        return [
            'answer' => implode(' ', array_unique($sentences)),
            'citations' => array_map(fn ($row) => [
                'chunk_id' => $row['chunk']->id,
                'document_id' => $row['chunk']->document_id,
                'document_title' => $row['chunk']->relationLoaded('document') ? $row['chunk']->document?->title : null,
                'position' => $row['chunk']->position,
                'excerpt' => mb_substr($row['chunk']->content, 0, 280),
            ], $top),
        ];
    }

    /** @return string[] */
    public function keywords(string $text, int $limit = 10): array
    {
        $freq = $this->frequencies($text);
        arsort($freq);
        return array_slice(array_keys($freq), 0, $limit);
    }

    /** @return string[] */
    private function sentences(string $text): array
    {
        $flat = preg_replace('/\s+/', ' ', trim($text)) ?? '';
        $parts = preg_split('/(?<=[.!?])\s+(?=[A-Z0-9])/', $flat) ?: [];
        return array_values(array_filter(array_map('trim', $parts), fn ($s) => mb_strlen($s) >= 15));
    }

    /** @return string[] */
    private function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\-]*/u', mb_strtolower($text), $m);
        return $m[0];
    }

    /** @return array<string,int> */
    private function frequencies(string $text): array
    {
        $freq = [];
        foreach ($this->words($text) as $word) {
            if (mb_strlen($word) < 3 || in_array($word, self::STOP, true) || is_numeric($word)) continue;
            $freq[$word] = ($freq[$word] ?? 0) + 1;
        }
        return $freq;
    }
}
