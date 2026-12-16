<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class RequireLearnerToken
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->bearerToken() && $request->user()?->currentAccessToken() instanceof PersonalAccessToken && $request->user()->tokenCan('learner:access'), 403);

        return $next($request);
    }
}
