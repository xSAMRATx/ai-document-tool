<?php
namespace Database\Seeders;
use App\Enums\DocumentStatus;
use App\Models\Tag;
use App\Models\User;
use App\Services\DocumentProcessor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
class DatabaseSeeder extends Seeder
{
 public function run(): void
 {
  $user = User::updateOrCreate(['email' => 'demo@docmind.test'], ['name' => 'Demo Reader', 'password' => 'password']);
  $text = 'Laravel is a web application framework with expressive and elegant syntax. '
   . 'Laravel makes routing, database migrations and authentication simple for backend developers. '
   . 'Queues in Laravel move slow work such as sending email into background jobs so requests stay fast. '
   . 'Testing in Laravel uses PHPUnit and feature tests that call real HTTP endpoints. '
   . 'React is a JavaScript library for building user interfaces from reusable components. '
   . 'TypeScript adds static types to React applications and catches mistakes before runtime. '
   . 'Tailwind CSS provides utility classes so interfaces can be styled without writing custom CSS files. '
   . 'Together Laravel, React, TypeScript and Tailwind make a practical full stack for document tools. '
   . 'A document tool extracts text from files, splits the text into searchable chunks and answers questions from those chunks. '
   . 'Extractive summarization picks the most important original sentences, so it needs no paid AI service.';
  $document = $user->documents()->updateOrCreate(
   ['original_name' => 'laravel-react-guide.txt'],
   ['title' => 'Laravel and React Guide', 'extension' => 'txt', 'mime_type' => 'text/plain',
    'file_size' => strlen($text), 'status' => DocumentStatus::Ready]
  );
  app(DocumentProcessor::class)->chunkAndStore($document, $text);
  $tag = Tag::firstOrCreate(['user_id' => $user->id, 'slug' => 'learning'], ['name' => 'Learning']);
  $document->tags()->sync([$tag->id]);
 }
}
