<?php

use App\Http\Controllers\Agent\ChatController as AgentChatController;
use App\Http\Controllers\Agent\DispatchController as AgentDispatchController;
use App\Http\Controllers\Agent\DispatchRequestController as AgentDispatchRequestController;
use App\Http\Controllers\Agent\EmailController as AgentEmailController;
use App\Http\Controllers\Agent\JournalController as AgentJournalController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\Library\NoteController;
use App\Http\Controllers\Library\SourceController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\TickController;
use Illuminate\Support\Facades\Route;

// Elk token heeft eigen rechten (api_tokens / api_token_abilities); zie ApiToken::ABILITIES.

Route::middleware('juno.ability:kernel')->group(function () {
    Route::post('/ticks', [TickController::class, 'store']);
    Route::post('/ticks/claim', [TickController::class, 'claim']);
    Route::post('/ticks/{tick}/events', [TickController::class, 'storeEvent']);
    Route::get('/ticks/{tick}/documents', [DocumentController::class, 'index']);
    Route::post('/ticks/{tick}/documents/{name}', [DocumentController::class, 'store']);
    Route::post('/ticks/{tick}/dispatches', [DispatchController::class, 'store']);
    Route::get('/ticks/{tick}/dispatches/requested', [DispatchController::class, 'requested']);
    Route::post('/dispatches/{dispatch}/start', [DispatchController::class, 'start']);
    Route::post('/dispatches/{dispatch}/events', [DispatchController::class, 'storeEvent']);
    Route::post('/dispatches/{dispatch}/result', [DispatchController::class, 'storeResult']);
    Route::get('/journal', [JournalController::class, 'index']);
    Route::post('/ticks/{tick}/journal', [JournalController::class, 'store']);
    Route::post('/mail', [MailController::class, 'store']);
    Route::get('/ticks/{tick}/agent', [AgentController::class, 'forTick']);
    Route::post('/agents/{agent}/events', [AgentController::class, 'storeEvent']);
});

// Voor Juno zelf (token juno): namens de agent van de tick die loopt.
Route::prefix('agent')->group(function () {
    Route::get('/journal', [AgentJournalController::class, 'index'])->middleware('juno.ability:journal.read');
    Route::post('/journal', [AgentJournalController::class, 'store'])->middleware('juno.ability:journal.write');
    Route::get('/dispatches', [AgentDispatchController::class, 'index'])->middleware('juno.ability:dispatch.read');
    Route::post('/dispatches', [AgentDispatchRequestController::class, 'store'])->middleware('juno.ability:dispatch.request');
    Route::get('/chats', [AgentChatController::class, 'index'])->middleware('juno.ability:dispatch.read');
    Route::get('/emails', [AgentEmailController::class, 'index'])->middleware('juno.ability:email.read');
    Route::post('/emails', [AgentEmailController::class, 'store'])->middleware('juno.ability:email.send');
});

Route::prefix('library')->group(function () {
    Route::middleware('juno.ability:library.read')->group(function () {
        Route::get('/sources', [SourceController::class, 'index']);
        Route::get('/sources/lookup', [SourceController::class, 'lookup']);
        Route::get('/sources/{source}', [SourceController::class, 'show']);
        Route::get('/notes', [NoteController::class, 'index']);
        Route::get('/notes/{note}', [NoteController::class, 'show']);
    });

    Route::middleware('juno.ability:library.write')->group(function () {
        Route::post('/sources', [SourceController::class, 'store']);
        Route::patch('/sources/{source}', [SourceController::class, 'update']);
        Route::delete('/sources/{source}', [SourceController::class, 'destroy']);
        Route::post('/sources/{source}/notes', [NoteController::class, 'store']);
        Route::patch('/notes/{note}', [NoteController::class, 'update']);
        Route::post('/notes/{note}/versions', [NoteController::class, 'storeVersion']);
        Route::delete('/notes/{note}', [NoteController::class, 'destroy']);
    });
});
