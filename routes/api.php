<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\OcrController;
use App\Http\Controllers\DoctrController; 
use App\Http\Controllers\VisionController;
use App\Http\Controllers\ActaVisionController;
use App\Http\Controllers\QrController;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Tu ruta de OCR
Route::post('/ocr', [OcrController::class, 'extraerTexto']);

// Nuevo endpoint V2
Route::post('/ocr-multi', [\App\Http\Controllers\OcrMultiController::class, 'extraerTexto']);

// --- NUEVA RUTA PARA DOCTR ---
Route::post('/ocr-doctr', [DoctrController::class, 'processImage']);
Route::post('/api-doctr', [DoctrController::class, 'apidoctr']);

// --- RUTAS PARA GEMINI VISION ---
Route::post('/icr-vision', [VisionController::class, 'procesarOCR']);
Route::post('/icr-acta', [ActaVisionController::class, 'procesarActa']);

// --- RUTAS PARA QR LECTOR ---
Route::post('/leer-qr', [QrController::class, 'readQr']);