<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class SalesEnquiry extends Model
{
    use MassPrunable;

    public const STATUSES = ['new', 'contacted', 'qualified', 'won', 'not_a_fit'];

    public const VOLUMES = ['under_100', '100_499', '500_1999', '2000_plus', 'not_sure'];

    protected $fillable = [
        'company_name', 'contact_name', 'work_email', 'phone', 'role',
        'monthly_shipments', 'current_process', 'message', 'status',
        'owner_notes', 'source', 'utm_source', 'utm_medium', 'utm_campaign',
        'utm_content', 'landing_page', 'referrer', 'ip_hash',
        'consent_recorded_at', 'contacted_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'consent_recorded_at' => 'datetime',
            'notification_sent_at' => 'datetime',
            'notification_failed_at' => 'datetime',
            'contacted_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** Sales contact data is removed after two years without activity. */
    public function prunable(): Builder
    {
        return static::where('updated_at', '<', now()->subYears(2));
    }
}
