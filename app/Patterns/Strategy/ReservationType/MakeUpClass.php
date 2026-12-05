<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ReservationType;

/** Make-up class: class-related; room, teacher and section must be free. */
final class MakeUpClass extends ClassRelatedType
{
    public function code(): string
    {
        return 'MAKEUP';
    }

    public function label(): string
    {
        return 'Make-up class';
    }
}
