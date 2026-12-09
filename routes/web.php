<?php

use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\ProposalController;
use App\Http\Controllers\StaffController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public — no account required
|--------------------------------------------------------------------------
| Objective 2: every approved description is readable by anyone, including
| automated harvesters. Only the full document is gated.
*/
Route::get('/', [ArchiveController::class, 'home'])->name('home');
Route::get('/search', [ArchiveController::class, 'search'])->name('search');
Route::get('/record/{paper}', [ArchiveController::class, 'record'])->name('record');
Route::get('/sitemap.xml', [ArchiveController::class, 'sitemap'])->name('sitemap');

/* The document itself checks the access level and the signed-in role. */
Route::get('/record/{paper}/preview', [ArchiveController::class, 'preview'])->name('preview');
Route::get('/record/{paper}/download', [ArchiveController::class, 'download'])->name('download');

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::patch('/profile', [AuthController::class, 'updateProfile']);

    /* Asking the adviser for a withheld document: a named reader, or nothing. */
    Route::post('/record/{paper}/request-copy', [ArchiveController::class, 'requestCopy'])
        ->name('request-copy');

    /* Any signed-in user may deposit and see their own submissions. */
    Route::get('/deposit', [DepositController::class, 'create'])->name('deposit');
    Route::post('/deposit', [DepositController::class, 'store']);
    Route::get('/publications', [StaffController::class, 'publications'])->name('publications');

    /*
    |----------------------------------------------------------------------
    | Proposal screening - before the research is done
    |----------------------------------------------------------------------
    | A separate moment from the deposit below, one or two semesters earlier.
    | A student brings a proposed title, the archive is searched for work that
    | already covers it, and the adviser decides on the topic. Nothing is
    | deposited here, and the duplicate check deliberately does NOT run again
    | at deposit: by then the paper is bound and the question is settled.
    */
    Route::get('/proposals/create', [ProposalController::class, 'create'])->name('proposals.create');
    Route::post('/proposals', [ProposalController::class, 'store'])->name('proposals.store');
    Route::get('/proposals/{proposal}', [ProposalController::class, 'show'])->name('proposals.show');
});

/* The decision and the queue belong to whoever supervises the topic. */
Route::middleware(['auth', EnsureRole::class . ':admin,librarian,adviser,faculty'])->group(function () {
    Route::post('/proposals/{proposal}/decision', [ProposalController::class, 'decision'])->name('proposals.decision');
    Route::get('/adviser/queue', [ProposalController::class, 'queue'])->name('adviser.queue');
});

/*
|--------------------------------------------------------------------------
| Research teachers and administrators
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', EnsureRole::class . ':admin,librarian,adviser,faculty'])->group(function () {
    Route::get('/dashboard', [StaffController::class, 'dashboard'])->name('dashboard');
    Route::post('/publications/{paper}/approve', [StaffController::class, 'approve'])->name('papers.approve');
});

/*
|--------------------------------------------------------------------------
| Research output analytics
|--------------------------------------------------------------------------
| Counts and distributions of the holdings - by college, by academic year, by
| subject area - plus the screening activity behind them. Read by the research
| office, so it is the librarian's and the administrator's page.
*/
Route::middleware(['auth', EnsureRole::class . ':admin,librarian'])->group(function () {
    Route::get('/analytics', [StaffController::class, 'reports'])->name('analytics');
    /* The page was called "reports" in v1; the old link still resolves. */
    Route::get('/reports', [StaffController::class, 'reports'])->name('reports');
});

/*
|--------------------------------------------------------------------------
| Administrators only
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', EnsureRole::class . ':admin'])->group(function () {
    Route::delete('/publications/{paper}', [StaffController::class, 'destroy'])->name('papers.destroy');
    Route::get('/logs', [StaffController::class, 'logs'])->name('logs');

    Route::get('/backups', [BackupController::class, 'index'])->name('backups');
    Route::post('/backups', [BackupController::class, 'run'])->name('backups.run');
    Route::post('/backups/{backup}/verify', [BackupController::class, 'verify'])->name('backups.verify');
    Route::post('/backups/{backup}/restore', [BackupController::class, 'restore'])->name('backups.restore');
    Route::delete('/backups/{backup}', [BackupController::class, 'destroy'])->name('backups.destroy');
});
