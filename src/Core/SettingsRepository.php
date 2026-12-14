<?php
declare(strict_types=1);

namespace Cvms\Core;

use PDO;

/**
 * Reads typed configuration keys from system_settings with safe defaults (M-22).
 */
final class SettingsRepository
{
    public function __construct(private Database $db)
    {
    }

    public function getString(string $key, string $default): string
    {
        $stmt = $this->db->pdo()->prepare('SELECT setting_value FROM system_settings WHERE setting_key = :key');
        $stmt->execute([':key' => $key]);
        $val = $stmt->fetchColumn();
        return $val === false ? $default : (string) $val;
    }

    public function getInt(string $key, int $default): int
    {
        $raw = $this->getString($key, (string) $default);
        return is_numeric($raw) ? (int) $raw : $default;
    }

    public function getBool(string $key, bool $default): bool
    {
        $raw = $this->getString($key, $default ? 'true' : 'false');
        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    public function getPublicSettings(): array
    {
        $stmt = $this->db->pdo()->query('SELECT setting_key, setting_value FROM system_settings WHERE is_public_safe = TRUE');
        $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        return is_array($rows) ? $rows : [];
    }
}
