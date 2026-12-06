<?php

declare(strict_types=1);

namespace App\Patterns\Observer;

/** OBSERVER pattern — something that wants to hear about an event. */
interface Observer
{
    public function update(string $event, array $data): void;
}
