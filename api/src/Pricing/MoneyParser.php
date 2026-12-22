<?php

namespace App\Pricing;

final class MoneyParser
{
    /** «1.299,95 €», «1,299.95», «1299» → céntimos. Null si no parece un precio. */
    public static function toMinor(mixed $value): ?int
    {
        if (\is_int($value) || \is_float($value)) {
            $minor = (int) round($value * 100);

            return self::plausible($minor);
        }
        if (!\is_string($value) || !preg_match('/(?<!\d)(-?)(\d[\d., \t\x{00A0}\x{202F}\']*)/u', $value, $match) || '-' === $match[1]) {
            return null;
        }
        $number = rtrim((string) preg_replace('/[^\d.,]/u', '', $match[2]), '.,');
        // El último separador es decimal salvo que lleve detrás tres cifras exactas (1.299). En 0.500 no hay miles.
        if (preg_match('/^(.*)[.,](\d{1,2}|\d{4,})$/', $number, $parts) || preg_match('/^(0)[.,](\d{3})$/', $number, $parts)) {
            $integer = preg_replace('/\D/', '', $parts[1]);
            $decimals = $parts[2];
        } else {
            $integer = preg_replace('/\D/', '', $number);
            $decimals = '0';
        }
        if ('' === $integer || \strlen((string) $integer) > 9) {
            return null;
        }

        return self::plausible((int) round((float) ($integer.'.'.$decimals) * 100));
    }

    private static function plausible(int $minor): ?int
    {
        return $minor > 0 && $minor <= 100_000_000 ? $minor : null;
    }
}
