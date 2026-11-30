<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use App\Services\OperationalAttendance;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class AuditScannerSyncFailure
{
    public function handle(Request $request, Closure $next)
    {
        if (! \App\Services\ScannerDeployment::existingOperations()) {
            return $next($request);
        }
        try {
            $response = $next($request);
        } catch (Throwable $error) {
            $status = $error instanceof ValidationException ? 422 : ($error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500);
            $this->record($request, $status);
            throw $error;
        }
        if ($response->getStatusCode() >= 400) {
            $this->record($request, $response->getStatusCode());
        }
        return $response;
    }

    private function record(Request $request, int $status): void
    {
        app(AuditLogger::class)->record('scanner.sync_failed', $request->attributes->get('scanner_terminal'),
            ['http_status' => $status], $request->user(), $request);
    }
}
