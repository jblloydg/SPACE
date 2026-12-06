<?php

declare(strict_types=1);

namespace App\Patterns\Observer;

/**
 * Marker for observers that talk to an outside service (email, calendar). Their
 * failures are logged, never shown to the user: a Brevo or Google outage must not
 * stop someone from booking a room (CLAUDE.md §8).
 */
interface BestEffort
{
}
