<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountType
{
    public function handle(Request $request, Closure $next, string $type): Response
    {
        if (!$request->user() || $request->user()->account_type !== $type) {
            return response()->json([
                'success' => false,
                'message' => 'ليست لديك صلاحية الوصول إلى هذه الخدمة.',
            ], 403);
        }

        return $next($request);
    }
}
