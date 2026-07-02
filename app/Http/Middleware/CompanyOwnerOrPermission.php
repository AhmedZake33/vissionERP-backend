<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CompanyOwnerOrPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        abort_unless(
            $user && ($user->isCompanyOwner() || $user->can($permission)),
            403,
            'You do not have permission to manage company access.'
        );

        return $next($request);
    }
}
