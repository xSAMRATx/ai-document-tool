<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Library-wide questions belong to the user, not one document:
// document_id null marks them (citations carry each source document).
return new class extends Migration {
 public function up(): void {
  Schema::table('document_questions', function (Blueprint $t) {
   $t->foreignId('document_id')->nullable()->change();
  });
 }
 public function down(): void {
  // Library questions cannot survive a non-nullable column.
  Schema::table('document_questions', function (Blueprint $t) {
   $t->foreignId('document_id')->nullable(false)->change();
  });
 }
};
