<?php

use App\Http\Controllers\BandController;
use App\Http\Controllers\BandMemberController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportSetlistToPdf;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MusicXmlViewer;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileSetupController;
use App\Http\Controllers\PublicSetlistController;
use App\Http\Controllers\SetlistController;
use App\Http\Controllers\SongController;
use App\Http\Controllers\SpotifyController;
use App\Http\Middleware\EnsureProfileIsComplete;
use Illuminate\Support\Facades\Route;

// Public pages
Route::get('/', [LandingController::class, 'index']);
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');

Route::middleware('throttle:public')->group(function () {
    Route::get('/invitations/{token}', [BandMemberController::class, 'acceptInvitation'])->name('invitations.accept');
    Route::get('/setlist/{slug}', [PublicSetlistController::class, 'show'])->name('public.setlist.show');
    Route::post('/setlist/{slug}/submit', [PublicSetlistController::class, 'submit'])->name('public.setlist.submit');
});

Route::middleware(['auth', EnsureProfileIsComplete::class])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('onboarding')->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/profile/complete', [ProfileSetupController::class, 'show'])->name('profile.complete');
    Route::post('/profile/complete', [ProfileSetupController::class, 'update'])->name('profile.complete.update');

    Route::post('/spotify/playlist-tracks', [SpotifyController::class, 'getPlaylistTracks'])
        ->middleware('throttle:expensive')
        ->name('spotify.playlist-tracks');

    Route::get('/music-xml-viewer/{songFile}', MusicXmlViewer::class)->name('songs.music-xml-viewer');

    // Controllers authorize against {band} only. scopeBindings() is what guarantees that the
    // {song}, {setlist}, {file}, {member} or {invitation} in the URL belongs to that band.
    Route::scopeBindings()->group(function () {
        Route::resource('bands', BandController::class)->except(['index']);
        Route::delete('bands/{band}/leave', [BandController::class, 'leave'])->name('bands.leave');

        Route::prefix('/bands/{band}/songs')->name('songs.')->group(function () {
            Route::get('/', [SongController::class, 'index'])->middleware('onboarding')->name('index');
            Route::post('/', [SongController::class, 'store'])->name('store');
            Route::get('/create', [SongController::class, 'create'])->name('create');
            Route::get('/bulk-create', [SongController::class, 'bulkCreate'])->name('bulk-create');
            Route::post('/bulk-store', [SongController::class, 'bulkStore'])->name('bulk-store');
            Route::get('/{song}', [SongController::class, 'show'])->name('show');
            Route::get('/{song}/edit', [SongController::class, 'edit'])->name('edit');
            Route::patch('/{song}', [SongController::class, 'update'])->name('update');
            Route::delete('/{song}', [SongController::class, 'destroy'])->name('destroy');
            Route::delete('/{song}/files/{file}', [SongController::class, 'deleteFile'])->name('files.destroy');
            Route::get('/{song}/files/{file}/download', [SongController::class, 'downloadFile'])->name('files.download');
        });

        Route::prefix('/bands/{band}/setlists')->name('setlists.')->group(function () {
            Route::get('/', [SetlistController::class, 'index'])->name('index');
            Route::post('/', [SetlistController::class, 'store'])->name('store');
            Route::get('/create', [SetlistController::class, 'create'])->name('create');
            Route::get('/{setlist}', [SetlistController::class, 'show'])->middleware('onboarding')->name('show');
            Route::get('/{setlist}/edit', [SetlistController::class, 'edit'])->name('edit');
            Route::put('/{setlist}', [SetlistController::class, 'update'])->name('update');
            Route::delete('/{setlist}', [SetlistController::class, 'destroy'])->name('destroy');
            Route::post('/{setlist}/duplicate', [SetlistController::class, 'duplicate'])->name('duplicate');
            Route::get('/{setlist}/export', ExportSetlistToPdf::class)->middleware('throttle:expensive')->name('export');
            Route::post('/{setlist}/make-public', [SetlistController::class, 'makePublic'])->name('make-public');
            Route::post('/{setlist}/make-private', [SetlistController::class, 'makePrivate'])->name('make-private');
        });

        Route::prefix('/bands/{band}')->name('bands.members.')->group(function () {
            Route::get('/members', [BandMemberController::class, 'index'])->name('index');
            Route::post('/members/invite', [BandMemberController::class, 'invite'])
                ->middleware(['verified', 'throttle:outgoing-mail'])
                ->name('invite');
            Route::delete('/members/{member}', [BandMemberController::class, 'remove'])->name('remove');
            Route::delete('/invitations/{invitation}', [BandMemberController::class, 'cancelInvitation'])->name('cancel-invitation');
        });
    });
});

require __DIR__.'/auth.php';
