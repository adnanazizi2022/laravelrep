<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $profile = $request->user()->profile()->first();

        return Inertia::render('dashboard', [
            'profileExists' => $profile !== null,
            'profileCompletion' => $profile?->completionPercentage() ?? 0,
        ]);
    }
}
