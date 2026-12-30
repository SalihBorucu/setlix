<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display the dashboard view with the user's bands.
     */
    public function index(Request $request): Response
    {
        $bands = $request->user()->bands()->withCount('members')->get();

        foreach ($bands as $band) {
            $band->cover_image_thumbnail_path = $band->cover_image_thumbnail_path
                ? Storage::url($band->cover_image_thumbnail_path)
                : null;
        }

        return Inertia::render('Dashboard', ['bands' => $bands]);
    }
}
