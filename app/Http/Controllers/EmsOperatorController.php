<?php

namespace App\Http\Controllers;

use App\Ems\Authoring\AuthoringStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

final class EmsOperatorController extends Controller
{
    public function login(): Response
    {
        return Inertia::render('Ems/OperatorLogin', ['namedAccess' => config('ems.access_mode') === 'named']);
    }

    public function authenticate(Request $request): RedirectResponse
    {
        if (config('ems.access_mode') === 'named') {
            $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
            $data['email'] = strtolower(trim($data['email']));
            $key = 'ems-login:'.hash('sha256', $data['email'].'|'.$request->ip());
            if (RateLimiter::tooManyAttempts($key, 5)) {
                return back()->withErrors(['email' => 'Too many attempts. Please try again in one minute.']);
            }
            RateLimiter::hit($key, 60);
            if (! Auth::attempt($data + ['ems_active' => true]) || ! app(AuthoringStore::class)->role(Auth::user(), (string) config('ems.election_id'))) {
                Auth::logout();

                return back()->withErrors(['email' => 'Credentials or election access are invalid.']);
            }
            RateLimiter::clear($key);
            $request->session()->regenerate();
            $request->session()->forget('ems.operator_authenticated');
            app(AuthoringStore::class)->event(Auth::user(), (string) config('ems.election_id'), 'operator.signed_in', []);

            return to_route('ems.workspace');
        }
        abort_unless(config('ems.access_mode') === 'legacy', 503, 'Unknown EMS access mode.');
        $token = (string) config('ems.operator_token');
        if ($token === '' || ! hash_equals($token, (string) $request->string('token'))) {
            return back()->withErrors(['token' => 'Operator token is invalid.']);
        }
        $request->session()->put('ems.operator_authenticated', true);
        $request->session()->regenerate();

        return to_route('ems.compile.index');
    }

    public function logout(Request $request): RedirectResponse
    {
        if (config('ems.access_mode') === 'named' && $request->user()) {
            app(AuthoringStore::class)->event($request->user(), (string) config('ems.election_id'), 'operator.signed_out', []);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('ems.operator.login');
    }
}
