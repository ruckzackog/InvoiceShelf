<?php

namespace App\Services\Rechnung;

use Carbon\Carbon;

/**
 * Dates on the invoice template rechnung-ruckzack: always day.month.year
 * (01.12.2026), whatever the company date format in the settings is.
 */
class InvoiceDate
{
    public const FORMAT = 'd.m.Y';

    public static function format(mixed $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        return Carbon::parse($date)->format(self::FORMAT);
    }
}
