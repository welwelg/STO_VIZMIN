<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\NullSessionHandler;
use Symfony\Component\HttpFoundation\Response;

class KeepSessionOnLiveUpdate
{
    /**
     * Read the session but save nothing when a page reloads by itself. An error
     * message waits in the session for only one request, so a second tab that
     * reloads would take the message of a save in the first one.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->hasHeader('X-Live-Update')) {
            $request->session()->setHandler(new NullSessionHandler);
        }

        return $next($request);
    }
}
