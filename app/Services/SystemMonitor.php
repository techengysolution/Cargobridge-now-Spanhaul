<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\MonitorSetting;
use App\Models\SystemMonitorRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

class SystemMonitor
{
    public function run(bool $sendAlert = true): SystemMonitorRun
    {
        $settings = MonitorSetting::current();
        $checks = [];

        $checks[] = $this->databaseCheck();
        foreach ((array) config('monitoring.portal_urls') as $label => $url) {
            $checks[] = $this->portalCheck((string) $label, (string) $url);
        }
        $checks[] = $this->queueCheck();
        $checks[] = $this->notificationCheck();
        $checks[] = $this->smsGatewayCheck();
        $checks[] = $this->usageCreditCheck();
        $checks[] = $this->paystackCheck();
        $checks[] = $this->backupCheck((string) $settings->backup_path);
        $checks[] = $this->salesSlaCheck();

        if (config('monitoring.check_certificates', true)) {
            foreach ((array) config('monitoring.portal_urls') as $label => $url) {
                $host = parse_url((string) $url, PHP_URL_HOST);
                if ($host) {
                    $checks[] = $this->certificateCheck((string) $label, $host);
                }
            }
        }

        $failureCount = collect($checks)->where('ok', false)->count();
        $run = SystemMonitorRun::create([
            'status' => $failureCount > 0 ? 'attention' : 'healthy',
            'checks' => $checks,
            'failure_count' => $failureCount,
        ]);

        if ($failureCount > 0) {
            ActivityLog::create([
                'action' => 'monitor.attention',
                'description' => "Automated monitoring found {$failureCount} check(s) needing attention.",
                'context' => ['monitor_run_id' => $run->id, 'failed' => collect($checks)->where('ok', false)->pluck('label')->values()],
            ]);

            if ($sendAlert && $settings->alert_email && $this->alertIsDue($settings)) {
                $this->sendAlert($run, $settings);
            }
        }

        return $run->fresh();
    }

    private function databaseCheck(): array
    {
        try {
            DB::connection()->getPdo();
            DB::table('migrations')->limit(1)->exists();

            return $this->check('Database', true, 'Connected');
        } catch (Throwable $exception) {
            return $this->check('Database', false, 'Connection failed');
        }
    }

    private function portalCheck(string $label, string $url): array
    {
        try {
            $response = Http::acceptJson()
                ->timeout((int) config('monitoring.http_timeout_seconds', 12))
                ->get($url);
            $ok = $response->successful() && $response->json('status') === 'ok';

            return $this->check($label.' HTTPS', $ok, $ok ? 'HTTP 200 and healthy' : 'Unexpected health response');
        } catch (Throwable) {
            return $this->check($label.' HTTPS', false, 'Could not reach '.$url);
        }
    }

    private function queueCheck(): array
    {
        try {
            $failed = (int) DB::table('failed_jobs')->count();
            $oldest = DB::table('jobs')->min('created_at');
            $age = $oldest ? now()->timestamp - (int) $oldest : 0;
            $stale = $age > (int) config('monitoring.queue_stale_seconds', 900);
            $ok = $failed === 0 && ! $stale;
            $detail = $failed > 0
                ? "{$failed} failed job(s)"
                : ($stale ? 'Oldest queued job is '.(int) floor($age / 60).' minutes old' : ($oldest ? 'Queue is draining' : 'Queue is empty'));

            return $this->check('Queue freshness', $ok, $detail);
        } catch (Throwable) {
            return $this->check('Queue freshness', false, 'Queue tables could not be checked');
        }
    }

    private function notificationCheck(): array
    {
        $hours = max(1, (int) config('monitoring.notification_window_hours', 24));

        try {
            $query = DB::table('notifications')->where('created_at', '>=', now()->subHours($hours));
            $total = (clone $query)->count();
            $failed = (clone $query)->where('delivery_status', 'failed')->count();
            $queued = (clone $query)->where('delivery_status', 'queued')->count();
            $rate = $total > 0 ? round(($failed / $total) * 100, 1) : 0;

            $ok = $failed === 0 && $queued < 100;
            $detail = $failed === 0
                ? ($queued > 0 ? "{$total} notification(s), {$queued} queued, none failed" : "{$total} notification(s), none failed")
                : "{$failed} of {$total} failed ({$rate}%) — {$queued} still queued";

            return $this->check(
                'Notification delivery ('.$hours.'h)',
                $ok,
                $detail,
            );
        } catch (Throwable) {
            return $this->check('Notification delivery ('.$hours.'h)', false, 'Notification records could not be checked');
        }
    }

    private function smsGatewayCheck(): array
    {
        try {
            $service = app(SmsGatewayService::class);

            if (! $service->configured()) {
                return $this->check('SMS gateway', false, 'ARKESEL_API_KEY missing — SMS queued but not sent');
            }

            // Ask the provider for the balance at most every few hours; every
            // other run reads the stored figure. A balance that cannot be read
            // right now is not a failure of the gateway — the key is set and
            // messages are going out — so it is reported, not alarmed on.
            $unread = null;
            try {
                $service->refreshBalance();
            } catch (Throwable $e) {
                $unread = $e->getMessage();
            }

            $status = $service->balanceStatus();

            if ($status['state'] === 'unknown') {
                return $this->check(
                    'SMS gateway',
                    true,
                    'Arkesel key set, sender '.config('services.sms.sender_id', 'TECHENGY')
                        .($unread ? ' — balance unreadable right now: '.mb_substr($unread, 0, 120) : ' — balance not read yet'),
                );
            }

            $balance = (int) $status['balance'];
            $age = $status['age_hours'];
            $when = $age === null ? '' : ($age < 1 ? ' (just now)' : " (read {$age}h ago)");

            if ($status['state'] === 'ok') {
                return $this->check('SMS gateway', true, "Arkesel key set, sender ".config('services.sms.sender_id', 'TECHENGY').", {$balance} credits left{$when}");
            }

            // Low or critical: this is the moment to top up, before importer
            // updates start failing. Raising it now is the whole point.
            return $this->check(
                'SMS gateway',
                false,
                "Only {$balance} message credits left{$when} — below the {$status['warning_at']} warning line. "
                    .'Top up at sms.arkesel.com so customer updates keep sending.',
            );
        } catch (Throwable $e) {
            return $this->check('SMS gateway', false, $e->getMessage());
        }
    }

    /**
     * Companies whose prepaid credit is spent or about to be.
     *
     * A company that has never prepaid is not reported: it is on the pilot or
     * statement path and has no credit to run out of. Only a company that is
     * actually running dry — and every day it stays dry makes the warning
     * harder to act on — is worth interrupting the owner for.
     */
    private function usageCreditCheck(): array
    {
        try {
            $billing = app(UsageBillingService::class);
            $flagged = [];

            foreach (Company::query()->where('status', 'active')->orderBy('name')->get() as $company) {
                $health = $billing->creditHealth($company);
                if (in_array($health['state'], ['low', 'exhausted'], true)) {
                    $flagged[] = $company->name.' — '.$health['state']
                        .' ('.$health['currency'].' '.number_format($health['balance'], 2).' left, month tracking '
                        .number_format($health['projected_month'], 2).')';
                }
            }

            return $this->check(
                'Company credit',
                $flagged === [],
                $flagged === []
                    ? 'No prepaid company is running low'
                    : count($flagged).' company/companies need a top-up: '.implode('; ', array_slice($flagged, 0, 3)),
            );
        } catch (Throwable $e) {
            return $this->check('Company credit', false, $e->getMessage());
        }
    }

    private function paystackCheck(): array
    {
        try {
            $configured = app(PaystackService::class)->configured();
            return $this->check(
                'Paystack',
                true,
                $configured ? 'Configured ('.app(PaystackService::class)->mode().')' : 'Not configured — online payments disabled'
            );
        } catch (Throwable $e) {
            return $this->check('Paystack', true, 'Check failed: '.$e->getMessage());
        }
    }

    private function backupCheck(string $path): array
    {
        try {
            if (! is_dir($path)) {
                throw new RuntimeException('Backup folder is missing');
            }

            $latest = null;
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->isFile() && preg_match('/\.(?:sql|gz|zip|tar|tgz)$/i', $file->getFilename())) {
                    $latest = max($latest ?? 0, $file->getMTime());
                }
            }
            if (! $latest) {
                throw new RuntimeException('No backup archive found');
            }

            $ageHours = (now()->timestamp - $latest) / 3600;
            $maximum = (int) config('monitoring.backup_max_age_hours', 36);
            $ok = $ageHours <= $maximum;

            return $this->check('Database/site backup', $ok, 'Newest archive is '.(int) floor($ageHours).' hour(s) old');
        } catch (Throwable $exception) {
            return $this->check('Database/site backup', false, $exception->getMessage());
        }
    }

    private function salesSlaCheck(): array
    {
        try {
            $hours = max(1, (int) config('monitoring.sales_sla_hours', 2));
            $stale = \App\Models\SalesEnquiry::query()
                ->where('status', 'new')
                ->whereNull('contacted_at')
                ->whereNull('closed_at')
                ->where('created_at', '<', now()->subHours($hours))
                ->count();

            return $this->check(
                'Sales enquiry first reply',
                $stale === 0,
                $stale === 0
                    ? 'No new enquiry has waited longer than '.$hours.' hour(s).'
                    : $stale.' new enquiry/ies has/have had no first reply for over '.$hours.' hour(s).'
            );
        } catch (Throwable $exception) {
            return $this->check('Sales enquiry first reply', false, $exception->getMessage());
        }
    }

    private function certificateCheck(string $label, string $host): array
    {
        try {
            $context = stream_context_create(['ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
                'SNI_enabled' => true,
            ]]);
            $socket = @stream_socket_client("ssl://{$host}:443", $errorNumber, $errorMessage, 10, STREAM_CLIENT_CONNECT, $context);
            if (! $socket) {
                throw new RuntimeException($errorMessage ?: 'TLS connection failed');
            }
            $parameters = stream_context_get_params($socket);
            fclose($socket);
            $parsed = openssl_x509_parse($parameters['options']['ssl']['peer_certificate'] ?? null);
            $expires = (int) ($parsed['validTo_time_t'] ?? 0);
            if (! $expires) {
                throw new RuntimeException('Certificate expiry could not be read');
            }

            $days = (int) floor(($expires - now()->timestamp) / 86400);
            $ok = $days > (int) config('monitoring.certificate_warning_days', 21);

            return $this->check($label.' certificate', $ok, "Expires in {$days} day(s)");
        } catch (Throwable) {
            return $this->check($label.' certificate', false, 'Certificate check failed');
        }
    }

    private function alertIsDue(MonitorSetting $settings): bool
    {
        $last = SystemMonitorRun::query()
            ->whereNotNull('alert_sent_at')
            ->latest('alert_sent_at')
            ->first();

        return ! $last || $last->alert_sent_at->lt(now()->subMinutes($settings->alert_cooldown_minutes));
    }

    private function sendAlert(SystemMonitorRun $run, MonitorSetting $settings): void
    {
        $failures = collect($run->checks)->where('ok', false);
        $body = "Spanhaul automated monitoring needs attention.\n\n"
            .$failures->map(fn ($check) => '- '.$check['label'].': '.$check['detail'])->implode("\n")
            ."\n\nOpen the owner monitoring page for the complete result.";

        try {
            if (in_array(config('mail.default'), ['log', 'array'], true)) {
                throw new RuntimeException('Configure a real mail transport before alert emails can leave the server.');
            }
            Mail::raw($body, fn ($message) => $message
                ->to($settings->alert_email)
                ->subject('Spanhaul monitoring needs attention'));
            $run->update(['alert_sent_at' => now(), 'alert_error' => null]);
        } catch (Throwable $exception) {
            $run->update(['alert_error' => $exception->getMessage()]);
        }
    }

    private function check(string $label, bool $ok, string $detail): array
    {
        return ['label' => $label, 'ok' => $ok, 'detail' => $detail];
    }
}
