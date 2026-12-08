<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Engineer actions need someone to be acting as an engineer. The demo has no passwords: pick a person in the sidebar. */
class RequirePersona
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->get('persona_id')) {
            return back()->with('flash', 'Choose who you are in the sidebar first. Engineer actions need a person.');
        }

        return $next($request);
    }
}
