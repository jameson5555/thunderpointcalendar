<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->isApproved()) {
            return redirect()->route('approval.pending')
                ->with('approvalDeclined', $user?->declined_at !== null);
        }

        return $next($request);
    }
}
