<?php
namespace App\Services;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use ZipArchive;

class TextExtractor
{
    public function extract(UploadedFile|string $file, string $extension): string
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $text = match (strtolower($extension)) {
            'txt', 'md' => (string) file_get_contents($path),
            'docx' => $this->fromDocx($path),
            'pdf' => $this->fromPdf($path),
            default => throw new RuntimeException('Only PDF, DOCX and TXT files are supported.'),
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
                $decoded = @gzuncompress($stream);
                if ($decoded === false) $decoded = @gzinflate($stream);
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
        $text = str_replace("\0", '', $text);
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        return trim($text);
    }
}
