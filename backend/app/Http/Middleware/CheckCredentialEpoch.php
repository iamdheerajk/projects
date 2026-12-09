<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckCredentialEpoch
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ($request->user()->suspended_at ||
            (int) $request->session()->get('credential_epoch', 0) !== (int) $request->user()->credential_epoch)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(401);
        }

        return $next($request);
    }
}
