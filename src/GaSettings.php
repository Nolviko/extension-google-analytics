<?php

declare(strict_types=1);

namespace NolvikoExt\GoogleAnalytics;

use RuntimeException;
use Throwable;

/**
 * The Google Analytics settings (2026-11-26) in one JSON file in the extension's private storage directory: the
 * Content-Security-Policy hosts are added while the extension registers, before the database is connected. Every
 * value is cleaned on load and on save; a damaged file falls back to "off".
 */
final class GaSettings
{
    public const DEFAULTS = [
        'measurement_id' => '',
        'exclude_admins' => true,
        'exclude_members' => false,
        'consent_mode' => false,
        'member_property' => true,
        'signals' => false,
        'debug' => false,
        'respect_dnt' => true,
    ];

    private const FILE = '/settings.json';

    /** @var array{measurement_id: string, exclude_admins: bool, exclude_members: bool, consent_mode: bool,
     *     member_property: bool, signals: bool, debug: bool} */
    public array $data;

    private function __construct(private readonly string $directory, array $data)
    {
        $this->data = self::clean($data);
    }

    public static function load(string $directory): self
    {
        try {
            $raw = is_file($directory . self::FILE) ? file_get_contents($directory . self::FILE) : false;
            $data = is_string($raw) ? json_decode($raw, true, 4) : [];
        } catch (Throwable) {
            $data = [];
        }

        return new self($directory, is_array($data) ? $data : []);
    }

    public static function validId(string $id): bool
    {
        return preg_match('/^G-[A-Z0-9]{4,16}$/D', $id) === 1;
    }

    public function active(): bool
    {
        return self::validId($this->data['measurement_id']);
    }

    /** Writes atomically (temporary file and rename), so a request never reads half a file. */
    public function save(array $data): void
    {
        $this->data = self::clean($data);
        $temporary = $this->directory . '/.settings-' . bin2hex(random_bytes(6)) . '.json';
        $json = json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $written = file_put_contents($temporary, $json . "\n", LOCK_EX) !== false;
        if (!$written || !rename($temporary, $this->directory . self::FILE)) {
            @unlink($temporary);
            throw new RuntimeException('nolviko_google_analytics_unwritable');
        }
    }

    private static function clean(array $data): array
    {
        $clean = self::DEFAULTS;
        $id = strtoupper(trim(is_string($data['measurement_id'] ?? null) ? $data['measurement_id'] : ''));
        $clean['measurement_id'] = self::validId($id) ? $id : '';
        foreach (array_keys(self::DEFAULTS) as $key) {
            if ($key !== 'measurement_id' && is_bool($data[$key] ?? null)) {
                $clean[$key] = $data[$key];
            }
        }

        return $clean;
    }
}
