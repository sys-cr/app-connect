<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Connect;

/**
 * The operator's free notice (APP_CONNECT_DISCLAIMER and its English
 * version). The page "Stud.App Verbindung" and the discovery both read it
 * here, so the web and the app always show the same text or none.
 */
final class Disclaimer
{
    /** Longest text the discovery contract allows. */
    public const MAX_LENGTH = 2000;

    private function __construct(
        public readonly string $german,
        public readonly string $english
    ) {
    }

    /**
     * The notice from the settings; null without a usable German text.
     * English falls back to German.
     *
     * @param array<string, mixed> $instance the instance block of the settings
     */
    public static function from(array $instance): ?self
    {
        $german = self::usable($instance['disclaimer'] ?? null);
        if ($german === null) {
            return null;
        }
        return new self($german, self::usable($instance['disclaimerEn'] ?? null) ?? $german);
    }

    /** Whether $text is short enough to be shown. */
    public static function fits(string $text): bool
    {
        return mb_strlen(trim($text)) <= self::MAX_LENGTH;
    }

    /** The text for a language such as "en_GB": English for English, German for every other. */
    public function text(string $language): string
    {
        return str_starts_with(strtolower($language), 'en') ? $this->english : $this->german;
    }

    /** Changes with either text, so the app asks for confirmation again. */
    public function version(): string
    {
        return substr(sha1($this->german . "\0" . $this->english), 0, 12);
    }

    private static function usable(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' && self::fits($value) ? trim($value) : null;
    }
}
