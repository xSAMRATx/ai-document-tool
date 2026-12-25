<?php
namespace App\Services;
use App\Models\Document;
use App\Models\DocumentChunk;

class DocumentProcessor
{
    public function __construct(private LocalAiService $local) {}

    public function chunkAndStore(Document $document, string $text): void
    {
        $document->chunks()->delete();
        // One bulk insert: a large document can produce thousands of chunks.
        $now = now();
        $rows = [];
        foreach ($this->chunks($text) as $i => $chunk) {
            $rows[] = [
                'document_id' => $document->id,
                'position' => $i + 1,
                'content' => $chunk,
                'word_count' => str_word_count($chunk),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 500) as $batch) DocumentChunk::insert($batch);
        $document->forceFill([
            'extracted_text' => $text,
            'word_count' => str_word_count($text),
            'keywords' => $this->local->keywords($text),
        ])->save();
    }

    /** @return string[] */
    private function chunks(string $text, int $size = 1000): array
    {
        $sentences = preg_split('/(?<=[.!?])\s+/', preg_replace('/\s+/', ' ', trim($text)) ?? '') ?: [];
        $chunks = []; $current = '';
        foreach ($sentences as $sentence) {
            if ($current !== '' && mb_strlen($current) + mb_strlen($sentence) + 1 > $size) {
                $chunks[] = trim($current); $current = '';
            }
            // A single very long sentence is hard-split so search still works.
            while (mb_strlen($sentence) > $size) {
                if ($current !== '') { $chunks[] = trim($current); $current = ''; }
                $chunks[] = mb_substr($sentence, 0, $size);
                $sentence = mb_substr($sentence, $size);
            }
            $current .= ($current === '' ? '' : ' ') . $sentence;
        }
        if (trim($current) !== '') $chunks[] = trim($current);
        return $chunks === [] ? [trim($text)] : $chunks;
    }
}
