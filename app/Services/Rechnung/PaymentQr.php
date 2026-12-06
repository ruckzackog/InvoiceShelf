<?php

namespace App\Services\Rechnung;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * EPC QR code ("GiroCode", in Austria the payment QR of the banking apps):
 * a SEPA credit transfer with beneficiary, IBAN, amount and remittance text,
 * as defined in EPC069-12 (version 002, UTF-8). Built locally, nothing is
 * sent to a QR service.
 */
class PaymentQr
{
    /** Largest amount the standard allows, in cents. */
    public const MAX_CENTS = 99999999999;

    /**
     * The payload, or null when the data cannot make a valid code
     * (invalid IBAN or BIC, no name, amount out of range).
     */
    public static function payload(string $name, string $iban, ?string $bic, int $amountCents, string $remittance): ?string
    {
        $iban = self::normalize($iban);
        $bic = $bic === null ? '' : self::normalize($bic);
        $name = self::clean($name, 70);
        $remittance = self::clean($remittance, 140);

        if ($name === '' || ! self::isValidIban($iban) || ($bic !== '' && ! self::isValidBic($bic))) {
            return null;
        }

        if ($amountCents < 1 || $amountCents > self::MAX_CENTS) {
            return null;
        }

        $amount = 'EUR'.intdiv($amountCents, 100).'.'.str_pad((string) ($amountCents % 100), 2, '0', STR_PAD_LEFT);

        // Service tag, version, UTF-8, SEPA credit transfer, BIC, name, IBAN,
        // amount, purpose (none), structured reference (none), remittance text.
        return implode("\n", ['BCD', '002', '1', 'SCT', $bic, $name, $iban, $amount, '', '', $remittance]);
    }

    /** The QR code as an SVG data URI for an <img>. */
    public static function svgDataUri(string $payload): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            // EPC069-12 asks for error correction level M.
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'outputBase64' => true,
            'svgAddXmlHeader' => false,
            'drawLightModules' => false,
            'connectPaths' => true,
        ]);

        return (new QRCode($options))->render($payload);
    }

    public static function normalize(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', $value));
    }

    public static function isValidIban(string $iban): bool
    {
        $iban = self::normalize($iban);

        if (! preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }

        $digits = '';
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $char) {
            $digits .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }

        $rest = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $rest = (int) (($rest.$chunk) % 97);
        }

        return $rest === 1;
    }

    public static function isValidBic(string $bic): bool
    {
        return (bool) preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', self::normalize($bic));
    }

    /** One line, no control characters, at most $max characters. */
    private static function clean(string $value, int $max): string
    {
        $value = trim(preg_replace('/[\p{Cc}\s]+/u', ' ', $value));

        return mb_substr($value, 0, $max);
    }
}
