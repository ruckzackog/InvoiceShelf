<?php

namespace App\Traits;

use App\Models\Company;

/**
 * Gotenberg options for PDF templates that bring their own page footer: a
 * "footer" view next to the template (e.g. angebot-dokument/footer or
 * rechnung-ruckzack/footer). Chromium draws the footer inside the bottom
 * margin on every page, with page number and page count.
 */
trait HasPdfFooter
{
    /**
     * @return array{footer?: string, margins?: array{0: string, 1: string, 2: string, 3: string}}
     */
    protected function pdfFooterOptions(string $templatePath, Company $company): array
    {
        $footer = $templatePath.'.footer';

        if (! view()->exists($footer)) {
            return [];
        }

        $address = $company->address;
        $companyLine = collect([
            $address?->address_street_1,
            trim(($address?->zip ?? '').' '.($address?->city ?? '')),
            $address?->phone,
        ])->filter()->implode(' · ');

        view()->share([
            'company' => $company,
            'companyLine' => $companyLine,
            'footerLine' => (string) config('pdf.angebot_footer_line'),
        ]);

        return [
            'footer' => $footer,
            'margins' => ['15mm', '20mm', '0mm', '0mm'],
        ];
    }
}
