<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function index(): View
    {
        return view('landing.index', [
            'latestBlogs' => Blog::latest()->take(2)->get(),
        ]);
    }
}
