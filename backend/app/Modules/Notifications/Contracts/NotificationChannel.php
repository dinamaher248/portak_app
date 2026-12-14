<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Contracts;

use App\Modules\Notifications\Models\UserNotification;

/**
 * An EXTERNAL delivery channel (SMS, WhatsApp, e-mail). Contract only in Step 04: no provider is chosen (O38) and queued
 * delivery needs a database-context mechanism for workers that does not exist yet. The in-app inbox is the row itself.
 */
interface NotificationChannel
{
    /** Channel key used in config/portak_notifications.php (e.g. "sms"). */
    public function key(): string;

    public function send(UserNotification $notification): void;
}
