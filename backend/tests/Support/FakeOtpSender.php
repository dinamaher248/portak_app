<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Auth\Contracts\OtpSender;

/** In-memory test double: lets tests read the code without it ever being logged or returned by the API. */
final class FakeOtpSender implements OtpSender
{
    /** @var list<array{phone: string, code: string}> */
    public array $sent = [];

    public function send(string $phone, string $code): void
    {
        $this->sent[] = ['phone' => $phone, 'code' => $code];
    }

    public function lastCode(string $phone): ?string
    {
        for ($i = count($this->sent) - 1; $i >= 0; $i--) {
            if ($this->sent[$i]['phone'] === $phone) {
                return $this->sent[$i]['code'];
            }
        }

        return null;
    }
}
