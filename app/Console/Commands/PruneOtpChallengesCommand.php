<?php

namespace App\Console\Commands;

use App\Services\Otp\OtpService;
use Illuminate\Console\Command;

class PruneOtpChallengesCommand extends Command
{
    protected $signature = 'otp:prune';

    protected $description = 'Delete email OTP challenges that expired more than a day ago';

    public function handle(OtpService $otp): int
    {
        $deleted = $otp->pruneExpired();
        $this->info('Pruned '.$deleted.' OTP challenges.');

        return self::SUCCESS;
    }
}
