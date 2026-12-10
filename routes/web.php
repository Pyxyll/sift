<?php

use App\Http\Controllers\BoardController;
use App\Http\Controllers\CallsController;
use App\Http\Controllers\CodeController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\IntakeController;
use App\Http\Controllers\RecordsController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TicketActionController;
use App\Http\Controllers\TicketController;
use App\Http\Middleware\RequirePersona;
use Illuminate\Support\Facades\Route;

Route::get('/', [IntakeController::class, 'create'])->name('report');
Route::post('/tickets', [IntakeController::class, 'store'])->name('tickets.store');

Route::get('/board', [BoardController::class, 'index'])->name('board');
Route::get('/calls', [CallsController::class, 'index'])->name('calls');
Route::post('/calls/{call:slug}/start', [CallsController::class, 'start'])->name('calls.start');
Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');

Route::middleware(RequirePersona::class)->prefix('/tickets/{ticket}')->name('tickets.')->group(function () {
    Route::post('/accept', [TicketActionController::class, 'accept'])->name('accept');
    Route::post('/reassign', [TicketActionController::class, 'reassign'])->name('reassign');
    Route::post('/override', [TicketActionController::class, 'override'])->name('override');
    Route::post('/duplicate', [TicketActionController::class, 'duplicate'])->name('duplicate');
    Route::post('/resolve', [TicketActionController::class, 'resolve'])->name('resolve');
    Route::post('/checked', [TicketActionController::class, 'clearFlag'])->name('checked');
    Route::post('/retriage', [TicketActionController::class, 'retriage'])->name('retriage');
    Route::post('/investigate', [TicketActionController::class, 'investigate'])->name('investigate');
});

Route::get('/team', [TeamController::class, 'index'])->name('team');
Route::get('/records', [RecordsController::class, 'index'])->name('records');
Route::get('/docs', [DocsController::class, 'index'])->name('docs');
Route::get('/docs/{doc}', [DocsController::class, 'show'])->name('docs.show');
Route::get('/code', [CodeController::class, 'index'])->name('code');
Route::get('/code/changes/{ref}', [CodeController::class, 'change'])->where('ref', 'CHG-\d{4}')->name('code.change');
Route::get('/code/{path}', [CodeController::class, 'file'])->where('path', '[A-Za-z0-9_./-]+')->name('code.file');
Route::post('/persona', [TeamController::class, 'persona'])->name('persona');
Route::post('/team/{engineer}/leave', [TeamController::class, 'leave'])->name('team.leave');

Route::get('/metrics', [InsightController::class, 'metrics'])->name('metrics');
Route::get('/evaluation', [InsightController::class, 'evaluation'])->name('evaluation');
Route::get('/how-it-works', [InsightController::class, 'howItWorks'])->name('how-it-works');
