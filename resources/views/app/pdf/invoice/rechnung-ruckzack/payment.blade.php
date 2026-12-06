@php($render = \App\Services\EstimateDocument\DocumentRenderer::class)
@php($amount = $render::money($payment->amountCents, $currency))
@if ($payment->mode === \App\Services\Rechnung\PaymentRequest::TRANSFER)
    <div class="rechnung-payment">
        <div class="rechnung-payment-text">
            <p class="doc-label">@lang('pdf_rechnung_pay_title')</p>
            <p>
                @if ($invoice->due_date)
                    {!! __('pdf_rechnung_pay_transfer', ['amount' => $amount, 'date' => e(\App\Services\Rechnung\InvoiceDate::format($invoice->due_date))]) !!}
                @else
                    {!! __('pdf_rechnung_pay_transfer_now', ['amount' => $amount]) !!}
                @endif
            </p>
            <table class="rechnung-bank">
                <tr><td>@lang('pdf_rechnung_beneficiary')</td><td>{{ $payment->beneficiary }}</td></tr>
                <tr><td>IBAN</td><td>{{ $payment->formattedIban() }}</td></tr>
                @if ($payment->bic)
                    <tr><td>BIC</td><td>{{ $payment->bic }}</td></tr>
                @endif
                <tr><td>@lang('pdf_rechnung_reference')</td><td>{{ $payment->remittance }}</td></tr>
            </table>
        </div>
        @if ($payment->qr)
            <div class="rechnung-qr">
                <img src="{{ $payment->qr }}" alt="@lang('pdf_rechnung_qr_alt')">
                <p>@lang('pdf_rechnung_qr_hint')</p>
            </div>
        @endif
    </div>
@elseif ($payment->mode === \App\Services\Rechnung\PaymentRequest::SEPA)
    <div class="rechnung-payment">
        <div class="rechnung-payment-text">
            <p class="doc-label">@lang('pdf_rechnung_pay_title')</p>
            <p>{!! __('pdf_rechnung_sepa', ['amount' => $amount]) !!}</p>
            @if ($payment->mandateReference || $payment->creditorId)
                <table class="rechnung-bank">
                    @if ($payment->mandateReference)
                        <tr><td>@lang('pdf_rechnung_mandate')</td><td>{{ $payment->mandateReference }}</td></tr>
                    @endif
                    @if ($payment->creditorId)
                        <tr><td>@lang('pdf_rechnung_creditor_id')</td><td>{{ $payment->creditorId }}</td></tr>
                    @endif
                </table>
            @endif
        </div>
    </div>
@elseif ($payment->mode === \App\Services\Rechnung\PaymentRequest::PAID)
    <div class="rechnung-payment">
        <div class="rechnung-payment-text">
            <p class="doc-label">@lang('pdf_rechnung_pay_title')</p>
            <p>@lang('pdf_rechnung_paid')</p>
        </div>
    </div>
@endif
