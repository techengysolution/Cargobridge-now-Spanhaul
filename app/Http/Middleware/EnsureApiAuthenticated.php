<?php

namespace App\Http\Middleware;

use App\Models\ApiAuditLogEntry;
use App\Models\ApiCredential;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for /api/v1. Resolves the Bearer token to an ApiCredential, binds
 * the credential (and its company) to the request, and writes one
 * api_audit_log row per call — including the rejections. Tenancy is the
 * point: downstream controllers query against
 * $request->attributes->get('api.credential')->company_id and nothing
 * outside that company can ever be returned.
 */
class EnsureApiAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('api.started_at', microtime(true));

        $credential = ApiCredential::byToken($this->bearerToken($request));

        if ($credential === null) {
            return $this->reject($request, null, 401, 'unauthenticated', 'Missing or unknown bearer token. Use Authorization: Bearer <your token>.');
        }

        if (! $credential->is_active) {
            return $this->reject($request, $credential, 403, 'inactive', 'This API credential has been deactivated.');
        }

        $this->touchLastUsed($credential);
        $request->attributes->set('api.credential', $credential);

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            // A 404 or 429 raised inside the controller unwinds the stack
            // as an exception, so the success path never sees it as a
            // response. Audit the failure, then let it render normally.
            $status = method_exists($exception, 'getStatusCode') ? (int) $exception->getStatusCode() : 500;
            $this->audit($request, $credential, new Response('', $status), $this->outcomeFor($status));
            throw $exception;
        }

        $this->audit($request, $credential, $response);

        return $response;
    }

    private function bearerToken(Request $request): ?string
    {
        $header = $request->header('Authorization', '');

        return preg_match('/^Bearer\s+(\S+)$/i', $header, $m) === 1 ? $m[1] : null;
    }

    private function reject(Request $request, ?ApiCredential $credential, int $status, string $outcome, string $message): Response
    {
        $response = response()->json(['error' => $outcome, 'message' => $message], $status);
        $this->audit($request, $credential, $response, $outcome);

        return $response;
    }

    private function touchLastUsed(ApiCredential $credential): void
    {
        // Throttle the write: only record a new last_used_at once a minute,
        // so a busy integration does not turn every request into a UPDATE.
        if ($credential->last_used_at === null || $credential->last_used_at->lt(now()->subMinute())) {
            $credential->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }

    private function audit(Request $request, ?ApiCredential $credential, Response $response, ?string $forcedOutcome = null): void
    {
        ApiAuditLogEntry::create([
            'credential_id' => $credential?->id,
            'company_id' => $credential?->company_id,
            'method' => $request->method(),
            'path' => $request->path(),
            'ip' => substr((string) $request->ip(), 0, 45),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'status' => (int) $response->getStatusCode(),
            'outcome' => $forcedOutcome ?? $this->outcomeFor((int) $response->getStatusCode()),
            'duration_ms' => max(0, (int) round((microtime(true) - (float) $request->attributes->get('api.started_at', microtime(true))) * 1000)),
            'created_at' => now(),
        ]);
    }

    private function outcomeFor(int $status): string
    {
        return match (true) {
            $status < 400 => 'ok',
            $status === 401 => 'unauthenticated',
            $status === 403 => 'forbidden',
            $status === 404 => 'not_found',
            $status === 429 => 'rate_limited',
            default => 'error',
        };
    }
}
