<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Stores and manages HR Attendance, Office Hours, Idle Timeout & Overtime rules
 * inside the existing admin_records settings store so Admin can configure or reset
 * them directly from Settings -> General Settings.
 */
final class AttendanceSettingsService
{
    public const MODULE = 'hr_attendance_settings';
    public const SLUG = 'default';
    public const TIMEZONE = 'Asia/Kolkata';

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /**
     * @return array{
     *   office_start: string,
     *   office_end: string,
     *   timezone: string,
     *   auto_punchout_enabled: bool,
     *   idle_enabled: bool,
     *   idle_value: int,
     *   idle_unit: string,
     *   idle_timeout_seconds: int,
     *   overtime_cutoff_minutes: int
     * }
     */
    public static function defaults(): array
    {
        return [
            'office_start' => '09:00',
            'office_end' => '18:00',
            'timezone' => self::TIMEZONE,
            'auto_punchout_enabled' => true,
            'idle_enabled' => true,
            'idle_value' => 10,
            'idle_unit' => 'minutes',
            'idle_timeout_seconds' => 600,
            'overtime_cutoff_minutes' => 30,
        ];
    }

    public function get(): array
    {
        $defaults = self::defaults();
        try {
            $stmt = $this->db->prepare(
                'SELECT payload FROM admin_records WHERE module = ? AND slug = ? AND deleted_at IS NULL LIMIT 1'
            );
            $stmt->execute([self::MODULE, self::SLUG]);
            $raw = $stmt->fetchColumn();
            if (!is_string($raw) || $raw === '') {
                return $defaults;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return $defaults;
            }
            return $this->normalize(array_merge($defaults, $decoded));
        } catch (Throwable) {
            return $defaults;
        }
    }

    public function save(array $input, int $actorId = 0): array
    {
        $clean = $this->normalize($input);
        $json = json_encode($clean, JSON_UNESCAPED_SLASHES);

        $existingId = $this->db->prepare('SELECT id FROM admin_records WHERE module = ? AND slug = ? LIMIT 1');
        $existingId->execute([self::MODULE, self::SLUG]);
        $id = (int) ($existingId->fetchColumn() ?: 0);

        if ($id > 0) {
            $stmt = $this->db->prepare(
                'UPDATE admin_records SET title = ?, status = ?, payload = ?, deleted_at = NULL, updated_at = NOW() WHERE id = ?'
            );
            $stmt->execute(['HR Attendance & Office Hours Settings', 'active', $json, $id]);
        } else {
            $stmt = $this->db->prepare(
                'INSERT INTO admin_records (module, title, slug, status, payload, created_by) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                self::MODULE,
                'HR Attendance & Office Hours Settings',
                self::SLUG,
                'active',
                $json,
                $actorId > 0 ? $actorId : null,
            ]);
        }

        return $clean;
    }

    public function resetDefaults(int $actorId = 0): array
    {
        return $this->save(self::defaults(), $actorId);
    }

    public function normalize(array $input): array
    {
        $defaults = self::defaults();

        $start = trim((string) ($input['office_start'] ?? $defaults['office_start']));
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start)) {
            $start = $defaults['office_start'];
        }

        $end = trim((string) ($input['office_end'] ?? $defaults['office_end']));
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end)) {
            $end = $defaults['office_end'];
        }

        $unit = strtolower(trim((string) ($input['idle_unit'] ?? $defaults['idle_unit'])));
        if (!in_array($unit, ['minutes', 'seconds'], true)) {
            $unit = 'minutes';
        }

        $value = (int) ($input['idle_value'] ?? $defaults['idle_value']);
        if ($unit === 'seconds') {
            $value = max(10, min(3600, $value));
            $seconds = $value;
        } else {
            $value = max(1, min(240, $value));
            $seconds = $value * 60;
        }

        $cutoff = max(5, min(180, (int) ($input['overtime_cutoff_minutes'] ?? $defaults['overtime_cutoff_minutes'])));

        return [
            'office_start' => $start,
            'office_end' => $end,
            'timezone' => self::TIMEZONE,
            'auto_punchout_enabled' => !empty($input['auto_punchout_enabled']),
            'idle_enabled' => !empty($input['idle_enabled']),
            'idle_value' => $value,
            'idle_unit' => $unit,
            'idle_timeout_seconds' => $seconds,
            'overtime_cutoff_minutes' => $cutoff,
        ];
    }

    public static function nowIst(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE));
    }

    public static function officeEndForDate(string $workDate, array $settings): DateTimeImmutable
    {
        $tz = new DateTimeZone(self::TIMEZONE);
        $end = (string) ($settings['office_end'] ?? '18:00');
        return DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $workDate . ' ' . $end . ':00', $tz)
            ?: new DateTimeImmutable($workDate . ' 18:00:00', $tz);
    }

    public static function overtimeCutoffForDate(string $workDate, array $settings): DateTimeImmutable
    {
        $endDt = self::officeEndForDate($workDate, $settings);
        $cutoffMins = max(5, (int) ($settings['overtime_cutoff_minutes'] ?? 30));
        return $endDt->modify("-{$cutoffMins} minutes");
    }
}
