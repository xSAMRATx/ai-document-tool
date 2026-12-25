<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
 public function authorize(): bool { return true; }

 protected function prepareForValidation(): void
 {
  // Emails are case-insensitive in practice; one stored form prevents
  // mixed-case duplicates and login lockouts.
  if (is_string($this->input('email'))) {
   $this->merge(['email' => Str::lower(trim($this->input('email')))]);
  }
 }

 /** @return array<string,mixed> */
 public function rules(): array
 {
  return [
   'name' => ['required','string','max:100'],
   'email' => ['required','email','max:190','unique:users,email'],
   'password' => ['required', Password::min(8)],
  ];
 }
}
