<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Usage: account:agent  or  account:admin,super_admin  or just account */
class EnsureAccount
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();
        abort_unless($user->is_active, 403, 'This account is disabled.');
        abort_if($user->must_change_password, 403, 'Change your temporary password first.');
        abort_if($roles && ! in_array($user->role, $roles, true), 403, 'You are not allowed to do this.');

        \App\Support\Site::learn($request);

        return $next($request);
    }
}
