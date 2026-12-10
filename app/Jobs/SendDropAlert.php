<?php

namespace App\Jobs;

use App\Mail\DropAlertMail;
use App\Models\DropAlert;
use App\Models\DropSubscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Emails one drop alert to one subscriber, in the background.
 * One job per person, so a bad address never stops the rest.
 */
class SendDropAlert implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** Seconds to wait before each retry, e.g. if the mail service is briefly down. */
    public array $backoff = [60, 300];

    public function __construct(
        public DropAlert $alert,
        public DropSubscriber $subscriber,
    ) {
    }

    public function handle(): void
    {
        $subscriber = $this->subscriber->fresh();

        // They may have unsubscribed while the alert was waiting to go out.
        if (! $subscriber || ! $subscriber->isActive()) {
            return;
        }

        Mail::to($subscriber->email)->send(new DropAlertMail($this->alert, $subscriber));

        $subscriber->forceFill(['last_alerted_at' => now()])->saveQuietly();
    }
}
