<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\SmsGatewayBalance;
use Illuminate\Support\Facades\Http;
use App\Support\GhanaPhone;
use RuntimeException;
use Throwable;

/**
 * Transactional SMS through a Ghana aggregator (Arkesel by default).
 * The provider sits behind config so the account can change without code:
 * sign up, register the sender ID (TECHENGY), paste the API key into .env.
 */
class SmsGatewayService
{
    public function configured(): bool
    {
        return config('services.sms.provider', 'arkesel') === 'arkesel'
            && filled(config('services.sms.api_key'));
    }

    public function sendNotification(Notification $notification): string
    {
        return $this->send($notification->recipient, $notification->rendered_message);
    }

    /**
     * Refuses to contact the gateway while the account is known to be empty.
     * Costs nothing: no HTTP request is made when this throws.
     */
    private function guardBeforeSend(): void
    {
        $pausedUntil = (int) \Illuminate\Support\Facades\Cache::get('sms.paused_until', 0);
        if ($pausedUntil > now()->timestamp) {
            throw new \App\Exceptions\SmsPausedException('SMS sends are paused: the gateway reported insufficient balance. Top up the Arkesel account.');
        }

        $latest = \App\Models\SmsGatewayBalance::query()->latest('recorded_at')->first();
        if ($latest && $latest->recorded_at) {
            $recordedAt = \Illuminate\Support\Carbon::parse($latest->recorded_at);
            if ($recordedAt->gte(now()->subHours(6)) && (float) $latest->balance <= 0) {
                throw new \App\Exceptions\SmsPausedException('SMS balance was 0.00 at the last check; send skipped. Top up the Arkesel account.');
            }
        }
    }

    /** True when the gateway says the account has no credit (code 105). */
    private function isInsufficientBalance(\Illuminate\Http\Client\Response $response): bool
    {
        $body = strtolower((string) $response->body());

        return str_contains($body, 'insufficient balance')
            || str_contains($body, '"code":"105"')
            || str_contains($body, '"code":105');
    }

    /** Sends one SMS and returns the provider reference; throws on failure. */
    public function send(string $recipient, string $message): string
    {
        $this->guardBeforeSend();

        if (! $this->configured()) {
            throw new RuntimeException('SMS provider is not configured (set ARKESEL_API_KEY in .env).');
        }

        // One canonical Ghana form, however the number was entered or stored.
        $to = GhanaPhone::canonical($recipient);

        if ($to === null) {
            // Not a Ghana mobile: keep the previous generic behaviour so other
            // destinations still work.
            $to = preg_replace('/\D+/', '', $recipient);
            if (str_starts_with($to, '00')) {
                $to = substr($to, 2);
            }
            if (str_starts_with($to, '0')) {
                $to = '233'.substr($to, 1);
            }
        }

        if (! $to || strlen($to) < 9) {
            throw new RuntimeException('The SMS recipient number is invalid.');
        }

        $response = Http::acceptJson()->timeout(15)->get($this->baseUrl(), [
            'action' => 'send-sms',
            'api_key' => config('services.sms.api_key'),
            'to' => $to,
            'from' => config('services.sms.sender_id', 'TECHENGY'),
            'sms' => $message,
        ]);

        if ($this->isInsufficientBalance($response)) {
            \Illuminate\Support\Facades\Cache::put('sms.paused_until', now()->addMinutes(30)->timestamp, now()->addMinutes(30));
            throw new \App\Exceptions\SmsPausedException('SMS gateway reports insufficient balance; sends paused for 30 minutes.');
        }

        if ($response->failed()) {
            throw new RuntimeException('SMS gateway HTTP '.$response->status().': '.mb_substr($response->body(), 0, 300));
        }

        $payload = $response->json() ?? [];
        $code = strtolower((string) ($payload['code'] ?? ''));
        if ($code !== '' && str_contains($code, 'error')) {
            throw new RuntimeException('SMS gateway rejected the message: '.($payload['message'] ?? $code));
        }

        $reference = (string) ($payload['message_id'] ?? $payload['id'] ?? mb_substr($response->body(), 0, 191));

        // Every send tells us what is left in the account, for free. A failure
        // to record it must never turn a delivered message into an error, so
        // this is deliberately silent.
        if (isset($payload['balance']) && is_numeric($payload['balance'])) {
            try {
                SmsGatewayBalance::record((float) $payload['balance'], 'send', $payload['user'] ?? null, $reference);
            } catch (Throwable) {
                // Balance tracking is a bonus, not part of sending.
            }
        }

        return $reference;
    }

    /**
     * Ask the provider what the account balance is.
     *
     * Documented endpoint (check-balance), the same one the provider's own
     * client libraries use. Throws rather than guesses: a failed reading must
     * never look like a healthy balance.
     */
    public function fetchBalance(): SmsGatewayBalance
    {
        if (! $this->configured()) {
            throw new RuntimeException('SMS provider is not configured (set ARKESEL_API_KEY in .env).');
        }

        $response = Http::acceptJson()->timeout(15)->get($this->baseUrl(), [
            'action' => 'check-balance',
            'response' => 'json',
            'api_key' => config('services.sms.api_key'),
        ]);

        if ($response->failed()) {
            throw new RuntimeException('SMS balance check failed with HTTP '.$response->status().': '.mb_substr($response->body(), 0, 200));
        }

        $payload = $response->json() ?? [];
        if (! isset($payload['balance']) || ! is_numeric($payload['balance'])) {
            throw new RuntimeException('SMS gateway did not return a balance: '.mb_substr($response->body(), 0, 200));
        }

        return SmsGatewayBalance::record((float) $payload['balance'], 'check-balance', $payload['user'] ?? null);
    }

    /**
     * Refresh the stored balance, but not more often than the configured
     * interval — the monitor runs every few minutes and the provider's API
     * should not be called on every tick.
     *
     * Returns the newest reading without contacting the provider when it is
     * still fresh. Throws only when a reading was actually attempted and failed.
     */
    public function refreshBalance(bool $force = false): ?SmsGatewayBalance
    {
        $last = SmsGatewayBalance::mostRecent();
        $maxAgeMinutes = max(1, (int) config('services.sms.balance_refresh_minutes', 180));

        if (! $force && $last && $last->recorded_at->gt(now()->subMinutes($maxAgeMinutes))) {
            return $last;
        }

        return $this->fetchBalance();
    }

    /**
     * What the platform knows about the SMS account right now.
     *
     * `state` is what callers act on: ok, low, critical, or unknown when no
     * reading has ever been taken. Nobody is warned on `unknown` — a missing
     * measurement is not evidence of a problem, and shouting about it would
     * teach the owner to ignore the warning.
     */
    public function balanceStatus(): array
    {
        $snapshot = SmsGatewayBalance::mostRecent();
        $warningAt = (float) config('services.sms.balance_warning', 200);
        $criticalAt = (float) config('services.sms.balance_critical', 50);

        $balance = $snapshot ? (float) $snapshot->balance : null;
        $state = 'unknown';
        if ($balance !== null) {
            $state = $balance <= $criticalAt ? 'critical' : ($balance <= $warningAt ? 'low' : 'ok');
        }

        return [
            'state' => $state,
            'balance' => $balance,
            'account' => $snapshot?->account,
            'recorded_at' => $snapshot?->recorded_at,
            'age_hours' => $snapshot?->recorded_at ? (int) $snapshot->recorded_at->diffInHours(now()) : null,
            'warning_at' => $warningAt,
            'critical_at' => $criticalAt,
        ];
    }

    private function baseUrl(): string
    {
        return (string) config('services.sms.base_url', 'https://sms.arkesel.com/sms/api');
    }
}
