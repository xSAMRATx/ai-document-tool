<?php
namespace App\Enums;
// Center of truth for provider names stored in DB / returned by the API.
enum AiProvider: string { case Local='local'; case OpenAiCompatible='openai_compatible'; }
