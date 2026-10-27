<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

class SendNotificationMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(
        public readonly string $recipientEmail,
        public readonly Mailable $mail,
        public readonly ?int $notificationLogId = null,
    ) {
        // Delivery must remain asynchronous even when the app's default is sync.
        $this->onConnection('database');
        $this->beforeCommit();
    }

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(): void
    {
        $log = $this->notificationLogId === null ? null : NotificationLog::find($this->notificationLogId);

        if ($log?->sent_at !== null) {
            return;
        }

        Mail::to($this->recipientEmail)->send($this->mail);
        $log?->update(['sent_at' => now()]);
    }
}
