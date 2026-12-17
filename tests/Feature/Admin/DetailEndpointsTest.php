<?php

use App\Models\Customer;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\RecurringInvoice;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->withHeaders([
        'company' => $user->companies()->first()->id,
    ]);
    Sanctum::actingAs(
        $user,
        ['*']
    );
});

/**
 * Gives the customer six text custom fields with answers, like the SEPA mandate fields.
 */
function customerWithFields(Customer $customer): Customer
{
    CustomField::factory()->count(6)->create(['model_type' => 'Customer', 'type' => 'Input'])
        ->each(function (CustomField $field) use ($customer) {
            CustomFieldValue::factory()->create([
                'custom_field_valuable_type' => Customer::class,
                'custom_field_valuable_id' => $customer->id,
                'custom_field_id' => $field->id,
                'type' => 'Input',
                'string_answer' => 'answer',
            ]);
        });

    return $customer;
}

test('customer custom fields do not repeat the company', function () {
    $customer = customerWithFields(Customer::factory()->create());

    $response = getJson("api/v1/customers/{$customer->id}")->assertOk();

    $fields = $response->json('data.fields');
    expect($fields)->toHaveCount(6);
    foreach ($fields as $field) {
        expect($field)->not->toHaveKey('company')
            ->and($field['custom_field'])->not->toHaveKey('company')
            ->and($field['custom_field'])->toHaveKeys(['id', 'label', 'slug', 'type', 'is_required', 'order'])
            ->and($field['string_answer'])->toBe('answer');
    }
    expect($response->json('data.company.id'))->toBe($customer->company_id);
});

test('recurring invoice detail embeds its invoices in the list shape', function () {
    $customer = customerWithFields(Customer::factory()->create());
    $recurringInvoice = RecurringInvoice::factory()->create(['customer_id' => $customer->id]);
    Invoice::factory()->count(3)->create([
        'customer_id' => $customer->id,
        'recurring_invoice_id' => $recurringInvoice->id,
    ])->each(function ($invoice) {
        InvoiceItem::factory()->count(2)->create(['invoice_id' => $invoice->id]);
    });

    $response = getJson("api/v1/recurring-invoices/{$recurringInvoice->id}")
        ->assertOk()
        ->assertJsonStructure(['data' => ['invoices' => [[
            'id', 'invoice_number', 'formatted_invoice_date', 'status', 'paid_status',
            'total', 'due_amount', 'unique_hash', 'allow_edit',
            'customer' => ['name', 'email', 'currency'],
            'currency',
        ]]]]);

    expect($response->json('data.invoices'))->toHaveCount(3);
    expect($response->json('data.invoices.0'))->not->toHaveKeys(['items', 'taxes', 'company', 'fields']);
    expect($response->json('data.invoices.0.customer.name'))->toBe($customer->name);
    expect($response->json('data.customer.fields.0'))->not->toHaveKey('company');
});
