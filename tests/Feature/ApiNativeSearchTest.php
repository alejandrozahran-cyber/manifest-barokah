<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\ManualInvoice;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiNativeSearchTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_native_results_use_same_role_query_and_exact_record_ids(): void
    {
        $trip = Trip::create([
            'name' => 'Cari Spesial', 'departure_date' => '2027-01-19',
            'price_per_person' => 300000, 'seat_quota' => 20,
        ]);
        $p = $trip->participants()->create([
            'name' => 'Cari Peserta', 'whatsapp' => '081299988877', 'pax' => 1,
            'invoice_no' => 'INV-CARI-01',
        ]);
        $content = ContentItem::create([
            'title' => 'Cari Konten', 'platform' => 'Instagram', 'status' => 'draft',
            'caption' => 'Keterangan privat marketing',
        ]);
        $idea = ContentIdea::create([
            'title' => 'Cari Ide', 'type' => 'hook', 'category' => 'Relatable',
            'status' => 'dipakai',
        ]);
        $invoice = ManualInvoice::create([
            'client_name' => 'Cari Pelanggan', 'invoice_no' => 'INV-CARI-02',
            'subtotal' => 135000, 'total' => 135000, 'paid_amount' => 10000,
        ]);
        $ops = $this->headers(User::factory()->operasional()->create());
        $owner = $this->headers(User::factory()->owner()->create());
        $marketing = $this->headers(User::factory()->marketing()->create());
        $tl = $this->headers(User::factory()->tourLeader()->create());
        $uri = '/api/search?q=Cari';
        $this->getJson($uri)->assertUnauthorized();
        $this->getJson($uri, $tl)->assertForbidden();
        foreach ([$ops, $owner] as $auth) {
            $this->getJson($uri, $auth)->assertOk()
                ->assertJsonPath('groups.0.items.0.kind', 'trip')
                ->assertJsonPath('groups.0.items.0.id', $trip->id)
                ->assertJsonPath('groups.1.items.0.kind', 'participant')
                ->assertJsonPath('groups.1.items.1.kind', 'participant-invoice')
                ->assertJsonPath('groups.2.items.0.kind', 'manual-invoice')
                ->assertJsonMissing(['title' => 'Cari Konten']);
            $this->getJson('/api/search/participant/'.$p->id, $auth)->assertOk()
                ->assertJsonPath('data.id', $p->id)->assertJsonPath('data.trip_name', 'Cari Spesial');
            $this->getJson('/api/search/participant-invoice/'.$p->id, $auth)->assertOk()
                ->assertJsonPath('data.invoice_number', 'INV-CARI-01');
            $this->getJson('/api/search/manual-invoice/'.$invoice->id, $auth)->assertOk()
                ->assertJsonPath('data.id', $invoice->id)->assertJsonPath('data.client_name', 'Cari Pelanggan');
            $this->getJson('/api/search/content/'.$content->id, $auth)->assertForbidden();
        }
        $this->getJson($uri, $marketing)->assertOk()
            ->assertJsonPath('groups.0.items.0.kind', 'content')
            ->assertJsonPath('groups.1.items.0.kind', 'idea')
            ->assertJsonMissing(['title' => 'Cari Peserta']);
        $this->getJson('/api/search/content/'.$content->id, $marketing)->assertOk()
            ->assertJsonPath('data.caption', 'Keterangan privat marketing');
        $this->getJson('/api/search/idea/'.$idea->id, $marketing)->assertOk()
            ->assertJsonPath('data.status', 'dipakai');
        $this->getJson('/api/search/trip/'.$trip->id, $marketing)->assertForbidden();
        $this->getJson('/api/search/participant/'.$p->id, $tl)->assertForbidden();
        $this->getJson('/api/search?q=%25%25', $ops)->assertOk()->assertJsonCount(0, 'groups');
        $this->getJson('/api/search?q='.str_repeat('x', 201), $ops)->assertUnprocessable();
        $invoice->delete();
        $this->getJson('/api/search/manual-invoice/'.$invoice->id, $ops)->assertNotFound();
        $trip->delete();
        $this->getJson('/api/search/participant/'.$p->id, $ops)->assertNotFound();
        $this->getJson($uri, $ops)->assertOk()->assertJsonCount(0, 'groups');
    }
}
