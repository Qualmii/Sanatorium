<?php

namespace App\Console\Commands;

use App\Jobs\SendRegistrationStatusEmail;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DeleteUnverifiedUsersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:delete-unverified';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete unapproved applications after 3 days and unverified users after 7 days';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $deletedCount = 0;

        User::query()
            ->where(function ($query): void {
                $query
                    ->where(function ($query): void {
                        $query
                            ->where('is_blocked', false)
                            ->whereNull('email_verified_at')
                            ->whereNotNull('unblocked_at')
                            ->where('unblocked_at', '<=', now()->subDays(7));
                    })
                    ->orWhere(function ($query): void {
                        $query
                            ->where('is_blocked', true)
                            ->where('created_at', '<=', now()->subDays(3));
                    });
            })
            ->chunkById(100, function ($users) use (&$deletedCount): void {
                $userIds = $users->modelKeys();

                $deletedCount += DB::transaction(function () use ($userIds): int {
                    $expiredUsers = User::query()
                        ->whereKey($userIds)
                        ->where(function ($query): void {
                            $query
                                ->where(function ($query): void {
                                    $query
                                        ->where('is_blocked', false)
                                        ->whereNull('email_verified_at')
                                        ->whereNotNull('unblocked_at')
                                        ->where('unblocked_at', '<=', now()->subDays(7));
                                })
                                ->orWhere(function ($query): void {
                                    $query
                                        ->where('is_blocked', true)
                                        ->where('created_at', '<=', now()->subDays(3));
                                });
                        })
                        ->lockForUpdate()
                        ->get();

                    if ($expiredUsers->isEmpty()) {
                        return 0;
                    }

                    $expiredIds = $expiredUsers->modelKeys();

                    foreach ($expiredUsers->where('is_blocked', true) as $user) {
                        SendRegistrationStatusEmail::dispatch(
                            $user->email,
                            $user->name,
                            rejected: true,
                        );
                    }

                    DB::table('section_user')
                        ->whereIn('user_id', $expiredIds)
                        ->delete();

                    return User::query()->whereKey($expiredIds)->delete();
                });
            });

        $this->info("Deleted {$deletedCount} unverified users.");

        return Command::SUCCESS;
    }
}
