<?php
return [
    // Center of truth: provider choice lives here / in .env. Local needs no key and is the default.
    'provider' => env('AI_PROVIDER', 'local'),
    'base_url' => env('AI_BASE_URL', 'https://api.openai.com/v1'),
    'api_key' => env('AI_API_KEY'),
    'model' => env('AI_MODEL', 'gpt-4o-mini'),
    'timeout' => (int) env('AI_TIMEOUT', 30),
    'max_upload_kb' => (int) env('DOCMIND_MAX_UPLOAD_KB', 10240),
];
