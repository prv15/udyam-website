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

    public const MOU_STATUSES = [
        'signed' => 'Signed',
        'pending' => 'Pending',
        'not_signed' => 'Not Signed',
    ];

    public const MOU_PILL_LABELS = [
        'signed' => 'MOU Signed',
        'pending' => 'MOU Pending',
        'not_signed' => 'MOU Not Signed',
    ];

    public const MOU_PENDING_WITH = [
        'udyam_ventures' => 'Udyam Ventures',
        'partner' => 'Partner',
        'both' => 'Both',
        'other' => 'Other',
    ];

    public const RATING_CRITERIA = [
        'cooperation_rating' => 'Business Cooperation',
        'behaviour_rating' => 'Professional Behaviour',
        'payment_rating' => 'Payment Timeliness',
        'documentation_rating' => 'Documentation & Compliance',
        'relationship_rating' => 'Overall Relationship',
    ];

    public const DEFAULT_DOCUMENT_FOLDERS = [
        ['slug' => 'registration', 'name' => 'Registration Documents', 'sort_order' => 10],
        ['slug' => 'gst', 'name' => 'GST Documents', 'sort_order' => 20],
        ['slug' => 'financial', 'name' => 'Financial Documents', 'sort_order' => 30],
        ['slug' => 'legal', 'name' => 'Legal Documents', 'sort_order' => 40],
        ['slug' => 'agreements', 'name' => 'Agreements', 'sort_order' => 50],
        ['slug' => 'mou', 'name' => 'MOU', 'sort_order' => 60],
        ['slug' => 'other', 'name' => 'Other Documents', 'sort_order' => 70],
    ];

    public static function normalizeMouStatus(?string $status): string
    {
        $raw = strtolower(trim((string) $status));
        $raw = str_replace([' ', '-'], '_', $raw);
        if ($raw === 'mou_signed' || $raw === 'signed') {
            return 'signed';
        }
        if ($raw === 'mou_pending' || $raw === 'pending') {
            return 'pending';
        }

        return 'not_signed';
    }

    public static function mouStatusLabel(?string $status): string
    {
        return self::MOU_STATUSES[self::normalizeMouStatus($status)] ?? 'Not Signed';
    }

    public static function mouPillLabel(?string $status): string
    {
        return self::MOU_PILL_LABELS[self::normalizeMouStatus($status)] ?? 'MOU Not Signed';
    }

    public static function normalizePendingWith(?string $value): string
    {
        $raw = strtolower(trim((string) $value));
        $raw = str_replace([' ', '-'], '_', $raw);

        return array_key_exists($raw, self::MOU_PENDING_WITH) ? $raw : '';
    }

    public static function mouPendingWithLabel(?string $value): string
    {
        $key = self::normalizePendingWith($value);

        return $key !== '' ? (self::MOU_PENDING_WITH[$key] ?? '') : '';
    }

    public static function normalizeRegistrationYear(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $clean = trim((string) $value);
        if (preg_match('/^\d{4}$/', $clean) !== 1) {
            return null;
        }
        $year = (int) $clean;
        $maxYear = (int) date('Y');
        if ($year < 1800 || $year > $maxYear) {
            return null;
        }

        return $year;
    }

    public static function folderSlugForLegacyCategory(?string $category, ?string $docType = null): string
    {
        $combined = strtolower(trim((string) $category . ' ' . (string) $docType));
        if ($combined === '') {
            return 'other';
        }
        if (str_contains($combined, 'mou')) {
            return 'mou';
        }
        if (str_contains($combined, 'agreement') || str_contains($combined, 'contract')) {
            return 'agreements';
        }
        if (str_contains($combined, 'gst') || str_contains($combined, 'tax') || str_contains($combined, 'tds') || str_contains($combined, 'pan')) {
            return 'gst';
        }
        if (str_contains($combined, 'financ') || str_contains($combined, 'audit') || str_contains($combined, 'balance') || str_contains($combined, 'turnover') || str_contains($combined, 'bank') || str_contains($combined, 'invoice')) {
            return 'financial';
        }
        if (str_contains($combined, 'regist') || str_contains($combined, 'incorp') || str_contains($combined, 'kyc') || str_contains($combined, 'certificate') || str_contains($combined, 'msme') || str_contains($combined, 'udyam')) {
            return 'registration';
        }
        if (str_contains($combined, 'legal') || str_contains($combined, 'compliance') || str_contains($combined, 'license') || str_contains($combined, 'trust') || str_contains($combined, 'society')) {
            return 'legal';
        }

        return 'other';
    }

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
