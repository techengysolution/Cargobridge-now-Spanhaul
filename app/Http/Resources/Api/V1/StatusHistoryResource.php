<?php

namespace App\Http\Resources\Api\V1;

use App\Models\StatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One status-history entry for a customer system.
 *
 * The public tracking page already shows a stranger the status, the
 * location, the note and the date — this resource shows exactly those,
 * plus `from` (the status it moved out of, which the page's timeline makes
 * visible anyway). No staff identities: `changed_by` is not part of the
 * API, full stop.
 *
 * @mixin StatusHistory
 */
class StatusHistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'from' => $this->previous_status,
            'to' => $this->new_status,
            'location' => $this->location,
            'note' => $this->note,
            'at' => $this->created_at?->toIso8601String(),
        ];
    }
}
