<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || $user->isSuperAdmin()) {
            return $next($request);
        }

        abort_unless($user->company_id && $user->company, 403, 'Your account is not linked to a company.');
        abort_unless($user->company->status === 'active', 403, 'Your company account is not active.');

        if ($user->company->subscription_ends_at?->isPast()) {
            abort(403, 'Your company subscription has expired.');
        }

        return $next($request);
    }
}
