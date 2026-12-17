<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default PDF Driver
    |--------------------------------------------------------------------------
    | Here you may specify which of the PDF drivers below you wish to use as
    | your default driver for all PDF generation.
    |
    */

    'driver' => env('PDF_DRIVER', 'dompdf'),

    /*
    |--------------------------------------------------------------------------
    | Templates that always use Gotenberg
    |--------------------------------------------------------------------------
    | Comma separated template names (e.g. "angebot-dokument"). These are
    | rendered with Gotenberg whatever the driver above is, so a Chromium
    | template can be added without moving every other template off dompdf.
    |
    */

    'gotenberg_templates' => env('PDF_GOTENBERG_TEMPLATES', ''),

    /*
    | Lock the driver to the environment. When true, the "PDF Generation"
    | settings page is hidden, its API refuses access and driver settings
    | stored in the database are ignored. Use it when templates pick their
    | driver through gotenberg_templates: a global driver from the settings
    | page would move every other template to that driver too.
    */

    'settings_locked' => (bool) env('PDF_SETTINGS_LOCKED', false),

    /*
    | Templates offered in the template picker, comma separated, for invoices
    | and estimates together (e.g. "rechnung-ruckzack,angebot-dokument").
    | Empty offers every template. Hidden templates still render: documents
    | keep the template they were created with.
    */

    'selectable_templates' => env('PDF_SELECTABLE_TEMPLATES', ''),

    /*
    | Extra line in the page footer of the offer document, for company data
    | InvoiceShelf has no field for (e.g. e-mail, website, Firmenbuchnummer).
    */

    'angebot_footer_line' => env('ANGEBOT_FOOTER_LINE', ''),

    /*
    | Invoice template "rechnung-ruckzack": how the invoice asks for payment.
    |
    | sepa_fields: customer custom field slugs (comma separated) that hold a
    | SEPA mandate. A customer with a value in any of them pays by direct
    | debit: the invoice says so and shows no payment QR code, so nobody pays
    | twice. sepa_reference_field: the slug shown as mandate reference.
    | sepa_creditor_id: our SEPA creditor ID, printed next to it (optional).
    | payment_field: invoice custom field slug "Zahlungsart" (Lastschrift or
    | Überweisung). "Überweisung" asks for a transfer even with a mandate;
    | empty or "Lastschrift" leaves it to the mandate (decision 0046).
    */

    'rechnung' => [
        'sepa_fields' => env('RECHNUNG_SEPA_FIELDS', 'CUSTOM_CUSTOMER_SEPA_IBAN,CUSTOM_CUSTOMER_MANDATS_REFERENZ'),
        'sepa_reference_field' => env('RECHNUNG_SEPA_REFERENCE_FIELD', 'CUSTOM_CUSTOMER_MANDATS_REFERENZ'),
        'sepa_creditor_id' => env('RECHNUNG_SEPA_CREDITOR_ID', ''),
        'payment_field' => env('RECHNUNG_PAYMENT_FIELD', 'CUSTOM_INVOICE_ZAHLUNGSART'),
    ],

    /*
    |--------------------------------------------------------------------------
    | PDF Connections
    |--------------------------------------------------------------------------
    |
    | Here are each of the connections setup for your application. Example
    | configuration has been included, but you may add as many connections as
    | you would like.
    |
    */
    'connections' => [

        'dompdf' => [],

        'gotenberg' => [
            'host' => env('GOTENBERG_HOST', 'http://pdf:3000'),
            'papersize' => env('GOTENBERG_PAPERSIZE', '210mm 297mm'),

            /*
             * Gotenberg usually runs as a sidecar on a private network, which the
             * SSRF guard rejects. Name that one host here to exempt it — e.g.
             * GOTENBERG_ALLOWED_PRIVATE_HOST=http://pdf:3000. Only this exact value
             * is exempt; the guard still blocks every other private target, so the
             * host setting cannot be repointed at an internal service. No default:
             * the `host` fallback above must never be trusted implicitly.
             */
            'allowed_private_host' => env('GOTENBERG_ALLOWED_PRIVATE_HOST'),
        ],
    ],

];
