<?php

namespace App\Services\Students;

class StudentDataSanitizer
{
    public static function sanitize(array $attributes): array
    {
        if (isset($attributes['university_id']) && is_string($attributes['university_id'])) {
            $attributes['university_id'] = self::universityId($attributes['university_id']);
        }

        foreach (['first_name', 'middle_name', 'last_name'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $attributes[$field] = self::properName($attributes[$field]);
            }
        }

        if (isset($attributes['email']) && is_string($attributes['email'])) {
            $attributes['email'] = self::email($attributes['email']);
        }

        if (array_key_exists('program', $attributes)) {
            $attributes['program'] = self::code($attributes['program'], 'program_pattern');
        }

        if (array_key_exists('section', $attributes)) {
            $attributes['section'] = self::code($attributes['section'], 'section_pattern');
        }

        return $attributes;
    }

    /**
     * Normalize a student ID into its canonical form.
     *
     * Compatibility width, embedded whitespace, control characters, zero width
     * joiners and non-ASCII digits are all folded away, and the leading letter
     * is uppercased, so that " a26 - 02 - １２３４５ " becomes "A26-02-12345".
     * A value that still does not match the format is returned as-is so the
     * validation layer can report a precise message.
     */
    public static function universityId(mixed $value): string
    {
        $id = mb_strtoupper(self::asciiFold((string) $value), 'UTF-8');
        $id = trim((string) preg_replace('/\p{C}+/u', '', $id));
        $id = (string) preg_replace('/\AA\s*/', 'A', $id);
        $id = (string) preg_replace('/[\s\/_.-]+/u', '-', $id);
        if (preg_match('/\AA([0-9]+)-([0-9]+)-([0-9]+)\z/', $id, $parts)) {
            $groups = array_map(static fn ($part) => ltrim($part, '0') ?: '0', array_slice($parts, 1));
            if (strlen($groups[0]) <= 2 && strlen($groups[1]) <= 2 && strlen($groups[2]) <= 5) {
                $id = 'A'.str_pad($groups[0], 2, '0', STR_PAD_LEFT).'-'.str_pad($groups[1], 2, '0', STR_PAD_LEFT).'-'.str_pad($groups[2], 5, '0', STR_PAD_LEFT);
            }
        } elseif (preg_match('/\AA([0-9]{2})-?([0-9]{2})-?([0-9]{5})\z/', $id, $parts)) {
            $id = 'A'.$parts[1].'-'.$parts[2].'-'.$parts[3];
        }
        if (! self::isValidUniversityId($id)) {
            return self::collapseWhitespace((string) $value);
        }

        return $id;
    }

    /**
     * Normalize a sign-in credential that may be either a student ID or an
     * email address. Well-formed values are folded to their canonical form so
     * that " a26-02-12345 " and " Juan@GMail.com " still resolve. Safe ID padding and separators are normalized too.
     * Ambiguous inputs are not guessed: a value carrying any
     * other stray character is left intact so the validation layer can reject
     * it instead of silently reducing it into a real account.
     */
    public static function identifier(mixed $value): string
    {
        $raw = trim(self::collapseWhitespace((string) $value));

        if (str_contains($raw, '@')) {
            return mb_strtolower($raw, 'UTF-8');
        }

        $canonical = self::universityId($raw);

        return self::isValidUniversityId($canonical) ? $canonical : $raw;
    }

    public static function isValidUniversityId(mixed $value): bool
    {
        return is_string($value) && preg_match((string) config('identity.university_id.pattern'), $value) === 1;
    }

    /**
     * Normalize an email address: fold to ASCII and trim outer whitespace. Internal
     * characters remain for validation to reject. Case folding keeps the unique index on
     * users.email reliable regardless of how the address was typed.
     */
    public static function email(mixed $value): string
    {
        $email = self::asciiFold((string) $value);
        $email = trim($email);

        return mb_strtolower($email, 'UTF-8');
    }

    public static function isValidEmail(mixed $value): bool
    {
        if (! is_string($value) || $value === '' || strlen($value) > 254) {
            return false;
        }

        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $local = substr($value, 0, strrpos($value, '@') ?: 0);

        if (strlen($local) > 64) {
            return false;
        }

        return ! str_contains($local, '..') && ! str_starts_with($local, '.') && ! str_ends_with($local, '.');
    }

    private static function properName(mixed $value): ?string
    {
        $name = self::collapseWhitespace(strip_tags((string) $value));
        $name = (string) preg_replace('/\p{C}+/u', '', $name);
        $name = trim(self::collapseWhitespace($name));

        if ($name === '') {
            return null;
        }

        return mb_substr(mb_convert_case(mb_strtolower($name, 'UTF-8'), MB_CASE_TITLE, 'UTF-8'), 0, 255, 'UTF-8');
    }

    private static function code(mixed $value, string $patternKey): string
    {
        $code = self::asciiFold((string) $value);
        $code = mb_strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $code), 'UTF-8');

        if (preg_match((string) config('identity.'.$patternKey), $code) !== 1) {
            return self::collapseWhitespace((string) $value);
        }

        return $code;
    }

    /**
     * Fold the Unicode characters that visually imitate ASCII into real ASCII.
     *
     * Full-width, Arabic-Indic and extended Arabic-Indic digits, full-width
     * letters, and the family of unicode dashes are all mapped to the plain
     * character they impersonate, so "Ａ２６－０２－１２３４５" cannot slip past
     * the digit-only format rules. Only the impersonating ranges are touched;
     * accented letters are left intact for the name formatter.
     */
    private static function asciiFold(string $value): string
    {
        $map = [];

        foreach (self::DIGIT_RANGES as [$start, $offset, $length]) {
            for ($i = 0; $i < $length; $i++) {
                $map[mb_chr($start + $i, 'UTF-8')] = (string) ($i + $offset);
            }
        }

        foreach (self::LETTER_RANGES as [$start, $offset, $length]) {
            for ($i = 0; $i < $length; $i++) {
                $map[mb_chr($start + $i, 'UTF-8')] = mb_chr($offset + $i, 'UTF-8');
            }
        }

        foreach (self::DASHES as $dash) {
            $map[$dash] = '-';
        }

        return strtr($value, $map);
    }

    private const DIGIT_RANGES = [
        [0xFF10, 0, 10],
        [0x0660, 0, 10],
        [0x06F0, 0, 10],
        [0x0966, 0, 10],
    ];

    private const LETTER_RANGES = [
        [0xFF21, 0x41, 26],
        [0xFF41, 0x61, 26],
    ];

    private const DASHES = [
        "\u{FF0D}", "\u{2010}", "\u{2011}", "\u{2012}", "\u{2013}", "\u{2014}", "\u{2015}", "\u{2212}", "\u{00AD}",
    ];

    private static function collapseWhitespace(mixed $value): string
    {
        return (string) preg_replace('/\s+/u', ' ', trim((string) $value));
    }
}
