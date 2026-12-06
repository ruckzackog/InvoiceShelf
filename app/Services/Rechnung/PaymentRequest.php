<?php

namespace App\Services\Rechnung;

use App\Models\Invoice;

/**
 * How an invoice asks to be paid (template rechnung-ruckzack):
 *
 *  - "paid":     nothing left to pay.
 *  - "sepa":     the customer has a SEPA mandate: we collect, no QR code.
 *  - "transfer": bank details and an EPC QR code for the open amount.
 *  - "none":     no usable bank details (or not in euro): no payment block.
 */
class PaymentRequest
{
    public const PAID = 'paid';

    public const SEPA = 'sepa';

    public const TRANSFER = 'transfer';

    public const NONE = 'none';

    /**
     * @param  string|null  $qr  SVG data URI, only for "transfer" when the code could be built
     */
    public function __construct(
        public readonly string $mode,
        public readonly int $amountCents = 0,
        public readonly ?string $iban = null,
        public readonly ?string $bic = null,
        public readonly ?string $beneficiary = null,
        public readonly ?string $remittance = null,
        public readonly ?string $payload = null,
        public readonly ?string $qr = null,
        public readonly ?string $mandateReference = null,
        public readonly ?string $creditorId = null,
    ) {}

    public static function for(Invoice $invoice): self
    {
        $due = (int) $invoice->due_amount;

        if ($invoice->paid_status === Invoice::STATUS_PAID || $due <= 0) {
            return new self(self::PAID);
        }

        if (self::hasMandate($invoice)) {
            $reference = trim((string) $invoice->customer?->getCustomFieldValueBySlug(
                (string) config('pdf.rechnung.sepa_reference_field')
            ));

            return new self(
                self::SEPA,
                amountCents: $due,
                mandateReference: $reference !== '' ? $reference : null,
                creditorId: trim((string) config('pdf.rechnung.sepa_creditor_id')) ?: null,
            );
        }

        $company = $invoice->company;
        $iban = PaymentQr::normalize((string) $company?->iban);
        $bic = PaymentQr::normalize((string) $company?->bic) ?: null;

        if (! PaymentQr::isValidIban($iban) || self::currencyCode($invoice) !== 'EUR') {
            return new self(self::NONE, amountCents: $due);
        }

        $beneficiary = (string) $company->name;
        $remittance = (string) $invoice->invoice_number;
        $payload = PaymentQr::payload($beneficiary, $iban, $bic, $due, $remittance);

        return new self(
            self::TRANSFER,
            amountCents: $due,
            iban: $iban,
            bic: $bic,
            beneficiary: $beneficiary,
            remittance: $remittance,
            payload: $payload,
            qr: $payload !== null ? PaymentQr::svgDataUri($payload) : null,
        );
    }

    /** IBAN in groups of four, as printed on paper. */
    public function formattedIban(): string
    {
        return trim(chunk_split((string) $this->iban, 4, ' '));
    }

    /** A customer with a value in any of the SEPA fields pays by direct debit. */
    public static function hasMandate(Invoice $invoice): bool
    {
        $customer = $invoice->customer;

        if (! $customer) {
            return false;
        }

        $slugs = array_filter(array_map('trim', explode(',', (string) config('pdf.rechnung.sepa_fields'))));

        foreach ($slugs as $slug) {
            if (trim((string) $customer->getCustomFieldValueBySlug($slug)) !== '') {
                return true;
            }
        }

        return false;
    }

    private static function currencyCode(Invoice $invoice): ?string
    {
        return $invoice->currency?->code ?? $invoice->customer?->currency?->code;
    }
}
