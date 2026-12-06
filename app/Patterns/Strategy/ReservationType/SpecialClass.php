<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ReservationType;

/** Special class: class-related; room, teacher and section must be free. */
final class SpecialClass extends ClassRelatedType
{
    public function code(): string
    {
        return 'SPECIAL';
    }

    public function label(): string
    {
        return 'Special class';
    }
}
