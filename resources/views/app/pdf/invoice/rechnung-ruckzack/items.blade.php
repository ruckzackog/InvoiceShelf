@php($render = \App\Services\EstimateDocument\DocumentRenderer::class)
@php($perItemDiscount = $invoice->discount_per_item === 'YES')
@php($perItemTax = $invoice->tax_per_item === 'YES')
<table class="rechnung-items">
    <thead>
        <tr>
            <th>@lang('pdf_angebot_service')</th>
            <th class="num">@lang('pdf_rechnung_quantity')</th>
            <th class="num">@lang('pdf_rechnung_unit_price')</th>
            @if ($perItemDiscount)
                <th class="num">@lang('pdf_discount_label')</th>
            @endif
            @if ($perItemTax)
                <th class="num">@lang('pdf_tax_label')</th>
            @endif
            <th class="num">@lang('pdf_angebot_amount')</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($invoice->items as $item)
            <tr>
                <td>
                    <span class="rechnung-item-name">{{ $item->name }}</span>
                    @if ($item->description)
                        <span class="rechnung-item-text">{!! nl2br(e($item->description)) !!}</span>
                    @endif
                </td>
                <td class="num">
                    {{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }}@if ($item->unit_name) {{ $item->unit_name }}@endif
                </td>
                <td class="num">{!! $render::money($item->price, $currency) !!}</td>
                @if ($perItemDiscount)
                    <td class="num">
                        @if ($item->discount_type === 'percentage')
                            {{ (float) $item->discount }} %
                        @else
                            {!! $render::money($item->discount_val, $currency) !!}
                        @endif
                    </td>
                @endif
                @if ($perItemTax)
                    <td class="num">{!! $render::money($item->tax, $currency) !!}</td>
                @endif
                <td class="num">{!! $render::money($item->total, $currency) !!}</td>
            </tr>
        @endforeach
    </tbody>
</table>
