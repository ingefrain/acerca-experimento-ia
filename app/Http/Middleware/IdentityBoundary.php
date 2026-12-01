<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class IdentityBoundary
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(\App\Identity\IdentitySupport::enabled(),404);
        if ($request->user()) \App\Identity\IdentitySupport::active($request->user());
        $response=$next($request);
        foreach (['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer','X-Robots-Tag'=>'noindex, nofollow'] as $key=>$value) $response->headers->set($key,$value);
        return $response;
    }
}
