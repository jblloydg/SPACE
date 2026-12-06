<?php

declare(strict_types=1);

namespace App\Adapters\Contracts;

/** Public holidays of one year. Real: Nager.Date. Returns list<['date' => 'Y-m-d', 'name' => string]>. */
interface HolidayAdapter
{
    public function holidays(int $year): array;
}
