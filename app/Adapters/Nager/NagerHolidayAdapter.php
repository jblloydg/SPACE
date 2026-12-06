<?php

declare(strict_types=1);

namespace App\Adapters\Nager;

use App\Adapters\AdapterException;
use App\Adapters\Contracts\HolidayAdapter;
use App\Adapters\Http;
use App\Core\Env;

/**
 * Nager.Date public holidays (GET /PublicHolidays/{year}/{country}). PH data has
 * no Eid'l Fitr/Adha or sudden proclamations — admins add those by hand.
 */
final class NagerHolidayAdapter implements HolidayAdapter
{
    public function holidays(int $year): array
    {
        $base = rtrim((string) Env::get('HOLIDAY_API_BASE', 'https://date.nager.at/api/v3'), '/');
        $country = (string) Env::get('HOLIDAY_COUNTRY', 'PH');
        [$status, $body] = Http::request('GET', "$base/PublicHolidays/$year/$country");
        if ($status !== 200 || !is_array($body)) {
            throw new AdapterException("Nager.Date did not answer ($status): " . Http::errorText($body));
        }
        return array_values(array_map(
            static fn ($h) => ['date' => $h['date'], 'name' => $h['name'] ?: $h['localName']],
            array_filter($body, static fn ($h) => isset($h['date'], $h['name']))
        ));
    }
}
