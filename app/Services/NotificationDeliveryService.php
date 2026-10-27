<?php

namespace App\Services;

use App\Jobs\SendNotificationMail;
use App\Models\NotificationLog;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;

class NotificationDeliveryService
{
    public function queue(string $email, Mailable $mail, ?array $logAttributes = null): void
    {
        // The log and database job commit together. No SMTP runs in this request.
        DB::transaction(function () use ($email, $mail, $logAttributes): void {
            $log = $logAttributes === null ? null : NotificationLog::create($logAttributes);
            SendNotificationMail::dispatch($email, $mail, $log?->id);
        });
    }
}
