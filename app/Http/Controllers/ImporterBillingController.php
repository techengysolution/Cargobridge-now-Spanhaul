<?php

namespace App\Http\Controllers;

use App\Models\Consolidation;
use App\Services\ActivityLogger;
use App\Services\CustomerNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ImporterBillingController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly CustomerNotificationService $notifications,
    ) {}

    public function send(Request $request, Consolidation $consolidation): RedirectResponse
    {
        $this->authorizeFinance($request);
        if ($consolidation->status !== 'confirmed' || $consolidation->finalCharge() === null) {
            throw ValidationException::withMessages(['bill' => 'Confirm a final customer charge before sending this bill.']);
        }

        $data = $request->validate([
            'bill_due_at' => ['required', 'date', 'after_or_equal:today'],
        ]);
        $consolidation->update([
            'bill_due_at' => $data['bill_due_at'],
            'bill_sent_at' => now(),
            'bill_sent_by' => $request->user()->id,
        ]);
        /* Fix what this bill passes on to the importer, now, once. From here
           the figures on the paper cannot move: messages sent next week belong
           to the next bill. */
        app(\App\Services\PlatformCostService::class)->snapshotForBill($consolidation);
        $sent = $this->notifications->sendBill($consolidation->fresh(['company', 'customer']));
        $this->activity->record(
            'consolidation.bill_sent',
            $consolidation,
            "Sent bill {$consolidation->reference}; ".number_format((float) $consolidation->outstandingAmount(), 2)." {$consolidation->currency} outstanding.",
            ['due_at' => $data['bill_due_at'], 'notification_count' => $sent],
            companyId: $consolidation->company_id,
        );

        return back()->with('success', $sent > 0
            ? 'Bill sent. It is visible in the importer portal and the automatic update was recorded.'
            : 'Bill published in the importer portal. No external update was sent because the importer has not consented to automatic messages.');
    }

    public function remind(Request $request, Consolidation $consolidation): RedirectResponse
    {
        $this->authorizeFinance($request);
        if ($consolidation->status !== 'confirmed' || $consolidation->bill_sent_at === null) {
            throw ValidationException::withMessages(['bill' => 'Send this bill before sending a payment reminder.']);
        }
        if ((float) $consolidation->outstandingAmount() <= 0) {
            throw ValidationException::withMessages(['bill' => 'This bill is paid in full; no reminder is needed.']);
        }
        if ($consolidation->last_payment_reminder_at?->isToday()) {
            throw ValidationException::withMessages(['bill' => 'A reminder was already sent today. Try again tomorrow if payment is still outstanding.']);
        }

        $sent = $this->notifications->sendBill($consolidation->fresh(['company', 'customer']), true);
        if ($sent > 0) {
            $consolidation->update(['last_payment_reminder_at' => now()]);
        }
        $this->activity->record(
            'consolidation.payment_reminder_sent',
            $consolidation,
            "Sent a payment reminder for {$consolidation->reference}.",
            ['notification_count' => $sent],
            companyId: $consolidation->company_id,
        );

        return back()->with('success', $sent > 0
            ? 'Payment reminder recorded for the importer. It will use WhatsApp automatically once approved live delivery is enabled.'
            : 'No reminder was sent because the importer has not consented to automatic messages. The bill remains visible in their portal.');
    }

    private function authorizeFinance(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['company_admin', 'ghana_operations'], true), 403);
    }
}
