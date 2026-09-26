<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A problem the importer reported.
 *
 * The report is the opening message; `replies()` is the rest of the
 * conversation. The status is deliberately three words rather than a workflow:
 *
 *   open      — the importer is waiting on the office
 *   answered  — the office has replied and is waiting on the importer
 *   closed    — the office has resolved it (resolution_note says how)
 *
 * A customer reply to an `answered` or `closed` report puts it back to `open`,
 * because in both of those states the ball was in the office's court again.
 */
class CustomerProblemReport extends Model
{
    use BelongsToCompany;

    public const OPEN = 'open';

    public const ANSWERED = 'answered';

    public const CLOSED = 'closed';

    protected $fillable = ['company_id', 'customer_id', 'package_id', 'subject', 'message', 'status', 'answered_at', 'resolution_note', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(CustomerProblemReply::class, 'report_id')->orderBy('created_at')->orderBy('id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isClosed(): bool
    {
        return $this->status === self::CLOSED;
    }

    /**
     * One report, in the shape both portals read. Two screens answer the same
     * question — "what was said, and where does it stand" — so the shape lives
     * with the report rather than in either controller.
     *
     * @return array<string, mixed>
     */
    public function toPortalArray(): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'status' => $this->status,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'answered_at' => optional($this->answered_at)->toIso8601String(),
            'resolved_at' => optional($this->resolved_at)->toIso8601String(),
            'resolution_note' => $this->resolution_note,
            'customer' => [
                'id' => $this->customer?->id,
                'name' => $this->customer?->name,
                'code' => $this->customer?->customer_code,
                'phone' => $this->customer?->phone,
            ],
            'company' => $this->customer?->company?->name,
            'package' => $this->package ? [
                'id' => $this->package->id,
                'code' => $this->package->internal_package_id,
                'tracking' => $this->package->courier_tracking_number,
            ] : null,
            'thread' => collect($this->thread())->map(fn (array $entry) => [
                'id' => $entry['id'],
                'from' => $entry['from'],
                'author' => $entry['author'],
                'body' => $entry['body'],
                'at' => optional($entry['at'])->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** Everything said in the thread, opening message first — one shape for both portals. */
    public function thread(): array
    {
        $thread = [[
            'id' => 'report-'.$this->id,
            'from' => CustomerProblemReply::AUTHOR_CUSTOMER,
            'author' => $this->customer?->name,
            'body' => $this->message,
            'at' => $this->created_at,
        ]];

        foreach ($this->replies as $reply) {
            $thread[] = [
                'id' => 'reply-'.$reply->id,
                'from' => $reply->author_type,
                'author' => $reply->fromCustomer() ? $this->customer?->name : ($reply->user?->name ?: 'Office'),
                'body' => $reply->body,
                'at' => $reply->created_at,
            ];
        }

        return $thread;
    }
}
