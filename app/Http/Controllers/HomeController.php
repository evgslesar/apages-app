<?php

namespace App\Http\Controllers;

use App\Models\Landing;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        return view('home', [
            'landings' => Landing::query()
                ->with('offer:id,name')
                ->orderBy('slug')
                ->get(['id', 'offer_id', 'slug', 'domain']),
        ]);
    }
}
