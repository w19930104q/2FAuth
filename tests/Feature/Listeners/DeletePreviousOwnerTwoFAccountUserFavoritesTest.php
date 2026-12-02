<?php

namespace Tests\Feature\Listeners;

use App\Events\TwoFAccountOwnershipTransferred;
use App\Facades\TwoFAccounts;
use App\Listeners\DeletePreviousOwnerTwoFAccountUserFavorites;
use App\Models\TwoFAccount;
use App\Models\TwoFAccountUserFavorite;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

/**
 * DeletePreviousOwnerTwoFAccountUserFavoritesTest test class
 */
#[CoversClass(DeletePreviousOwnerTwoFAccountUserFavorites::class)]
class DeletePreviousOwnerTwoFAccountUserFavoritesTest extends FeatureTestCase
{
    #[Test]
    public function test_it_deletes_previous_owner_favorites_on_ownership_transfer()
    {
        $owner = User::factory()->create();
        $newOwner = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create();

        TwoFAccountUserFavorite::create([
            'user_id'        => $owner->id,
            'twofaccount_id' => $twofaccount->id,
        ]);

        TwoFAccounts::transferOwnership($twofaccount, $newOwner);

        $this->assertDatabaseMissing('twofaccount_user_favorites', [
            'user_id'        => $owner->id,
            'twofaccount_id' => $twofaccount->id,
        ]);
    }

    #[Test]
    public function test_it_does_not_delete_new_owner_favorites_on_transfer()
    {
        $owner = User::factory()->create();
        $newOwner = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create();

        TwoFAccountUserFavorite::create([
            'user_id'        => $newOwner->id,
            'twofaccount_id' => $twofaccount->id,
        ]);

        TwoFAccounts::transferOwnership($twofaccount, $newOwner);

        $this->assertDatabaseHas('twofaccount_user_favorites', [
            'user_id'        => $newOwner->id,
            'twofaccount_id' => $twofaccount->id,
        ]);
    }

    #[Test]
    public function test_it_does_not_delete_other_users_favorites_on_transfer()
    {
        $owner = User::factory()->create();
        $newOwner = User::factory()->create();
        $otherUser = User::factory()->create();
        $twofaccount = TwoFAccount::factory()->for($owner)->create();

        TwoFAccountUserFavorite::create([
            'user_id'        => $owner->id,
            'twofaccount_id' => $twofaccount->id,
        ]);
        TwoFAccountUserFavorite::create([
            'user_id'        => $otherUser->id,
            'twofaccount_id' => $twofaccount->id,
        ]);

        TwoFAccounts::transferOwnership($twofaccount, $newOwner);

        $this->assertDatabaseMissing('twofaccount_user_favorites', [
            'user_id'        => $owner->id,
            'twofaccount_id' => $twofaccount->id,
        ]);
        $this->assertDatabaseHas('twofaccount_user_favorites', [
            'user_id'        => $otherUser->id,
            'twofaccount_id' => $twofaccount->id,
        ]);
    }

    #[Test]
    public function test_it_listens_to_TwoFAccountOwnershipTransferred_event()
    {
        Event::fake();

        Event::assertListening(
            TwoFAccountOwnershipTransferred::class,
            DeletePreviousOwnerTwoFAccountUserFavorites::class
        );
    }
}
