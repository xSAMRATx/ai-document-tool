<?php
namespace App\Http\Requests;
use App\Enums\DocumentExtension;
use Illuminate\Foundation\Http\FormRequest;

class StoreDocumentRequest extends FormRequest
{
 public function authorize(): bool { return true; }

 /** @return array<string,mixed> */
 public function rules(): array
 {
  return [
   // mimes checks the real MIME type, not the client-supplied file name.
   // Size limit comes from config (DOCMIND_MAX_UPLOAD_KB), never hardcoded.
   'file' => ['required','file','max:' . config('ai.max_upload_kb'),'mimes:' . implode(',', DocumentExtension::values())],
   'title' => ['nullable','string','max:190'],
   'tags' => ['nullable','string','max:500'],
  ];
 }
}
