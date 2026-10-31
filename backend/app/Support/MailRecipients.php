<?php

namespace App\Support;

final class MailRecipients
{
    /**
     * @param  string|list<string|int|float>|null  $to
     * @param  string|list<string|int|float>|null  $cc
     * @return array{to: list<string>, cc: list<string>}
     */
    public static function normalize(string|array|null $to, string|array|null $cc = []): array
    {
        $toList = self::uniqueValid(self::toList($to));
        $ccList = self::uniqueValid(self::toList($cc));
        $toLookup = array_fill_keys(array_map('strtolower', $toList), true);
        $ccList = array_values(array_filter(
            $ccList,
            static fn (string $email): bool => ! isset($toLookup[strtolower($email)])
        ));

        return ['to' => $toList, 'cc' => $ccList];
    }

    /**
     * @param  string|list<string|int|float>|null  $value
     * @return list<string>
     */
    private static function toList(string|array|null $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_string($value)) {
            return [$value];
        }

        $out = [];
        foreach ($value as $item) {
            if (is_string($item) || is_numeric($item)) {
                $out[] = (string) $item;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $emails
     * @return list<string>
     */
    private static function uniqueValid(array $emails): array
    {
        $seen = [];
        $out = [];
        foreach ($emails as $raw) {
            $email = trim($raw);
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            $key = strtolower($email);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $out[] = $email;
        }

        return $out;
    }
}
