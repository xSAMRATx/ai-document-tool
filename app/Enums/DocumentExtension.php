<?php
namespace App\Enums;
// Supported upload types. Markdown files arrive as text/plain, so they are
// detected (and stored) as Txt; the .md name is still accepted by the UI.
enum DocumentExtension: string
{
 case Pdf='pdf'; case Docx='docx'; case Txt='txt';

 /** @return string[] */
 public static function values(): array { return array_column(self::cases(), 'value'); }
}
