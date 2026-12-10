<?php

use App\Http\Controllers\EmsCompilationController;
use App\Http\Controllers\EmsFtsSealController;
use App\Http\Controllers\EmsObtController;
use App\Http\Controllers\EmsOperatorController;
use App\Http\Controllers\EmsRehearsalController;
use App\Http\Controllers\EmsVotingController;
use App\Http\Controllers\EmsWorkspaceController;
use App\Http\Middleware\EmsOperatorGate;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return to_route('ems.compile.index');
});

Route::prefix('ems')->name('ems.')->group(function (): void {
    Route::get('/operator/login', [EmsOperatorController::class, 'login'])->name('operator.login');
    Route::post('/operator/login', [EmsOperatorController::class, 'authenticate'])->name('operator.authenticate');
    Route::post('/operator/logout', [EmsOperatorController::class, 'logout'])->name('operator.logout');
    Route::middleware(EmsOperatorGate::class)->group(function (): void {
        Route::get('/workspace', [EmsWorkspaceController::class, 'index'])->name('workspace');
        Route::get('/workspace/fts-seal', [EmsFtsSealController::class, 'show'])->name('workspace.fts-seal');
        Route::post('/workspace/fts-seal', [EmsFtsSealController::class, 'store'])->name('workspace.fts-seal.store');
        Route::get('/workspace/precinct-opening', [EmsFtsSealController::class, 'show'])->name('workspace.opening');
        Route::post('/workspace/precinct-opening', [EmsFtsSealController::class, 'store'])->name('workspace.opening.store');
        Route::get('/workspace/precinct-voting', [EmsVotingController::class, 'show'])->name('workspace.voting');
        Route::get('/workspace/precinct-voting/ballot', [EmsVotingController::class, 'ballot'])->name('workspace.voting.ballot');
        Route::get('/workspace/precinct-voting/return', [EmsVotingController::class, 'electionReturn'])->name('workspace.voting.return');
        Route::get('/workspace/precinct-voting/reconciliation', [EmsVotingController::class, 'reconciliation'])->name('workspace.voting.reconciliation');
        Route::get('/workspace/precinct-voting/evidence-bundle', [EmsVotingController::class, 'evidenceBundle'])->name('workspace.voting.evidence-bundle');
        Route::post('/workspace/precinct-voting/{action}', [EmsVotingController::class, 'store'])
            ->whereIn('action', ['issue', 'redeem', 'spoil', 'accept', 'close', 'scan', 'return', 'attest-return', 'handoff'])->block(90, 5)->name('workspace.voting.store');
        Route::get('/workspace/rehearsal', [EmsRehearsalController::class, 'show'])->name('workspace.rehearsal');
        Route::post('/workspace/rehearsal', [EmsRehearsalController::class, 'advance'])->name('workspace.rehearsal.advance');
        Route::get('/workspace/rehearsal/return', [EmsRehearsalController::class, 'electionReturn'])->name('workspace.rehearsal.return');
        Route::get('/workspace/revisions/{id}/reference-ballot', [EmsWorkspaceController::class, 'referenceBallot'])->whereUuid('id')->name('workspace.reference-ballot');
        Route::get('/workspace/revisions/{id}/reference-demo/{run}', [EmsWorkspaceController::class, 'referenceDemoPdf'])->whereUuid(['id', 'run'])->name('workspace.reference-demo');
        Route::post('/workspace/revisions/{id}/designs', [EmsWorkspaceController::class, 'saveDesign'])->whereUuid('id')->name('workspace.designs.save');
        Route::post('/workspace/revisions', [EmsWorkspaceController::class, 'create'])->name('workspace.create');
        Route::post('/workspace/revisions/{id}/import', [EmsWorkspaceController::class, 'import'])->whereUuid('id')->name('workspace.import');
        Route::post('/workspace/revisions/{id}/validate', [EmsWorkspaceController::class, 'validateSource'])->whereUuid('id')->name('workspace.validate');
        Route::post('/workspace/revisions/{id}/generate', [EmsWorkspaceController::class, 'generate'])->whereUuid('id')->name('workspace.generate');
        Route::get('/obt', [EmsObtController::class, 'index'])->name('obt.index');
        Route::post('/obt', [EmsObtController::class, 'generate'])->name('obt.generate');
        Route::get('/obt/{id}', [EmsObtController::class, 'show'])->where('id', '[a-f0-9]{64}')->name('obt.show');
        Route::get('/obt/{id}/pdf', [EmsObtController::class, 'pdf'])->where('id', '[a-f0-9]{64}')->name('obt.pdf');
        Route::post('/obt/{id}/approve', [EmsObtController::class, 'approve'])->where('id', '[a-f0-9]{64}')->name('obt.approve');
        Route::post('/obt/{id}/compile', [EmsObtController::class, 'compile'])->where('id', '[a-f0-9]{64}')->name('obt.compile');
        Route::get('/obt/{id}/compile', fn (string $id) => to_route('ems.obt.show', ['id' => $id]))->where('id', '[a-f0-9]{64}');
        Route::get('/compile', [EmsCompilationController::class, 'index'])->name('compile.index');
        Route::match(['get', 'post'], '/compile/preview', [EmsCompilationController::class, 'preview'])->name('compile.preview');
        Route::post('/compile', [EmsCompilationController::class, 'compile'])->name('compile.store');
        Route::post('/compile/batch', [EmsCompilationController::class, 'batch'])->name('compile.batch');
    });
});
