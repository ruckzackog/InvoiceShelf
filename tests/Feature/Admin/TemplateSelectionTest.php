<?php

use App\Models\Estimate;
use App\Models\User;
use App\Space\PdfTemplateUtils;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->withHeaders(['company' => $user->companies()->first()->id]);
    Sanctum::actingAs($user, ['*']);
});

test('picker offers only the selectable templates', function () {
    config(['pdf.selectable_templates' => 'rechnung-ruckzack, angebot-dokument']);

    expect(collect(getJson('api/v1/invoices/templates')->assertOk()->json('invoiceTemplates'))->pluck('name')->all())
        ->toBe(['rechnung-ruckzack'])
        ->and(collect(getJson('api/v1/estimates/templates')->assertOk()->json('estimateTemplates'))->pluck('name')->all())
        ->toBe(['angebot-dokument']);
});

test('without a list the picker offers every template', function () {
    config(['pdf.selectable_templates' => '']);

    expect(collect(getJson('api/v1/invoices/templates')->json('invoiceTemplates'))->pluck('name'))
        ->toContain('invoice1', 'rechnung-ruckzack');
});

test('a list naming no template of a type leaves that picker complete', function () {
    config(['pdf.selectable_templates' => 'rechnung-ruckzack']);

    expect(collect(getJson('api/v1/estimates/templates')->json('estimateTemplates'))->pluck('name'))
        ->toContain('estimate1', 'angebot-dokument');
});

test('hidden templates can still be found for rendering', function () {
    config(['pdf.selectable_templates' => 'rechnung-ruckzack,angebot-dokument']);

    expect(PdfTemplateUtils::findFormattedTemplate('estimate', 'estimate1', ''))->not->toBeNull()
        ->and(PdfTemplateUtils::findFormattedTemplate('invoice', 'invoice1', ''))->not->toBeNull();
});

test('an estimate without invoice twin converts to the first selectable invoice template', function () {
    config(['pdf.selectable_templates' => 'rechnung-ruckzack,angebot-dokument']);

    expect((new Estimate(['template_name' => 'angebot-dokument']))->getInvoiceTemplateName())->toBe('rechnung-ruckzack')
        ->and((new Estimate(['template_name' => 'estimate2']))->getInvoiceTemplateName())->toBe('invoice2');

    config(['pdf.selectable_templates' => '']);

    expect((new Estimate(['template_name' => 'angebot-dokument']))->getInvoiceTemplateName())->toBe('invoice1');
});
