<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opts a page into the service worker's per-account offline page cache, so the
 * holder can reopen it and keep entering supported changes without a
 * connection. Pages without this header are never stored by the worker.
 */
class MarkOfflineCapablePage
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && $response->getStatusCode() === 200 && $request->user()) {
            $response->headers->set('X-IQAMS-Offline-Page', (string) $request->user()->id);
        }

        return $response;
    }
}
