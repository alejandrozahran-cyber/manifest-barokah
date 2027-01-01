<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_has_scoped_workspace_theme_and_actual_metrics(): void
    {
        $this->actingAs(User::factory()->operasional()->create());
        $this->get('/')->assertOk()
            ->assertSee('body.app-shell', false)
            ->assertSee('--workspace-bg:#F1F5F9', false)
            ->assertSee('--workspace-bg:#0E2130', false)
            ->assertSee('dashboard-metrics', false)
            ->assertSee('Total uang masuk')
            ->assertSee('Total belum lunas')
            ->assertSee('Jumlah trip (total)')
            ->assertSee('Notifikasi belum dibaca')
            ->assertSee('class="dash-fin-donut is-empty"', false);
    }

    public function test_login_form_precedes_mascot_for_keyboard_and_mobile(): void
    {
        $response = $this->get('/login')->assertOk();
        $html = $response->getContent();

        $form = strpos($html, '<form id="login-form"');
        $hero = strpos($html, '<section class="login-hero"');
        $this->assertNotFalse($form);
        $this->assertNotFalse($hero);
        $this->assertLessThan($hero, $form);
        $response->assertSee('Masuk sebagai Admin')->assertSee('id="eagle-stage"', false);
    }

    public function test_invoice_editor_theme_keeps_document_separate(): void
    {
        $this->actingAs(User::factory()->operasional()->create())
            ->get('/invoice-advance/buat')->assertOk()
            ->assertSee('body.invoice-standalone .preview-error-summary', false)
            ->assertSee('body.invoice-standalone .preview-field-error', false)
            ->assertSee('class="hint preview-caption"', false)
            ->assertSee('Pratinjau Invoice (langsung)')
            ->assertSee('DRAFT');
    }
}
