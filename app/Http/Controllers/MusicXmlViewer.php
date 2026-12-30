<?php

namespace App\Http\Controllers;

use App\Models\SongFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class MusicXmlViewer extends Controller
{
    public function __invoke(SongFile $songFile): \Inertia\Response|\Illuminate\Http\RedirectResponse
    {
        if (!$songFile->song || !auth()->user()->isMemberOf($songFile->song->band_id)) {
            return redirect()->route('dashboard');
        }

        $music = Storage::disk('s3')->get($songFile->file_path);

        return Inertia::render('MusicXmlViewer', [
            'music' => $music,
            'song' => $songFile->song
        ]);
    }
}
