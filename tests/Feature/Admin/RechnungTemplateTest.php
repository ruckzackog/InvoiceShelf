<?php

use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomField;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\RecurringInvoice;
use App\Models\User;
use App\Services\EstimateDocument\DocumentRenderer;
use App\Services\PDFDrivers\GotenbergPDFDriver;
use App\Services\PDFService;
use App\Services\Rechnung\PaymentQr;
use App\Services\Rechnung\PaymentRequest;
use App\Space\PdfTemplateUtils;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

const TEST_IBAN = 'AT611904300234573201';

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->company = $user->companies()->first();
    $this->company->update(['name' => 'Ruckzack OG', 'iban' => 'AT61 1904 3002 3457 3201', 'bic' => 'GIBAATWWXXX']);
    CompanySetting::setSettings(['language' => 'de'], $this->company->id);
    $this->withHeaders(['company' => $this->company->id]);
    Sanctum::actingAs($user, ['*']);

    config([
        'pdf.gotenberg_templates' => 'angebot-dokument,rechnung-ruckzack',
        'pdf.connections.gotenberg.host' => 'http://gotenberg:3000',
        'pdf.connections.gotenberg.allowed_private_host' => 'http://gotenberg:3000',
        'pdf.rechnung.sepa_fields' => 'CUSTOM_CUSTOMER_SEPA_IBAN,CUSTOM_CUSTOMER_MANDATS_REFERENZ',
        'pdf.rechnung.sepa_reference_field' => 'CUSTOM_CUSTOMER_MANDATS_REFERENZ',
        'pdf.rechnung.sepa_creditor_id' => 'AT12ZZZ00000012345',
    ]);
});

function euro(): Currency
{
    return Currency::where('code', 'EUR')->firstOrFail();
}

function rechnung(array $attributes = []): Invoice
{
    $customer = Customer::factory()->create(['currency_id' => euro()->id, 'name' => 'Tischlerei Muster']);

    $invoice = Invoice::factory()->create($attributes + [
        'template_name' => 'rechnung-ruckzack',
        'invoice_number' => 'RE26-0042',
        'customer_id' => $customer->id,
        'currency_id' => euro()->id,
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 12000,
        'tax' => 2400,
        'total' => 14400,
        'due_amount' => 14400,
        'paid_status' => Invoice::STATUS_UNPAID,
        'status' => Invoice::STATUS_SENT,
        'notes' => null,
    ]);

    InvoiceItem::factory()->create([
        'invoice_id' => $invoice->id,
        'company_id' => $invoice->company_id,
        'name' => 'Businesscare Starter',
        'description' => "Hosting, Updates und Backups\nMonatlicher Bericht",
        'quantity' => 1,
        'price' => 12000,
        'total' => 12000,
        'discount' => 0,
        'discount_val' => 0,
        'tax' => 0,
    ]);

    return $invoice->fresh();
}

function mandateField(string $slug, string $name): CustomField
{
    return CustomField::factory()->create([
        'name' => $name,
        'label' => $name,
        'slug' => $slug,
        'model_type' => 'Customer',
        'type' => 'Input',
        'company_id' => User::find(1)->companies()->first()->id,
    ]);
}

function giveMandate(Invoice $invoice, string $reference = 'RZ-0007'): void
{
    $field = mandateField('CUSTOM_CUSTOMER_MANDATS_REFERENZ', 'Mandats Referenz');
    $invoice->customer->addCustomFields([['id' => $field->id, 'value' => $reference]]);
}

function renderRechnung(Invoice $invoice): string
{
    // Same data as getPDFData(), rendered as HTML (preview mode).
    request()->merge(['preview' => true]);

    return $invoice->getPDFData()->render();
}

// EPC payload

test('epc payload follows EPC069-12 version 002', function () {
    $payload = PaymentQr::payload('Ruckzack OG', 'at61 1904 3002 3457 3201', 'gibaatwwxxx', 14400, 'RE26-0042');

    expect($payload)->toBe(implode("\n", [
        'BCD', '002', '1', 'SCT', 'GIBAATWWXXX', 'Ruckzack OG', TEST_IBAN, 'EUR144.00', '', '', 'RE26-0042',
    ]));
    expect(strlen($payload))->toBeLessThanOrEqual(331);
});

test('epc payload writes cents exactly', function () {
    expect(PaymentQr::payload('A', TEST_IBAN, null, 5, 'x'))->toContain("\nEUR0.05\n")
        ->and(PaymentQr::payload('A', TEST_IBAN, null, 123456789, 'x'))->toContain("\nEUR1234567.89\n");
});

test('epc payload is refused for bad data', function () {
    expect(PaymentQr::payload('Ruckzack OG', 'AT611904300234573202', null, 100, 'x'))->toBeNull() // checksum
        ->and(PaymentQr::payload('Ruckzack OG', TEST_IBAN, 'NOTABIC', 100, 'x'))->toBeNull()
        ->and(PaymentQr::payload('', TEST_IBAN, null, 100, 'x'))->toBeNull()
        ->and(PaymentQr::payload('Ruckzack OG', TEST_IBAN, null, 0, 'x'))->toBeNull()
        ->and(PaymentQr::payload('Ruckzack OG', TEST_IBAN, null, PaymentQr::MAX_CENTS + 1, 'x'))->toBeNull();
});

test('epc payload keeps name and text on one line and cuts them to the limits', function () {
    $payload = PaymentQr::payload(str_repeat('N', 80)."\nX", TEST_IBAN, null, 100, "RE26-0042\nmore".str_repeat('t', 200));
    $lines = explode("\n", $payload);

    expect($lines)->toHaveCount(11)
        ->and(mb_strlen($lines[5]))->toBe(70)
        ->and(mb_strlen($lines[10]))->toBe(140)
        ->and($lines[10])->toStartWith('RE26-0042 more');
});

test('the qr code is an svg data uri made locally', function () {
    $uri = PaymentQr::svgDataUri(PaymentQr::payload('Ruckzack OG', TEST_IBAN, null, 100, 'RE26-0042'));

    expect($uri)->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr($uri, strlen('data:image/svg+xml;base64,'))))->toContain('<svg');
});

// Which payment block

test('an open invoice asks for a transfer with a qr code', function () {
    $payment = PaymentRequest::for(rechnung());

    expect($payment->mode)->toBe(PaymentRequest::TRANSFER)
        ->and($payment->amountCents)->toBe(14400)
        ->and($payment->iban)->toBe(TEST_IBAN)
        ->and($payment->formattedIban())->toBe('AT61 1904 3002 3457 3201')
        ->and($payment->remittance)->toBe('RE26-0042')
        ->and($payment->payload)->toContain("\nEUR144.00\n")
        ->and($payment->qr)->toStartWith('data:image/svg+xml;base64,');
});

test('a partly paid invoice asks only for the open amount', function () {
    $payment = PaymentRequest::for(rechnung(['paid_status' => Invoice::STATUS_PARTIALLY_PAID, 'due_amount' => 4400]));

    expect($payment->payload)->toContain("\nEUR44.00\n");
});

test('a customer with a sepa mandate gets no qr code', function () {
    $invoice = rechnung();
    giveMandate($invoice);

    $payment = PaymentRequest::for($invoice->fresh());

    expect($payment->mode)->toBe(PaymentRequest::SEPA)
        ->and($payment->qr)->toBeNull()
        ->and($payment->payload)->toBeNull()
        ->and($payment->mandateReference)->toBe('RZ-0007')
        ->and($payment->creditorId)->toBe('AT12ZZZ00000012345');
});

test('a sepa iban alone counts as mandate', function () {
    $invoice = rechnung();
    $field = mandateField('CUSTOM_CUSTOMER_SEPA_IBAN', 'SEPA IBAN');
    $invoice->customer->addCustomFields([['id' => $field->id, 'value' => 'DE89370400440532013000']]);

    $payment = PaymentRequest::for($invoice->fresh());

    expect($payment->mode)->toBe(PaymentRequest::SEPA)
        ->and($payment->mandateReference)->toBeNull();
});

test('an empty mandate field does not count', function () {
    $invoice = rechnung();
    giveMandate($invoice, '  ');

    expect(PaymentRequest::for($invoice->fresh())->mode)->toBe(PaymentRequest::TRANSFER);
});

test('a paid invoice asks for nothing', function () {
    expect(PaymentRequest::for(rechnung(['paid_status' => Invoice::STATUS_PAID, 'due_amount' => 0]))->mode)
        ->toBe(PaymentRequest::PAID);
});

test('no qr code without a valid company iban or outside euro', function () {
    $this->company->update(['iban' => 'AT00 0000']);
    expect(PaymentRequest::for(rechnung())->mode)->toBe(PaymentRequest::NONE);

    $this->company->update(['iban' => TEST_IBAN]);
    $usd = Currency::where('code', 'USD')->firstOrFail();
    $invoice = rechnung(['currency_id' => $usd->id]);
    expect(PaymentRequest::for($invoice)->mode)->toBe(PaymentRequest::NONE);
});

// Template

test('the invoice template lists only itself, not its partials', function () {
    $names = collect(PdfTemplateUtils::getFormattedTemplates('invoice', ''))->pluck('name');

    expect($names)->toContain('rechnung-ruckzack')
        ->and($names)->not->toContain('footer')
        ->and($names)->not->toContain('payment');
});

test('the invoice renders items, totals and the transfer block', function () {
    $html = renderRechnung(rechnung());

    expect($html)->toContain('RE26-0042')
        ->toContain('Businesscare Starter')
        ->toContain('Monatlicher Bericht')
        ->toContain('AT61 1904 3002 3457 3201')
        ->toContain('GIBAATWWXXX')
        ->toContain('data:image/svg+xml;base64,')
        ->not->toContain('SEPA-Lastschrift')
        ->not->toContain('g.page');
});

test('the sepa invoice says we collect and has no bank details to transfer to', function () {
    $invoice = rechnung();
    giveMandate($invoice);

    $html = renderRechnung($invoice->fresh());

    expect($html)->toContain('SEPA-Lastschrift')
        ->toContain('Bitte überweisen Sie den Betrag nicht.')
        ->toContain('RZ-0007')
        ->toContain('AT12ZZZ00000012345')
        ->not->toContain('data:image/svg+xml;base64,')
        ->not->toContain('AT61 1904 3002 3457 3201');
});

test('item text is escaped', function () {
    $invoice = rechnung();
    $invoice->items()->first()->update(['description' => '<script>alert(1)</script>']);

    expect(renderRechnung($invoice->fresh()))->not->toContain('<script>alert(1)</script>')
        ->toContain('&lt;script&gt;');
});

test('the invoice goes to gotenberg with a footer that has page numbers', function () {
    $invoice = rechnung();
    expect(PDFService::driverFor('rechnung-ruckzack'))->toBe('gotenberg')
        ->and(PDFService::driverFor('Rechnung'))->toBe('dompdf');

    // Footer options as getPDFData() passes them to the driver, then the request without sending it.
    $method = new ReflectionMethod(Invoice::class, 'pdfFooterOptions');
    $options = $method->invoke($invoice, 'app.pdf.invoice.rechnung-ruckzack', $invoice->company);
    request()->merge(['preview' => true]);
    $invoice->getPDFData(); // shares invoice data with the views

    $body = (string) (new GotenbergPDFDriver)->buildRequest('app.pdf.invoice.rechnung-ruckzack', $options)->getBody();

    expect($options['footer'])->toBe('app.pdf.invoice.rechnung-ruckzack.footer')
        ->and($body)->toContain('footer.html')
        ->and($body)->toContain('class="pageNumber"')
        ->and($body)->toContain('class="totalPages"')
        ->and($body)->toContain('Rechnung RE26-0042');
});

test('an old dompdf template gets no footer options', function () {
    $invoice = rechnung(['template_name' => 'invoice1']);
    $method = new ReflectionMethod(Invoice::class, 'pdfFooterOptions');

    expect($method->invoke($invoice, 'app.pdf.invoice.invoice1', $invoice->company))->toBe([]);
});

test('dates are day.month.year whatever the company date format is', function () {
    CompanySetting::setSettings(['carbon_date_format' => 'Y/m/d'], $this->company->id);

    $html = renderRechnung(rechnung(['invoice_date' => '2026-12-01', 'due_date' => '2026-12-11']));

    expect($html)->toContain('01.12.2026')
        ->toContain('11.12.2026')
        ->toContain('bis 11.12.2026 auf unser Konto')
        ->not->toContain('2026/12/');
});

test('a tax name that already says zzgl or inkl is printed as it is', function () {
    app()->setLocale('de');
    $label = fn (string $name, bool $included = false, string $type = 'percentage') => DocumentRenderer::taxLabel(
        (object) ['name' => $name, 'percent' => 20, 'calculation_type' => $type],
        $included
    );

    expect($label('zzgl. 20% USt.'))->toBe('zzgl. 20% USt.')
        ->and($label('inkl. USt'))->toBe('inkl. USt 20 %')
        ->and($label('USt'))->toBe('zuzüglich USt 20 %')
        ->and($label('USt', true))->toBe('enthaltene USt 20 %')
        ->and($label('USt 20%'))->toBe('zuzüglich USt 20%')
        ->and($label('Ökoabgabe', false, 'fixed'))->toBe('zuzüglich Ökoabgabe');
});

test('the Alt: marker of retired tax types is not printed', function () {
    app()->setLocale('de');
    $label = fn (string $name) => DocumentRenderer::taxLabel(
        (object) ['name' => $name, 'percent' => 20, 'calculation_type' => 'percentage'],
        false
    );

    expect($label('Alt: zzgl. USt.'))->toBe('zzgl. USt. 20 %')
        ->and($label('Alt: zzgl. 20% USt.'))->toBe('zzgl. 20% USt.')
        ->and($label('Alt: USt'))->toBe('zuzüglich USt 20 %');
});

test('the number in the title has its own span for lining figures', function () {
    expect(renderRechnung(rechnung()))
        ->toContain('<span class="rechnung-title-number">RE26-0042</span>');
});

// Payment method per invoice (decision 0046)

function paymentField(): CustomField
{
    return CustomField::query()->where('slug', 'CUSTOM_INVOICE_ZAHLUNGSART')->first() ?? CustomField::factory()->create([
        'name' => 'Zahlungsart',
        'label' => 'Zahlungsart',
        'slug' => 'CUSTOM_INVOICE_ZAHLUNGSART',
        'model_type' => 'Invoice',
        'type' => 'Dropdown',
        'options' => ['Lastschrift', 'Überweisung'],
        'company_id' => User::find(1)->companies()->first()->id,
    ]);
}

function setPayment(Invoice $invoice, string $value): Invoice
{
    $invoice->addCustomFields([['id' => paymentField()->id, 'value' => $value]]);

    return $invoice->fresh();
}

test('an invoice set to transfer asks for a transfer even with a mandate', function () {
    $invoice = rechnung();
    giveMandate($invoice);
    $invoice = setPayment($invoice, 'Überweisung');

    $payment = PaymentRequest::for($invoice);

    expect(PaymentRequest::paymentMethod($invoice))->toBe(PaymentRequest::METHOD_TRANSFER)
        ->and($payment->mode)->toBe(PaymentRequest::TRANSFER)
        ->and($payment->qr)->toStartWith('data:image/svg+xml;base64,');

    expect(renderRechnung($invoice))->not->toContain('SEPA-Lastschrift')
        ->toContain('AT61 1904 3002 3457 3201');
});

test('an invoice set to direct debit is collected when there is a mandate', function () {
    $invoice = rechnung();
    giveMandate($invoice);

    expect(PaymentRequest::for(setPayment($invoice, 'Lastschrift'))->mode)->toBe(PaymentRequest::SEPA);
});

test('direct debit without a mandate still asks for a transfer', function () {
    $invoice = setPayment(rechnung(), 'Lastschrift');

    expect(PaymentRequest::paymentMethod($invoice))->toBe(PaymentRequest::METHOD_DEBIT)
        ->and(PaymentRequest::for($invoice)->mode)->toBe(PaymentRequest::TRANSFER);
});

test('an empty payment method leaves it to the mandate', function () {
    $invoice = rechnung();
    giveMandate($invoice);
    $invoice = setPayment($invoice, '');

    expect(PaymentRequest::paymentMethod($invoice))->toBeNull()
        ->and(PaymentRequest::for($invoice)->mode)->toBe(PaymentRequest::SEPA);
});

test('the invoice list carries the payment method', function () {
    $transfer = setPayment(rechnung(), 'Überweisung');
    $plain = rechnung(['invoice_number' => 'RE26-0043']);

    $rows = collect($this->getJson('api/v1/invoices?limit=all')->assertOk()->json('data'))->keyBy('id');

    expect($rows[$transfer->id]['payment_method'])->toBe('ueberweisung')
        ->and($rows[$plain->id])->toHaveKey('payment_method')
        ->and($rows[$plain->id]['payment_method'])->toBeNull();
});

test('a series passes the payment method on to its invoices', function () {
    $customer = Customer::factory()->create(['currency_id' => euro()->id]);
    $series = RecurringInvoice::factory()->create([
        'customer_id' => $customer->id,
        'starts_at' => now()->subDay(),
        'limit_by' => 'NONE',
        'status' => 'ACTIVE',
        'template_name' => 'rechnung-ruckzack',
    ]);
    $series->addCustomFields([['id' => paymentField()->id, 'value' => 'Überweisung']]);

    $series->createInvoice();

    $invoice = Invoice::query()->where('recurring_invoice_id', $series->id)->latest('id')->firstOrFail();

    expect(PaymentRequest::paymentMethod($invoice))->toBe(PaymentRequest::METHOD_TRANSFER);
});
