<?php

namespace App\Http\Controllers;

use App\Models\Band;
use App\Models\Setlist;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class ExportSetlistToPdf extends Controller
{
    public function __invoke(Band $band, Setlist $setlist): Response
    {
        $this->authorize('view', $band);

        $setlist->load('items.song');

        return Pdf::loadView('pdf.setlist', ['setlist' => $setlist])
            ->download(sprintf('setlist_%s_%s.pdf', Str::slug($setlist->name), now()->format('Y-m-d')));
    }
}
