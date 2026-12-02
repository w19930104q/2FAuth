<?php

namespace App\Listeners;

use App\Events\TwoFAccountOwnershipTransferred;
use App\Models\TwoFAccountUserFavorite;

class DeletePreviousOwnerTwoFAccountUserFavorites
{
    /**
     * Handle the event.
     */
    public function handle(TwoFAccountOwnershipTransferred $event) : void
    {
        TwoFAccountUserFavorite::query()
            ->where('twofaccount_id', $event->twofaccount->id)
            ->where('user_id', $event->previousOwner->id)
            ->delete();
    }
}
