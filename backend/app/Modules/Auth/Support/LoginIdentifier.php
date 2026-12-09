<?php

declare(strict_types=1);

namespace App\Modules\Auth\Support;

use App\Modules\Auth\Enums\IdentifierType;

/**
 * What a person types to log in: a phone (the default) or an email. Value is normalised once here
 * (emails are trimmed and lower-cased) so every lookup, hash and rate-limit key sees the same string.
 */
final class LoginIdentifier
{
    private function __construct(public readonly IdentifierType $type, public readonly string $value)
    {
    }

    public static function phone(string $phone): self
    {
        return new self(IdentifierType::Phone, $phone);
    }

    public static function email(string $email): self
    {
        return new self(IdentifierType::Email, self::normaliseEmail($email));
    }

    /** @param array<string, mixed> $data validated request data holding exactly one of phone / email */
    public static function fromValidated(array $data): self
    {
        return isset($data['email']) && $data['email'] !== null ? self::email((string) $data['email']) : self::phone((string) $data['phone']);
    }

    public static function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function isEmail(): bool
    {
        return $this->type === IdentifierType::Email;
    }

    /** Bound into the OTP hash so a phone challenge can never validate an email challenge or vice versa. */
    public function binding(): string
    {
        return $this->type->value.':'.$this->value;
    }

    /** "a***@example.com" / "+2499*****111": for logs and audit records only. */
    public function masked(): string
    {
        if (! $this->isEmail()) {
            return Phone::mask($this->value);
        }

        [$local, $domain] = array_pad(explode('@', $this->value, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    /** @return array<string, string> */
    public function auditContext(): array
    {
        return ['identifier_type' => $this->type->value, ($this->isEmail() ? 'email_masked' : 'phone_masked') => $this->masked()];
    }
}
