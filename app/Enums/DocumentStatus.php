<?php
namespace App\Enums;
// Only Ready exists: extraction runs before a document row is created, so a
// failed upload is rejected with 422 and never stored.
enum DocumentStatus: string { case Ready='ready'; }
