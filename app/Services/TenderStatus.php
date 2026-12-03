<?php
declare(strict_types=1);
namespace App\Services;

final class TenderStatus
{
    /** Use the database date, just like the tender list's deadline filters. */
    public static function expression(string $prefix = ''): string
    {
        $date = "COALESCE(JSON_UNQUOTE(JSON_EXTRACT({$prefix}data,'$.closing_date')),'')";
        return "CASE WHEN {$prefix}status IN ('active','published') AND {$date}<>'' AND {$date}<CURDATE() THEN 'expired' ELSE {$prefix}status END";
    }
}
