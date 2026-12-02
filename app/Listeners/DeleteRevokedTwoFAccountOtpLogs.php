<?php

namespace App\Listeners;

use App\Events\TwoFAccountShareRevoked;
use App\Models\OtpLog;

class DeleteRevokedTwoFAccountOtpLogs
{
    /**
     * Handle the event.
     */
    public function handle(TwoFAccountShareRevoked $event) : void
    {
        $recipientIds = $event->recipients
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->values();

        if ($recipientIds->isEmpty()) {
            return;
        }

        OtpLog::query()
            ->where('twofaccount_id', $event->twofaccount->id)
            ->whereIn('requester_id', $recipientIds->all())
            ->delete();
    }
}
