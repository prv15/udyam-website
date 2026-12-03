<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Shared partner organization classification options and normalization helpers.
 */
final class PartnerOptions
{
    public const COMPANY_TYPES = [
        'government' => 'Government',
        'ngo' => 'NGO',
        'semi_government' => 'Semi Government',
        'trust' => 'Trust',
        'private' => 'Private',
        'other' => 'Other',
    ];

    public static function companyTypes(): array
    {
        return self::COMPANY_TYPES;
    }

    public static function isValidCompanyType(string $value): bool
    {
        return array_key_exists($value, self::COMPANY_TYPES);
    }

    public static function normalizeCompanyType(?string $value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }

        if (stripos($raw, 'other:') === 0) {
            return 'other';
        }

        $key = strtolower(str_replace([' ', '-'], '_', $raw));
        if (array_key_exists($key, self::COMPANY_TYPES)) {
            return $key;
        }

        foreach (self::COMPANY_TYPES as $slug => $label) {
            if (strcasecmp($raw, $label) === 0) {
                return $slug;
            }
        }

        return 'other';
    }

    /**
     * Splits a stored value (such as customer_profiles.business_type) into dropdown key + optional custom label.
     *
     * @return array{company_type: string, company_type_other: string}
     */
    public static function extractCompanyType(?string $value, ?string $other = null): array
    {
        $raw = trim((string) $value);
        $explicitOther = trim((string) $other);
        if ($raw === '') {
            return ['company_type' => '', 'company_type_other' => $explicitOther];
        }

        if (stripos($raw, 'other:') === 0) {
            $parsedOther = trim(substr($raw, 6));
            return [
                'company_type' => 'other',
                'company_type_other' => $explicitOther !== '' ? $explicitOther : $parsedOther,
            ];
        }

        $key = strtolower(str_replace([' ', '-'], '_', $raw));
        if (array_key_exists($key, self::COMPANY_TYPES)) {
            return [
                'company_type' => $key,
                'company_type_other' => $key === 'other' ? $explicitOther : '',
            ];
        }

        return [
            'company_type' => 'other',
            'company_type_other' => $explicitOther !== '' ? $explicitOther : $raw,
        ];
    }

    public static function formatStorageValue(?string $type, ?string $other = null): string
    {
        $normalized = self::normalizeCompanyType($type);
        if ($normalized === '') {
            return '';
        }

        $otherText = trim((string) $other);
        if ($normalized === 'other' && $otherText !== '') {
            return substr('other: ' . $otherText, 0, 100);
        }

        return $normalized;
    }

    public static function companyTypeLabel(?string $type, ?string $other = null): string
    {
        $extracted = self::extractCompanyType($type, $other);
        if ($extracted['company_type'] === '') {
            return '';
        }

        $base = self::COMPANY_TYPES[$extracted['company_type']] ?? ucfirst($extracted['company_type']);
        if ($extracted['company_type'] === 'other' && $extracted['company_type_other'] !== '') {
            return $base . ' (' . $extracted['company_type_other'] . ')';
        }

        return $base;
    }
}
