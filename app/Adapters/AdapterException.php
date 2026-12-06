<?php

declare(strict_types=1);

namespace App\Adapters;

use RuntimeException;

/** An outside service could not be reached or refused the request. Callers decide whether that is fatal. */
final class AdapterException extends RuntimeException
{
}
