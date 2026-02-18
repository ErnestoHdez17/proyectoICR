<?php

use Illuminate\Support\Facades\Route;

// Ruta raíz apunta a tu vista 'index'
Route::get('/', function () {
    return view('index');
});

// Nueva ruta (Multi-página)
Route::get('/multi', [\App\Http\Controllers\OcrMultiController::class, 'index']);

// Ruta para la nueva interfaz de docTR
Route::get('/doctr', function () {
    return view('doctr');
});

// Ruta Gemini
Route::get('/vision-demo', function () {
    return view('vision');
})->name('vision.demo');

Route::post('/api/process-vision', [App\Http\Controllers\VisionController::class, 'procesarOCR'])->name('vision.process');