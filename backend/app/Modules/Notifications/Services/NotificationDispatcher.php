<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Models\UserNotification;
use InvalidArgumentException;

/**
 * Creates in-app notifications (D4-07). Needs an authenticated database context (D4-06): call it from a request
 * handled by an authenticated user. Unknown types and non-scalar parameters are programming errors and throw.
 */
final class NotificationDispatcher
{
    /** @param array<string, scalar|null> $params placeholders for the translated text; never secrets */
    public function notify(int $userId, string $type, array $params = [], ?int $organizationId = null): UserNotification
    {
        // Type keys use underscores only: a dot would be read as a nested translation key.
        if (preg_match('/^[a-z][a-z0-9_]*$/', $type) !== 1 || ! is_array(config('portak_notifications.types.'.$type))) {
            throw new InvalidArgumentException("Notification type [{$type}] is not registered.");
        }

        foreach ($params as $key => $value) {
            if (! is_string($key) || ! (is_scalar($value) || $value === null)) {
                throw new InvalidArgumentException('Notification parameters must be a flat map of scalars.');
            }
        }

        $notification = (new UserNotification)->forceFill([
            'user_id' => $userId,
            'organization_id' => $organizationId,
            'type' => $type,
            'params' => $params === [] ? null : $params,
        ]);
        $notification->save();

        return $notification;
    }
}
