<?php
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DocumentController;
use Illuminate\Support\Facades\Route;

// Auth
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', [DocumentController::class, 'dashboard']);
    Route::get('/tags', [DocumentController::class, 'tags']);
    Route::get('/documents', [DocumentController::class, 'index']);
    Route::post('/documents', [DocumentController::class, 'store']);
    Route::get('/documents/{document}', [DocumentController::class, 'show']);
    Route::patch('/documents/{document}', [DocumentController::class, 'update']);
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);
    Route::post('/documents/{document}/summarize', [DocumentController::class, 'summarize']);
    Route::post('/documents/{document}/ask', [DocumentController::class, 'ask']);
    Route::get('/documents/{document}/search', [DocumentController::class, 'searchChunks']);
    Route::get('/documents/{document}/export-summary', [DocumentController::class, 'exportSummary']);
});
