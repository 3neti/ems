<?php

namespace App\Http\Middleware;

use App\Ems\Authoring\AuthoringStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EmsOperatorGate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('ems.access_mode') === 'named') {
            if (! $request->user()) {
                return redirect()->route('ems.operator.login');
            }
            app(AuthoringStore::class)->authorize($request->user(), (string) config('ems.election_id'), 'view');

            return $next($request);
        }
        abort_unless(config('ems.access_mode') === 'legacy', 503, 'Unknown EMS access mode.');
        if (! $request->session()->get('ems.operator_authenticated', false)) {
            return redirect()->route('ems.operator.login');
        }

        return $next($request);
    }
}
