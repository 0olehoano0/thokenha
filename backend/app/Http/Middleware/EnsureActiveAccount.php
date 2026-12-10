<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->hasVerifiedEmail() && ! $user->suspended_at, 403, 'Tài khoản chưa kích hoạt hoặc đang bị khóa.');

        return $next($request);
    }
}
