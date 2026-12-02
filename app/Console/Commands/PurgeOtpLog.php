<?php

namespace App\Console\Commands;

use App\Models\OtpLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PurgeOtpLog extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    public $signature = '2fauth:purge-otp-log';

    /**
     * The console command description.
     *
     * @var string
     */
    public $description = 'Delete expired OTP generation log entries and orphaned logs from revoked shares or deleted accounts.';

    /**
     * Execute the console command.
     */
    public function handle() : void
    {
        $retentionTime = config('2fauth.config.otpLogRetentionTime');
        $retentionTime = is_numeric($retentionTime) ? (int) $retentionTime : 365;
        $cutoffDate    = now()->subDays($retentionTime);

        $expiredDeleted = OtpLog::where('generated_at', '<', $cutoffDate)
            ->delete();

        $orphanedShareDeleted = OtpLog::query()
            ->whereColumn('requester_id', '!=', 'owner_id')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('twofaccount_shares')
                    ->whereColumn('twofaccount_shares.twofaccount_id', 'otp_logs.twofaccount_id')
                    ->where(function ($q) {
                        $q->where(function ($inner) {
                            $inner->where('twofaccount_shares.scope', 'user')
                                ->whereColumn('twofaccount_shares.shared_with_user_id', 'otp_logs.requester_id');
                        })
                        ->orWhere('twofaccount_shares.scope', 'all_users');
                    });
            })
            ->delete();

        $orphanedAccountDeleted = OtpLog::query()
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('twofaccounts')
                    ->whereColumn('twofaccounts.id', 'otp_logs.twofaccount_id');
            })
            ->delete();

        $totalOrphaned = $orphanedShareDeleted + $orphanedAccountDeleted;

        Log::info('OTP log purged', [
            'expired_deleted'          => $expiredDeleted,
            'orphaned_share_deleted'   => $orphanedShareDeleted,
            'orphaned_account_deleted' => $orphanedAccountDeleted,
            'retention_days'           => $retentionTime,
            'cutoff_date'              => $cutoffDate->toDateTimeString(),
        ]);

        $this->components->info(sprintf(
            'OTP log purged: %d expired + %d orphaned entries deleted.',
            $expiredDeleted,
            $totalOrphaned
        ));
    }
}
