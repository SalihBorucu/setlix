<?php

namespace App\Http\Controllers;

use App\Models\Setlist;
use App\Http\Requests\PublicSetlist\SubmitRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PublicSetlistController extends Controller
{
    /**
     * Display the public setlist view.
     */
    public function show(string $slug): Response
    {
        $setlist = Setlist::where('public_slug', $slug)
            ->where('is_public', true)
            ->firstOrFail();

        $setlist->load(['items', 'items.song:id,name,duration_seconds']);

        // Songs the client can still add
        $availableSongs = $setlist->band->songs()
            ->whereNotIn('id', $setlist->items->pluck('song_id')->filter())
            ->orderBy('name')
            ->get(['id', 'name', 'duration_seconds']);

        // Anyone with the link can read this, so only send what the page shows.
        return Inertia::render('PublicSetlist/Show', [
            'setlist' => $setlist->only(['name', 'description', 'public_slug', 'items']),
            'targetDuration' => $setlist->target_duration,
            'availableSongs' => $availableSongs
        ]);
    }

    /**
     * Submit the client's setlist changes.
     */
    public function submit(SubmitRequest $request): Response|RedirectResponse
    {
        $setlist = $request->setlist();
        $items = collect($request->validated('items'))->sortBy('order');
        $totalDuration = $items->sum('duration_seconds');

        if ($totalDuration > $setlist->target_duration) {
            return back()->withErrors([
                'duration' => 'The total duration exceeds the target duration. Please adjust your selection.'
            ]);
        }

        DB::transaction(function () use ($request, $setlist, $items, $totalDuration) {
            $setlist->replaceItems($items);

            $setlist->update([
                'client_name' => $request->validated('client_name'),
                'client_email' => $request->validated('client_email'),
                'total_duration' => $totalDuration,
                'submitted_at' => now(),
                'is_public' => false
            ]);
        });

        return Inertia::render('PublicSetlist/ThankYou', [
            'message' => 'Thank you for submitting your setlist preferences!'
        ]);
    }

    /**
     * Generate a public slug for a setlist.
     */
    public static function generatePublicSlug(): string
    {
        do {
            $slug = Str::random(16);
        } while (Setlist::where('public_slug', $slug)->exists());

        return $slug;
    }
}
