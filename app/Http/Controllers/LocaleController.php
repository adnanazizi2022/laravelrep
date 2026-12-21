<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $request->validate([
            'locale' => ['required', 'string', Rule::in(config('locales.supported'))],
        ]);

        $locale = $request->string('locale')->toString();

        if ($user = $request->user()) {
            $user->locale = $locale;
            $user->save();
        } else {
            $request->session()->put('locale', $locale);
        }

        return back();
    }
}
