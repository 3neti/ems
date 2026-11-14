<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EmsOperatorController extends Controller
{
    public function login(): Response
    {
        return Inertia::render('Ems/OperatorLogin');
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $token = (string) config('ems.operator_token');
        if ($token === '' || ! hash_equals($token, (string) $request->string('token'))) {
            return back()->withErrors(['token' => 'Operator token is invalid.']);
        }
        $request->session()->put('ems.operator_authenticated', true);
        return to_route('ems.compile.index');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget('ems.operator_authenticated');
        return to_route('ems.operator.login');
    }
}
