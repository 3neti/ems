<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EmsOperatorGate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->get('ems.operator_authenticated', false)) {
            return redirect()->route('ems.operator.login');
        }
        return $next($request);
    }
}
