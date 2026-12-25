<?php
namespace App\Services;
use App\Models\Document;

class DocumentProcessor
{
    public function __construct(private LocalAiService $local) {}

    public function chunkAndStore(Document $document, string $text): void
    {
        $document->chunks()->delete();
        foreach ($this->chunks($text) as $i => $chunk) {
            $document->chunks()->create([
                'position' => $i + 1,
                'content' => $chunk,
                'word_count' => str_word_count($chunk),
            ]);
        }
        $document->forceFill([
            'extracted_text' => $text,
            'word_count' => str_word_count($text),
            'keywords' => $this->local->keywords($text),
        ])->save();
    }

    /** @return string[] */
    public function chunks(string $text, int $size = 1000): array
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
