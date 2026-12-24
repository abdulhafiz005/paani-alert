<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * Pakistani mobile number in normalized international form, e.g. +923001234567.
     */
    public const string PAKISTANI_MOBILE_REGEX = '/^\+923\d{9}$/';

    /**
     * Normalize common local spellings (0300-1234567, 0092 300 1234567, 923001234567) to +923001234567.
     */
    public static function normalize(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $digits = preg_replace('/[\s\-().]/', '', trim($value)) ?? '';

        if (str_starts_with($digits, '0092')) {
            return '+92'.substr($digits, 4);
        }

        if (str_starts_with($digits, '92') && strlen($digits) === 12) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '03') && strlen($digits) === 11) {
            return '+92'.substr($digits, 1);
        }

        return $digits;
    }
}
