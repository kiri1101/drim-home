<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $mayReadDocs = Route::has('scramble.docs.ui') && Gate::allows('viewApiDocs');

        return view('home', [
            'rooms' => trans('home.rooms', [], 'fr'),
            'clientUrl' => config('app.frontend_url'),
            'docsUrl' => $mayReadDocs ? route('scramble.docs.ui') : null,
            'scriptVersion' => filemtime(public_path('home/house.min.js')),
        ]);
    }
}
