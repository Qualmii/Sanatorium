<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\RegistrationStatusMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class SendRegistrationStatusEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public array $backoff = [60, 300, 900];

    public function __construct(
        public string $email,
        public string $name,
        public bool $rejected = false,
    ) {
        $this->onConnection('database')->onQueue('verification-mail');
    }

    public function handle(): void
    {
        Mail::send(
            (new RegistrationStatusMail($this->name, $this->rejected))->to($this->email)
        );
    }
}
