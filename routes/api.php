<?php
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DocumentController;
use Illuminate\Support\Facades\Route;

// Auth (throttled: credential guessing must not be unlimited)
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', [DocumentController::class, 'dashboard']);
    Route::get('/tags', [DocumentController::class, 'tags']);
    Route::get('/documents', [DocumentController::class, 'index']);
    Route::get('/ask', [DocumentController::class, 'libraryQuestions']);
    // Uploads and provider calls are the expensive routes (extraction CPU,
    // and a remote provider key's quota when one is configured).
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/documents', [DocumentController::class, 'store']);
        Route::post('/documents/{document}/summarize', [DocumentController::class, 'summarize']);
        Route::post('/documents/{document}/ask', [DocumentController::class, 'ask']);
        Route::post('/ask', [DocumentController::class, 'askLibrary']);
    });
    Route::get('/documents/{document}', [DocumentController::class, 'show']);
    Route::patch('/documents/{document}', [DocumentController::class, 'update']);
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);
    Route::get('/documents/{document}/download', [DocumentController::class, 'download']);
    Route::get('/documents/{document}/search', [DocumentController::class, 'searchChunks']);
    Route::get('/documents/{document}/export-summary', [DocumentController::class, 'exportSummary']);
});
