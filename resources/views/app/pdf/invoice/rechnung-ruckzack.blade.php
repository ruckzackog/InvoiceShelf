{{--
    Invoice ("Rechnung") in the look of the offer document (angebot-dokument).

    Rendered by Gotenberg (Chromium) when the template is listed in
    PDF_GOTENBERG_TEMPLATES. Styles: resources/css/angebot-document.css (shared
    with the offer) and resources/css/rechnung-document.css. The page footer
    with page numbers is rechnung-ruckzack/footer.blade.php.

    The payment block asks for a transfer with an EPC QR code, or says that we
    collect by SEPA direct debit (App\Services\Rechnung\PaymentRequest).
--}}
@php($currency = $invoice->customer?->currency)
@php($payment = \App\Services\Rechnung\PaymentRequest::for($invoice))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>@lang('pdf_invoice_label') {{ $invoice->invoice_number }}</title>
    <style>
        html,
        body {
            margin: 0;
            padding: 0;
            background: #fff;
        }

        {!! \App\Services\EstimateDocument\DocumentStyles::css() !!}
        {!! \App\Services\EstimateDocument\DocumentStyles::invoiceCss() !!}
    </style>
</head>
<body>
<div class="angebot-doc rechnung-doc">
    @include('app.pdf.invoice.rechnung-ruckzack.letterhead')
    @include('app.pdf.invoice.rechnung-ruckzack.meta')
    @include('app.pdf.invoice.rechnung-ruckzack.items')
    {{-- Totals and payment move to the next page together. --}}
    <div class="rechnung-close">
        @include('app.pdf.invoice.rechnung-ruckzack.totals')
        @include('app.pdf.invoice.rechnung-ruckzack.payment')
    </div>

    @if ($notes)
        <div class="rechnung-notes">{!! $notes !!}</div>
    @endif
</div>
</body>
</html>
