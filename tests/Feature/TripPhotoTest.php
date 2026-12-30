<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TripPhotoTest extends TestCase
{
    use RefreshDatabase;

    private array $createdFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $path) {
            if ($path && is_file(public_path($path))) {
                unlink(public_path($path));
            }
        }
        parent::tearDown();
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Open Trip Dufan Ancol',
            'departure_date' => '2027-01-17',
            'price_per_person' => 345000,
            'seat_quota' => 50,
            'meeting_points' => 'Alun-alun Cisaat',
        ], $extra);
    }

    public function test_admin_upload_foto_event_saat_buat_trip_tampil_di_kartu_dan_manifest(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(route('trips.store'), $this->payload([
            'photo' => UploadedFile::fake()->image('dufan.jpg', 1200, 700),
        ]))->assertRedirect()->assertSessionHas('success', 'Trip berhasil dibuat.');

        $trip = Trip::firstOrFail();
        $this->createdFiles[] = $trip->photo_path;
        $this->assertNotNull($trip->photo_path);
        $this->assertStringStartsWith('images/trips/', $trip->photo_path);
        $this->assertFileExists(public_path($trip->photo_path));
        $this->assertNotNull($trip->photoUrl());

        $this->actingAs($admin)->get(route('trips.index'))->assertOk()
            ->assertSee('trip-photo', false)->assertSee($trip->photo_path);
        $this->actingAs($admin)->get(route('trips.show', $trip))->assertOk()
            ->assertSee('trip-hero', false)->assertSee($trip->photo_path);
        $this->actingAs($admin)->get(route('trips.edit', $trip))->assertOk()
            ->assertSee('Foto event / trip')->assertSee('remove_photo', false);
    }

    public function test_ganti_dan_hapus_foto_event_serta_validasi_gambar(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(route('trips.store'), $this->payload([
            'photo' => UploadedFile::fake()->image('awal.png', 800, 500),
        ]));
        $trip = Trip::firstOrFail();
        $awal = $trip->photo_path;

        // File bukan gambar ditolak.
        $this->actingAs($admin)->put(route('trips.update', $trip), $this->payload([
            'photo' => UploadedFile::fake()->create('bukan-gambar.txt', 10, 'text/plain'),
        ]))->assertSessionHasErrors('photo');
        $this->assertSame($awal, $trip->fresh()->photo_path);

        // Ganti foto: file lama terhapus, file baru tersimpan.
        $this->actingAs($admin)->put(route('trips.update', $trip), $this->payload([
            'photo' => UploadedFile::fake()->image('baru.webp', 900, 600),
        ]))->assertRedirect()->assertSessionHas('success');
        $trip->refresh();
        $this->createdFiles[] = $trip->photo_path;
        $this->assertNotSame($awal, $trip->photo_path);
        $this->assertFileDoesNotExist(public_path($awal));
        $this->assertFileExists(public_path($trip->photo_path));

        // Hapus foto lewat checkbox.
        $baru = $trip->photo_path;
        $this->actingAs($admin)->put(route('trips.update', $trip), $this->payload([
            'remove_photo' => 1,
        ]))->assertRedirect();
        $this->assertNull($trip->fresh()->photo_path);
        $this->assertFileDoesNotExist(public_path($baru));
    }

    public function test_api_trip_photo_url_dan_upload_ganti_hapus(): void
    {
        $admin = User::factory()->create();
        [, $token] = ApiToken::issue($admin);
        $headers = ['Authorization' => 'Bearer '.$token];

        $response = $this->withHeaders($headers)->post('/api/trips', $this->payload([
            'photo' => UploadedFile::fake()->image('event.jpg', 1000, 600),
        ]))->assertCreated();
        $trip = Trip::firstOrFail();
        $this->createdFiles[] = $trip->photo_path;
        $response->assertJsonPath('data.photo_path', $trip->photo_path);
        $this->assertNotNull($response->json('data.photo_url'));

        $this->withHeaders($headers)->getJson('/api/trips')->assertOk()
            ->assertJsonPath('data.0.photo_path', $trip->photo_path);

        $this->withHeaders($headers)->put('/api/trips/'.$trip->id, [
            'remove_photo' => true,
        ])->assertOk()->assertJsonPath('data.photo_path', null)
            ->assertJsonPath('data.photo_url', null);
        $this->assertFileDoesNotExist(public_path($this->createdFiles[0]));
    }

    public function test_preview_invoice_modal_dan_embed_tanpa_aksi(): void
    {
        $admin = User::factory()->create();
        $trip = Trip::create($this->payload());
        $peserta = $trip->participants()->create([
            'name' => 'Contoh Peserta', 'whatsapp' => '081200000000', 'pax' => 3,
            'meeting_point' => 'Alun-alun Cisaat', 'lead_source' => 'Instagram',
        ]);
        $peserta->payments()->create(['amount' => 500000, 'paid_at' => now()]);

        // Tombol + modal preview di manifest peserta.
        $this->actingAs($admin)->get(route('trips.show', $trip))->assertOk()
            ->assertSee('Pratinjau Invoice')
            ->assertSee('id="invoice-preview"', false)
            ->assertSee('embed=1', false)
            ->assertSee('Muat Ulang Pratinjau');

        // Embed: lembar invoice persis format asli, tanpa tombol aksi/custom.
        $this->actingAs($admin)->get(route('participants.invoice', $peserta).'?embed=1')
            ->assertOk()
            ->assertSee('class="invoice-standalone embed"', false)
            ->assertSee('INVOICE')->assertSee('Ditagihkan kepada')
            ->assertSee('Sisa Tagihan')->assertSee('535.000,00')
            ->assertDontSee('Edit / Sesuaikan invoice ini');

        // Halaman invoice penuh tetap ada aksi + custom (desain cetak utuh).
        $this->actingAs($admin)->get(route('participants.invoice', $peserta))
            ->assertOk()->assertSee('Cetak / Simpan PDF')
            ->assertSee('Edit / Sesuaikan invoice ini');
    }
}
