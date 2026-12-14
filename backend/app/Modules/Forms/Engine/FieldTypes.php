<?php

declare(strict_types=1);

namespace App\Modules\Forms\Engine;

/** The whitelist of field types (D5-07) and the validation keys each accepts. `port` waits for the ports master data. */
final class FieldTypes
{
    public const TEXT = 'text';

    public const TEXTAREA = 'textarea';

    public const NUMBER = 'number';

    public const DATE = 'date';

    public const BOOLEAN = 'boolean';

    public const SELECT = 'select';

    public const MULTI_SELECT = 'multi_select';

    public const FILE = 'file';

    public const COUNTRY = 'country';

    public const CURRENCY = 'currency';

    public const EMAIL = 'email';

    public const PHONE = 'phone';

    public const ALL = [
        self::TEXT, self::TEXTAREA, self::NUMBER, self::DATE, self::BOOLEAN, self::SELECT,
        self::MULTI_SELECT, self::FILE, self::COUNTRY, self::CURRENCY, self::EMAIL, self::PHONE,
    ];

    /** @var array<string, list<string>> */
    public const RULES = [
        self::TEXT => ['min_length', 'max_length', 'pattern'],
        self::TEXTAREA => ['min_length', 'max_length'],
        self::EMAIL => [],
        self::PHONE => [],
        self::NUMBER => ['min', 'max', 'decimals'],
        self::DATE => ['min', 'max'],
        self::MULTI_SELECT => ['min_items', 'max_items'],
        self::SELECT => [],
        self::BOOLEAN => [],
        self::COUNTRY => [],
        self::CURRENCY => [],
        self::FILE => [],
    ];

    public static function hasOptions(string $type): bool
    {
        return $type === self::SELECT || $type === self::MULTI_SELECT;
    }
}
