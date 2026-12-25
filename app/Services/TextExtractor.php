<?php
namespace App\Services;
use App\Enums\DocumentExtension;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use ZipArchive;

class TextExtractor
{
    // Decompressed-size cap: a small DOCX/PDF must not expand into gigabytes
    // in memory (zip-bomb). 20 MB of XML/stream is far beyond a 10 MB upload's
    // real document body.
    private const MAX_DECOMPRESSED_BYTES = 20_000_000;

    public function extract(UploadedFile $file, DocumentExtension $extension): string
    {
        $path = $file->getRealPath();
        $text = match ($extension) {
            DocumentExtension::Txt => (string) file_get_contents($path),
            DocumentExtension::Docx => $this->fromDocx($path),
            DocumentExtension::Pdf => $this->fromPdf($path),
        };
        $text = $this->clean($text);
        if (mb_strlen(trim($text)) < 20) {
            throw new RuntimeException('No readable text was found in this file. Scanned/image PDFs need OCR, which DocMind does not run.');
        }
        return $text;
    }

    private function fromDocx(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('This DOCX file could not be opened.');
        // Only word/document.xml is read, and its uncompressed size is checked
        // before reading. No XML parser runs, so there is no XXE surface:
        // tags are stripped as plain text below.
        $stat = $zip->statName('word/document.xml');
        if ($stat === false) { $zip->close(); throw new RuntimeException('This DOCX file has no document body.'); }
        if ($stat['size'] > self::MAX_DECOMPRESSED_BYTES) {
            $zip->close();
            throw new RuntimeException('This DOCX file expands to too much text to process safely.');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) throw new RuntimeException('This DOCX file has no document body.');
        $xml = preg_replace('/<\/w:p>/', "\n\n", $xml) ?? $xml;
        $xml = preg_replace('/<w:tab[^>]*\/>/', ' ', $xml) ?? $xml;
        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    // Dependency-free PDF text extraction: inflate FlateDecode streams and read Tj/TJ text operators.
    private function fromPdf(string $path): string
    {
        $raw = (string) file_get_contents($path);
        $parts = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $streams)) {
            foreach ($streams[1] as $stream) {
                // Capped inflate: an over-cap stream fails to decode and is
                // skipped instead of exhausting memory.
                $decoded = @gzuncompress($stream, self::MAX_DECOMPRESSED_BYTES);
                if ($decoded === false) $decoded = @gzinflate($stream, self::MAX_DECOMPRESSED_BYTES);
                $content = $decoded === false ? $stream : $decoded;
                if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)\s*Tj/s', $content, $m)) {
                    foreach ($m[0] as $op) $parts[] = $this->pdfString($op);
                }
                if (preg_match_all('/\[(.*?)\]\s*TJ/s', $content, $m)) {
                    foreach ($m[1] as $arr) {
                        if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)/s', $arr, $inner)) {
                            $line = '';
                            foreach ($inner[0] as $s) $line .= $this->pdfString($s);
                            $parts[] = $line;
                        }
                    }
                }
                if (str_contains($content, 'BT')) $parts[] = "\n";
            }
        }
        $text = trim(implode(' ', $parts));
        if ($text === '') {
            // Last resort for uncompressed PDFs with plain strings.
            if (preg_match_all('/\(([^()]{4,})\)/', $raw, $m)) $text = implode(' ', $m[1]);
        }
        return $text;
    }

    private function pdfString(string $value): string
    {
        $start = strpos($value, '('); $end = strrpos($value, ')');
        if ($start === false || $end === false || $end <= $start) return '';
        $s = substr($value, $start + 1, $end - $start - 1);
        $s = str_replace(['\\(', '\\)', '\\\\', '\\n', '\\r', '\\t'], ['(', ')', '\\', "\n", ' ', ' '], $s);
        return $s;
    }

    private function clean(string $text): string
    {
        // Drop invalid UTF-8 bytes: PostgreSQL/MySQL reject them on insert,
        // and they are never readable document text.
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = str_replace("\0", '', $text);
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        return trim($text);
    }
}
