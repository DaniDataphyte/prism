<?php

namespace App\Http\Middleware;

use App\Models\ApiCredential;
use Closure;
use Illuminate\Http\Request;

class ProjectApiToken
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        abort_unless($token && strlen($token) <= 200, 401, 'A project API token is required.');
        $credential = ApiCredential::where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->first();
        abort_unless($credential, 401, 'Invalid or expired API token.');
        abort_unless($credential->project_id === $request->route('project')->id, 403, 'This token does not grant access to this project.');
        $request->attributes->set('editorial_access', (bool) $credential->editorial_access);
        $credential->update(['last_used_at' => now()]);

        return $next($request);
    }
}
