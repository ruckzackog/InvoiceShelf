@php($render = \App\Services\EstimateDocument\DocumentRenderer::class)
@php($invoiceTaxes = $invoice->tax_per_item === 'YES' ? ($taxes ?? collect()) : $invoice->taxes)
@php($discount = $invoice->discount_per_item !== 'YES' ? $invoice->discount_val : 0)
<table class="doc-costs rechnung-totals">
    <tbody>
        @if ($invoice->discount > 0 && $invoice->discount_per_item !== 'YES')
            <tr>
                <td>@lang('pdf_subtotal')</td>
                <td class="num">{!! $render::money($invoice->sub_total, $currency) !!}</td>
            </tr>
            <tr>
                <td>
                    @lang('pdf_discount_label')
                    @if ($invoice->discount_type === 'percentage') ({{ (float) $invoice->discount }} %) @endif
                </td>
                <td class="num">− {!! $render::money($invoice->discount_val, $currency) !!}</td>
            </tr>
        @endif
        <tr class="doc-subtotal">
            <td>@lang('pdf_angebot_net')</td>
            <td class="num">{!! $render::money($invoice->sub_total - $discount - ($invoice->tax_included ? $invoice->tax : 0), $currency) !!}</td>
        </tr>
        @foreach ($invoiceTaxes as $tax)
            @php($taxName = $tax->name.($tax->calculation_type === 'fixed' ? '' : ' '.(float) $tax->percent.' %'))
            <tr>
                <td>
                    @if ($invoice->tax_included)
                        @lang('pdf_angebot_tax_included', ['tax' => $taxName])
                    @else
                        @lang('pdf_angebot_tax_added', ['tax' => $taxName])
                    @endif
                </td>
                <td class="num">{!! $render::money($tax->amount, $currency) !!}</td>
            </tr>
        @endforeach
        <tr class="doc-total">
            <td>@lang('pdf_angebot_gross')</td>
            <td class="num">{!! $render::money($invoice->total, $currency) !!}</td>
        </tr>
        @if ($invoice->paid_status === \App\Models\Invoice::STATUS_PARTIALLY_PAID)
            <tr>
                <td>@lang('pdf_amount_paid')</td>
                <td class="num">{!! $render::money($invoice->total - $invoice->due_amount, $currency) !!}</td>
            </tr>
            <tr class="rechnung-due">
                <td>@lang('pdf_amount_due')</td>
                <td class="num">{!! $render::money($invoice->due_amount, $currency) !!}</td>
            </tr>
        @endif
    </tbody>
</table>
