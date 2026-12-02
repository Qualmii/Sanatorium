<?php

namespace Tests\Feature\Auth;

use App\Jobs\SendRegistrationStatusEmail;
use App\Mail\RegistrationStatusMail;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class UnverifiedUserCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_unverified_users_are_deleted_with_their_section_links(): void
    {
        $expiredUser = User::factory()->unverified()->create([
            'is_blocked' => false,
            'unblocked_at' => now()->subDays(7),
        ]);
        $section = Section::query()->create(['section' => 1]);
        $expiredUser->sections()->attach($section);

        $this->artisan('users:delete-unverified')
            ->expectsOutput('Deleted 1 unverified users.')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('users', ['id' => $expiredUser->id]);
        $this->assertDatabaseMissing('section_user', ['user_id' => $expiredUser->id]);
    }

    public function test_cleanup_preserves_verified_recent_and_unapproved_users(): void
    {
        $verifiedUser = User::factory()->create([
            'is_blocked' => false,
            'unblocked_at' => now()->subDays(8),
        ]);
        $recentUser = User::factory()->unverified()->create([
            'is_blocked' => false,
            'unblocked_at' => now()->subDays(6),
        ]);
        $unapprovedUser = User::factory()->unverified()->create([
            'is_blocked' => true,
            'unblocked_at' => now()->subDays(8),
        ]);

        $this->artisan('users:delete-unverified')
            ->expectsOutput('Deleted 0 unverified users.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['id' => $verifiedUser->id]);
        $this->assertDatabaseHas('users', ['id' => $recentUser->id]);
        $this->assertDatabaseHas('users', ['id' => $unapprovedUser->id]);
    }

    public function test_expired_unapproved_application_is_deleted_and_rejection_email_is_queued(): void
    {
        Queue::fake();
        $user = User::factory()->unverified()->create([
            'first_name' => 'Иван',
            'second_name' => null,
            'last_name' => 'Иванов',
            'email' => 'applicant@example.com',
            'is_blocked' => true,
            'created_at' => now()->subDays(3),
        ]);
        $section = Section::query()->create(['section' => 1]);
        $user->sections()->attach($section);

        $this->artisan('users:delete-unverified')
            ->expectsOutput('Deleted 1 unverified users.')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('section_user', ['user_id' => $user->id]);

        $job = Queue::pushed(SendRegistrationStatusEmail::class)->first();
        $this->assertNotNull($job);
        $this->assertSame('applicant@example.com', $job->email);
        $this->assertSame('Иванов Иван', $job->name);
        $this->assertTrue($job->rejected);

        Mail::fake();
        $job->handle();

        Mail::assertSent(RegistrationStatusMail::class, function (RegistrationStatusMail $mail): bool {
            $content = $mail->render();

            return $mail->rejected
                && $mail->hasTo('applicant@example.com')
                && str_contains($content, 'Согласно Уставу СНТ')
                && str_contains($content, 'Федерального закона № 217')
                && str_contains($content, 'snt_neftyanik@mail.ru')
                && str_contains($content, 'Правление СНТ „Нефтяник“');
        });
    }

    public function test_pending_application_is_not_deleted_before_three_full_days(): void
    {
        $user = User::factory()->unverified()->create([
            'is_blocked' => true,
            'created_at' => now()->subDays(2)->subHours(23),
        ]);

        $this->artisan('users:delete-unverified')
            ->expectsOutput('Deleted 0 unverified users.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }
}
