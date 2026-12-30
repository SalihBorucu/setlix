<?php

namespace App\Http\Middleware;

use App\Models\Setlist;
use App\Models\Song;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nudges a new band admin to add their first songs and first setlist.
 */
class DirectToOnboarding
{
    private const DONE = 'onboarding_completed_once';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get(self::DONE)) {
            return $next($request);
        }

        // Only admins can add songs and setlists, so there is nothing to nudge anyone else about.
        $band = $request->user()->adminBands()->first();

        if (! $band) {
            return $next($request);
        }

        $bandIds = $request->user()->bands()->pluck('bands.id');

        if (! Song::whereIn('band_id', $bandIds)->exists()) {
            return redirect()->route('songs.bulk-create', $band)
                ->with('message', "Now it's time to add your first song. You can add multiple songs at once.");
        }

        if (! Setlist::whereIn('band_id', $bandIds)->exists()) {
            return redirect()->route('setlists.create', $band)
                ->with('message', "Let's get started! Create your first setlist.");
        }

        // Remember it, so established users pay for these queries once per session.
        $request->session()->put(self::DONE, true);

        return $next($request);
    }
}
