<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DarkModeSurfacesTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_chat_renders_theme_scoped_panels_and_readable_controls(): void
    {
        $this->actingAs(User::factory()->operasional()->create())
            ->get('/team-chat')
            ->assertOk()
            ->assertSee('html[data-theme="dark"] #team-chat dialog{background:var(--chat-panel);color:var(--chat-ink)', false)
            ->assertSee('html[data-theme="dark"] #team-chat #chat-group-name{background:var(--chat-surface);color:var(--chat-ink)', false)
            ->assertSee('--chat-ink:#F2F8FC;--chat-muted:#C0D7E5', false)
            ->assertSee('--chat-panel:#17374D;--chat-surface:#102C40', false);
    }

    public function test_sharelock_overlays_and_duration_sheet_are_theme_scoped_on_both_pages(): void
    {
        $this->actingAs(User::factory()->operasional()->create());
        foreach (['/sharelock', '/pantau'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('html[data-theme="dark"] .slmap-wrap .slmap-sheet,', false)
                ->assertSee('background:var(--slmap-panel);color:var(--slmap-ink)', false)
                ->assertSee('--slmap-ink:#F2F8FC;--slmap-muted:#C0D7E5;--slmap-panel:#17374D', false)
                ->assertSee('html[data-theme="dark"] .slmap-wrap .slmap-row:not(.sos-row) .badge.belum', false);
        }

        $this->get('/pantau')->assertOk()
            ->assertSee('html[data-theme="dark"] .sl-sheet{background:#17374D;color:#F2F8FC', false)
            ->assertSee('html[data-theme="dark"] .sl-sheet .sl-duration{background:#102C40;color:#F2F8FC', false)
            ->assertSee('document.body.appendChild(sheet);', false);
    }
}
