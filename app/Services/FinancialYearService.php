<?php

declare(strict_types=1);

namespace App\Services;

final class FinancialYearService
{
    public const EN_DASH = "\u{2013}";

    public static function currentStartYear(?\DateTimeInterface $date = null): int
    {
        $now = $date ?? new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kolkata'));
        $year = (int) $now->format('Y');
        $month = (int) $now->format('n');

        return $month >= 4 ? $year : ($year - 1);
    }

    public static function formatLabel(int $startYear): string
    {
        $endTwoDigits = str_pad((string) (($startYear + 1) % 100), 2, '0', STR_PAD_LEFT);

        return $startYear . self::EN_DASH . $endTwoDigits;
    }

    public static function current(?\DateTimeInterface $date = null): string
    {
        return self::formatLabel(self::currentStartYear($date));
    }

    public static function previous(?\DateTimeInterface $date = null): string
    {
        return self::formatLabel(self::currentStartYear($date) - 1);
    }

    public static function previousFieldLabel(?\DateTimeInterface $date = null): string
    {
        return 'Annual Turnover (Previous Financial Year ' . self::previous($date) . ')';
    }

    public static function startYear(?string $financialYear): ?int
    {
        $value = trim((string) $financialYear);
        if ($value === '') {
            return null;
        }
        $value = str_replace(["\u{2013}", "\u{2014}", '-', ' '], '-', $value);
        if (preg_match('/^(\d{4})(?:-(\d{2,4}))?$/', $value, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    public static function normalize(?string $financialYear): ?string
    {
        $start = self::startYear($financialYear);
        if ($start === null || $start < 1900 || $start > 2199) {
            return null;
        }

        return self::formatLabel($start);
    }

    /**
     * @return list<string>
     */
    public static function recentYears(int $count = 6, ?\DateTimeInterface $date = null): array
    {
        $currentStart = self::currentStartYear($date);
        $years = [];
        for ($i = 0; $i < max(1, $count); $i++) {
            $years[] = self::formatLabel($currentStart - $i);
        }

        return $years;
    }

    public static function parseAmount(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            $num = (float) $value;

            return $num >= 0 ? round($num, 2) : null;
        }
        $clean = trim((string) $value);
        if ($clean === '') {
            return null;
        }
        $clean = str_replace(['₹', 'INR', 'Rs.', 'Rs', ',', ' '], '', $clean);
        if (!is_numeric($clean)) {
            return null;
        }
        $num = (float) $clean;

        return $num >= 0 ? round($num, 2) : null;
    }

    public static function formatInr(mixed $amount, bool $withSymbol = true): string
    {
        $value = self::parseAmount($amount);
        if ($value === null) {
            return '—';
        }

        $isWhole = abs($value - round($value)) < 0.005;
        $integerPart = (string) (int) floor($value + 0.0001);
        $decimalPart = $isWhole ? '' : substr(number_format($value, 2, '.', ''), -3);

        $len = strlen($integerPart);
        if ($len > 3) {
            $lastThree = substr($integerPart, -3);
            $rest = substr($integerPart, 0, $len - 3);
            $restFormatted = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;
            $formatted = $restFormatted . ',' . $lastThree;
        } else {
            $formatted = $integerPart;
        }

        return ($withSymbol ? '₹' : '') . $formatted . $decimalPart;
    }

    public static function bucketForAmount(?float $amount): string
    {
        if ($amount === null || $amount < 0) {
            return 'not_disclosed';
        }
        if ($amount < 2500000) {
            return 'under_25_lakh';
        }
        if ($amount < 10000000) {
            return '25_lakh_1_crore';
        }
        if ($amount < 50000000) {
            return '1_5_crore';
        }
        if ($amount < 250000000) {
            return '5_25_crore';
        }
        if ($amount < 1000000000) {
            return '25_100_crore';
        }

        return 'above_100_crore';
    }

    /**
     * @return array{min:?float,max:?float}|null
     */
    public static function rangeForBucket(string $bucket): ?array
    {
        return match (trim($bucket)) {
            'under_25_lakh' => ['min' => 0.0, 'max' => 2499999.99],
            '25_lakh_1_crore' => ['min' => 2500000.0, 'max' => 9999999.99],
            '1_5_crore' => ['min' => 10000000.0, 'max' => 49999999.99],
            '5_25_crore' => ['min' => 50000000.0, 'max' => 249999999.99],
            '25_100_crore' => ['min' => 250000000.0, 'max' => 999999999.99],
            'above_100_crore' => ['min' => 1000000000.0, 'max' => null],
            default => null,
        };
    }
}
