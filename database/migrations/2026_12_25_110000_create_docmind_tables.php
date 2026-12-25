<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('documents', function (Blueprint $t) {
   $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->string('title'); $t->string('original_name'); $t->string('mime_type')->nullable();
   $t->string('extension', 10); $t->string('file_path')->nullable(); $t->unsignedBigInteger('file_size')->default(0);
   $t->string('status')->default('ready'); $t->longText('extracted_text')->nullable();
   $t->unsignedInteger('word_count')->default(0); $t->longText('summary')->nullable();
   $t->string('summary_provider')->nullable(); $t->json('keywords')->nullable(); $t->text('error_message')->nullable();
   $t->timestamps(); $t->index(['user_id','created_at']);
  });
  Schema::create('document_chunks', function (Blueprint $t) {
   $t->id(); $t->foreignId('document_id')->constrained()->cascadeOnDelete();
   $t->unsignedInteger('position'); $t->longText('content'); $t->unsignedInteger('word_count')->default(0);
   $t->timestamps(); $t->unique(['document_id','position']);
  });
  Schema::create('tags', function (Blueprint $t) {
   $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->string('name'); $t->string('slug'); $t->timestamps(); $t->unique(['user_id','slug']);
  });
  Schema::create('document_tag', function (Blueprint $t) {
   $t->foreignId('document_id')->constrained()->cascadeOnDelete();
   $t->foreignId('tag_id')->constrained()->cascadeOnDelete(); $t->timestamps();
   $t->primary(['document_id','tag_id']);
  });
  Schema::create('document_questions', function (Blueprint $t) {
   $t->id(); $t->foreignId('document_id')->constrained()->cascadeOnDelete();
   $t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->text('question'); $t->longText('answer'); $t->string('provider')->default('local');
   $t->json('citations')->nullable(); $t->timestamps();
  });
  Schema::create('usage_events', function (Blueprint $t) {
   $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
   $t->string('type'); $t->string('provider')->nullable(); $t->unsignedInteger('units')->default(1);
   $t->timestamps(); $t->index(['user_id','type','created_at']);
  });
 }
 public function down(): void {
  Schema::dropIfExists('usage_events'); Schema::dropIfExists('document_questions');
  Schema::dropIfExists('document_tag'); Schema::dropIfExists('tags');
  Schema::dropIfExists('document_chunks'); Schema::dropIfExists('documents');
 }
};
