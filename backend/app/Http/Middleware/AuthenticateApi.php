<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthenticateApi
{
    public function handle(Request $request, Closure $next)
    {
        if ($raw = $request->header('X-API-Key')) {
            $key = ApiKey::with('user')->where('key_hash', hash('sha256', $raw))->first();
            abort_unless($key && (! $key->expires_at || $key->expires_at->isFuture()), 401, 'Invalid or expired API key.');
            $scope = $request->isMethodSafe() ? 'read' : 'write';
            abort_unless(in_array($scope, $key->scopes, true), 403, 'API key scope denied.');
            abort_if($request->is('api/v1/auth/*', 'api/v1/api-keys*', 'api/v1/admin/*'), 403, 'Use your dashboard session for this action.');
            $request->setUserResolver(fn () => $key->user);
            $key->forceFill(['last_used_at' => now()])->save();
        } else {
            $guard = Auth::guard('sanctum');
            $guard->forgetUser();
            $user = $guard->user();
            abort_unless($user, 401, 'Unauthenticated.');
            $request->setUserResolver(fn () => $user);
        }

        return $next($request);
    }
}
