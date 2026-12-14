<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Auth\Contracts\EmailOtpSender;

/** In-memory test double for email delivery: the code is readable by tests only. */
final class FakeEmailOtpSender implements EmailOtpSender
{
    /** @var list<array{email: string, code: string}> */
    public array $sent = [];

    public function send(string $email, string $code): void
    {
        $this->sent[] = ['email' => $email, 'code' => $code];
    }

    public function lastCode(string $email): ?string
    {
        for ($i = count($this->sent) - 1; $i >= 0; $i--) {
            if ($this->sent[$i]['email'] === mb_strtolower($email)) {
                return $this->sent[$i]['code'];
            }
        }

        return null;
    }
}
