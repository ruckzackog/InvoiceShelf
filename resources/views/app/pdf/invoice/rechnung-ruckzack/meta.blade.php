@php($period = $invoice->getFormattedString('{CUSTOM_INVOICE_LEISTUNGSZEITRAUM}'))
<div class="doc-meta rechnung-meta">
    <div class="doc-address">
        <p class="doc-label">@lang('pdf_rechnung_to')</p>
        {!! $billing_address ?: '' !!}
    </div>
    <table class="rechnung-details">
        <tr>
            <td>@lang('pdf_invoice_number')</td>
            <td class="num">{{ $invoice->invoice_number }}</td>
        </tr>
        <tr>
            <td>@lang('pdf_invoice_date')</td>
            <td class="num">{{ \App\Services\Rechnung\InvoiceDate::format($invoice->invoice_date) }}</td>
        </tr>
        @if ($invoice->due_date)
            <tr>
                <td>@lang('pdf_invoice_due_date')</td>
                <td class="num">{{ \App\Services\Rechnung\InvoiceDate::format($invoice->due_date) }}</td>
            </tr>
        @endif
        @if ($period)
            <tr>
                <td>@lang('pdf_rechnung_period')</td>
                <td class="num">{{ $period }}</td>
            </tr>
        @endif
    </table>
</div>

<h1 class="rechnung-title">@lang('pdf_invoice_label') <span class="rechnung-title-number">{{ $invoice->invoice_number }}</span></h1>
