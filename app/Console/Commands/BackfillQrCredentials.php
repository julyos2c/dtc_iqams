<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\QrCredentialService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillQrCredentials extends Command
{
    protected $signature = 'qr:backfill-credentials';

    protected $description = 'Issue random static QR credentials to attendance users that do not have one';

    public function handle(QrCredentialService $credentials): int
    {
        $count = 0;
        User::where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['student', 'instructor', 'staff'])->where('guard_name', 'web'))
            ->doesntHave('qrCredentials')
            ->chunkById(100, function ($users) use ($credentials, &$count) {
                foreach ($users as $user) {
                    $count += DB::transaction(function () use ($user, $credentials) {
                        $locked = User::query()->lockForUpdate()->find($user->id);
                        if (!$locked || !$locked->isAccountActive() || !$locked->hasAnyRole(['student', 'instructor', 'staff']) || $locked->qrCredentials()->exists()) {
                            return 0;
                        }
                        $credentials->issue($locked);
                        return 1;
                    }, 3);
                }
            });
        $this->info("Issued {$count} QR credential(s).");

        return self::SUCCESS;
    }
}
