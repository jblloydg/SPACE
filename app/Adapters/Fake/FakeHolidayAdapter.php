<?php

declare(strict_types=1);

namespace App\Adapters\Fake;

use App\Adapters\Contracts\HolidayAdapter;
use App\Adapters\FakeLog;
use DateTimeImmutable;

/** Philippine regular holidays with fixed or rule-based dates (no Eid'l Fitr/Adha — admins add those, like with Nager.Date). */
final class FakeHolidayAdapter implements HolidayAdapter
{
    public function holidays(int $year): array
    {
        $heroes = new DateTimeImmutable("last monday of august $year");
        $list = [
            ["$year-01-01", "New Year's Day"],
            ["$year-04-09", 'Day of Valor'],
            ["$year-05-01", 'Labour Day'],
            ["$year-06-12", 'Independence Day'],
            [$heroes->format('Y-m-d'), 'National Heroes Day'],
            ["$year-11-30", 'Bonifacio Day'],
            ["$year-12-08", 'Feast of the Immaculate Conception'],
            ["$year-12-25", 'Christmas Day'],
            ["$year-12-30", 'Rizal Day'],
        ];
        FakeLog::write('holidays', "LIST $year (" . count($list) . ' holidays)');
        return array_map(static fn ($h) => ['date' => $h[0], 'name' => $h[1]], $list);
    }
}
