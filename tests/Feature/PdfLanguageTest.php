<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Services\InvoicePdf;
use Database\Seeders\DemoPaymentsSeeder;
use Illuminate\Support\Facades\App;
use Tests\Concerns\SeedsDatabaseOncePerClass;
use Tests\TestCase;

class PdfLanguageTest extends TestCase
{
    use SeedsDatabaseOncePerClass;

    protected string $seeder = DemoPaymentsSeeder::class;

    protected string $seedAt = '2026-12-24 12:00';

    public function test_an_invoice_pdf_is_printed_in_the_app_language(): void
    {
        $invoice = Invoice::firstOrFail();

        App::setLocale('en');
        $english = app(InvoicePdf::class)->render($invoice);
        $this->assertStringContainsString('INVOICE', $english);
        $this->assertStringContainsString('BILL TO', $english);

        App::setLocale('fr');
        $french = app(InvoicePdf::class)->render($invoice);
        $this->assertStringContainsString('FACTURE', $french);
        $this->assertStringContainsString('INSTRUCTIONS DE PAIEMENT', $french);
        $this->assertStringNotContainsString('BILL TO', $french);
        $this->assertStringContainsString('Page 1 sur 1', $french);
    }
}
