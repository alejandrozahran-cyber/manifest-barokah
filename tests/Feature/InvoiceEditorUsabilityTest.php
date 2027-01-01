<?php

namespace Tests\Feature;

use App\Models\ManualInvoice;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceEditorUsabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_editor_has_ordered_sections_and_single_native_submit_for_progressive_enhancement(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('invoices.advance.create'))->assertOk();
        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);
        $form = '//*[@id="manual-invoice-form"]';
        foreach ([
            'invoice-client' => 'client_name',
            'invoice-items' => 'items[0][description]',
            'invoice-payment' => 'paid',
            'invoice-review' => 'signer_name',
        ] as $section => $field) {
            $this->assertSame(1, $xpath->query($form.'//section[@id="'.$section.'"]//input[@name="'.$field.'"]')->length);
            $this->assertSame(1, $xpath->query('//nav[@aria-label="Bagian pengisian invoice"]//a[@href="#'.$section.'"]')->length);
        }
        $this->assertSame(1, $xpath->query($form.'//button[@type="submit" and @id="submit-btn" and not(@disabled)]')->length);
        $this->assertSame(0, $xpath->query($form.'//section[@hidden]')->length);
        $this->assertSame(1, $xpath->query($form.'//button[@id="sticky-error" and @type="button"]')->length);
        $this->assertSame(1, $xpath->query($form.'//button[@id="print-btn" and @type="button"]')->length);
        $response->assertSee('Belum disimpan')->assertSee('Simpan terlebih dahulu')->assertSee('Sisa tagihan');
    }

    public function test_form_submission_does_not_depend_on_javascript_and_server_calculates_total(): void
    {
        $this->actingAs(User::factory()->create())->post(route('invoices.advance.store'), [
            'client_name' => 'Synthetic invoice',
            'category' => 'Sewa Bus',
            'items' => [['description' => 'Sewa bus', 'qty' => 2, 'rate' => 500000]],
            'discount_percent' => '10', 'discount_amount' => 0,
            'tax_percent' => '11', 'tax_amount' => 0, 'paid' => 250000,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $invoice = ManualInvoice::where('client_name', 'Synthetic invoice')->firstOrFail();
        $this->assertSame(999000, (int) $invoice->total);
        $this->assertSame(749000, $invoice->balanceDue());
    }
}
