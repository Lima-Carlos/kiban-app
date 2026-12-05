<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Static Pix "copy and paste" code (BR Code, the EMV QR standard of the Central Bank of Brazil), made only from the
 * company's own Pix key: no bank account, no paid service. The customer pastes it in the bank app (or reads the QR)
 * and sees the company's name, the city and the amount already filled in.
 *
 * Fields: 00 version, 26 Pix account (GUI, key, optional description), 52 category, 53 currency (986 = real),
 * 54 amount, 58 country, 59 name (25 chars), 60 city (15 chars), 62 reference (txid, 25 chars), 63 CRC16.
 */
class PixPayload
{
    public const KEY_TYPES = ['cpf', 'cnpj', 'phone', 'email', 'random'];

    /**
     * @param  int|null  $cents  null or 0 = the customer types the amount
     */
    public static function make(string $key, string $name, string $city, ?int $cents = null, ?string $txid = null, ?string $description = null): string
    {
        $account = static::field('00', 'br.gov.bcb.pix').static::field('01', $key);
        $description = static::clean((string) $description, 40);

        if ($description !== '') {
            $account .= static::field('02', $description);
        }

        $payload = static::field('00', '01')
            .static::field('26', $account)
            .static::field('52', '0000')
            .static::field('53', '986')
            .($cents !== null && $cents > 0 ? static::field('54', number_format($cents / 100, 2, '.', '')) : '')
            .static::field('58', 'BR')
            .static::field('59', static::clean($name, 25) ?: 'PIX')
            .static::field('60', static::clean($city, 15) ?: 'BRASIL')
            .static::field('62', static::field('05', static::txid($txid)))
            .'6304';

        return $payload.static::crc16($payload);
    }

    /**
     * The key as the Pix network expects it: CPF/CNPJ only digits, phone "+55..." (with the country code), e-mail in
     * lower case, random key as typed (lower case). Null when it does not look like a key of that type.
     */
    public static function normalizeKey(string $type, ?string $key): ?string
    {
        $key = trim((string) $key);
        $digits = (string) preg_replace('/\D/', '', $key);

        return match ($type) {
            'cpf' => strlen($digits) === 11 ? $digits : null,
            'cnpj' => strlen($digits) === 14 ? $digits : null,
            'phone' => strlen($digits) >= 10 ? '+'.(str_starts_with($key, '+') || (strlen($digits) >= 12 && str_starts_with($digits, '55')) ? $digits : '55'.$digits) : null,
            'email' => filter_var($key, FILTER_VALIDATE_EMAIL) ? mb_strtolower($key) : null,
            'random' => preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $key) ? mb_strtolower($key) : null,
            default => null,
        };
    }

    /** CRC16-CCITT (polynomial 0x1021, start 0xFFFF), 4 hex digits in upper case, as the BR Code asks. */
    public static function crc16(string $payload): string
    {
        $crc = 0xFFFF;

        for ($i = 0, $length = strlen($payload); $i < $length; $i++) {
            $crc ^= ord($payload[$i]) << 8;

            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /** The reference shown in the bank statement: letters and numbers only, up to 25; "***" when empty. */
    public static function txid(?string $txid): string
    {
        $clean = substr((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $txid), 0, 25);

        return $clean !== '' ? $clean : '***';
    }

    protected static function field(string $id, string $value): string
    {
        return $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    /** No accents and no characters the bank apps refuse, cut to the size of the field. */
    protected static function clean(string $text, int $max): string
    {
        $ascii = (string) preg_replace('/[^A-Za-z0-9 .,\-\/@]/', '', Str::ascii(trim($text)));

        return trim(substr((string) preg_replace('/\s+/', ' ', $ascii), 0, $max));
    }
}
