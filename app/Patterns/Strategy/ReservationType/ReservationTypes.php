<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ReservationType;

use App\Core\ValidationException;

/** Picks the strategy object for a type code. */
final class ReservationTypes
{
    private const MAP = [
        'MAKEUP'  => MakeUpClass::class,
        'SPECIAL' => SpecialClass::class,
        'DEFENSE' => Defense::class,
        'REVIEW'  => ReviewSession::class,
        'ORG'     => OrgActivity::class,
    ];

    public static function for(string $code): ReservationType
    {
        $class = self::MAP[strtoupper($code)] ?? null;
        if ($class === null) {
            throw new ValidationException(['type' => ['Must be one of: ' . implode(', ', array_keys(self::MAP)) . '.']]);
        }
        return new $class();
    }

    /** [{code,label}] for the booking form. */
    public static function all(): array
    {
        return array_map(static fn ($c) => ['code' => (new $c())->code(), 'label' => (new $c())->label()], array_values(self::MAP));
    }
}
