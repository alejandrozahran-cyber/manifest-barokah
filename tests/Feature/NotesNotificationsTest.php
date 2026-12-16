<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotesNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function trip(string $departure = '2027-01-17'): Trip
    {
        return Trip::create([
            'name' => 'Open Trip Dufan Ancol',
            'departure_date' => $departure,
            'price_per_person' => 345000,
            'seat_quota' => 50,
        ]);
    }

    public function test_catatan_peserta_tambah_edit_hapus_dan_penanda_penting(): void
    {
        $admin = User::factory()->create(['name' => 'Admin Uji']);
        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Peserta Contoh', 'whatsapp' => '081200000000', 'pax' => 3,
            'meeting_point' => 'Alun-alun Cisaat', 'lead_source' => 'Instagram',
        ]);

        $this->actingAs($admin)->post(route('participants.notes.store', $participant), [
            'body' => 'Alergi udang, janji pelunasan tanggal 10 Januari.',
            'is_important' => 1,
        ])->assertRedirect();

        $note = $participant->notes()->first();
        $this->assertNotNull($note);
        $this->assertTrue($note->is_important);
        $this->assertSame('Admin Uji', $note->author_name);
        $this->assertSame(1, $participant->fresh()->importantNotesCount());

        // Tampil di manifest + penanda penting.
        $this->actingAs($admin)->get(route('trips.show', $trip))
            ->assertOk()
            ->assertSee('Catatan Peserta')
            ->assertSee('Alergi udang, janji pelunasan tanggal 10 Januari.')
            ->assertSee('1 catatan penting')
            ->assertSee('★ Penting');

        $this->actingAs($admin)->put(route('notes.update', $note), [
            'body' => 'Minta kursi depan dekat tour leader.',
        ])->assertRedirect();
        $this->assertSame('Minta kursi depan dekat tour leader.', $note->fresh()->body);
        $this->assertFalse($note->fresh()->is_important);

        $this->actingAs($admin)->delete(route('notes.destroy', $note))->assertRedirect();
        $this->assertSame(0, $participant->notes()->count());
    }

    public function test_notifikasi_peserta_baru_pembayaran_dan_baca(): void
    {
        $admin = User::factory()->create();
        $trip = $this->trip();

        $this->actingAs($admin)->post(route('participants.store', $trip), [
            'name' => 'Peserta Contoh', 'whatsapp' => '081200000000', 'pax' => 3,
            'meeting_point' => 'Alun-alun Cisaat', 'lead_source' => 'Instagram',
        ])->assertRedirect();
        $participant = $trip->participants()->first();

        $this->assertDatabaseHas('admin_notifications', [
            'type' => 'peserta_baru', 'participant_id' => $participant->id, 'read_at' => null,
        ]);

        $this->actingAs($admin)->post(route('payments.store', $participant), [
            'amount' => 500000, 'paid_at' => now()->toDateString(), 'method' => 'Transfer',
        ])->assertRedirect();

        $paymentNotification = AdminNotification::where('type', 'pembayaran')->first();
        $this->assertNotNull($paymentNotification);
        $this->assertStringContainsString('Rp500.000', $paymentNotification->body);
        $this->assertStringContainsString('Sudah DP', $paymentNotification->body);
        $this->assertSame(2, AdminNotification::unreadCount());

        // Halaman notifikasi + badge lonceng di header.
        $this->actingAs($admin)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Peserta baru: Peserta Contoh')
            ->assertSee('Pembayaran masuk: Peserta Contoh')
            ->assertSee('bell-badge', false)
            ->assertSee('Aktifkan Notifikasi Browser');

        // Polling badge.
        $this->actingAs($admin)->getJson(route('notifications.unread'))
            ->assertOk()->assertJsonPath('unread_count', 2);

        // Buka notifikasi = tandai dibaca + redirect tujuan.
        $this->actingAs($admin)->get(route('notifications.open', $paymentNotification))
            ->assertRedirect(route('trips.show', $trip));
        $this->assertNotNull($paymentNotification->fresh()->read_at);
        $this->assertSame(1, AdminNotification::unreadCount());

        $this->actingAs($admin)->post(route('notifications.readAll'))->assertRedirect();
        $this->assertSame(0, AdminNotification::unreadCount());
    }

    public function test_notifikasi_reminder_h5_tidak_dobel_di_hari_yang_sama(): void
    {
        $admin = User::factory()->create();
        $trip = $this->trip(now()->addDays(5)->toDateString());
        $participant = $trip->participants()->create([
            'name' => 'Belum Lunas', 'whatsapp' => '081200000000', 'pax' => 1,
        ]);
        $participant->payments()->create(['amount' => 100000, 'paid_at' => now()->toDateString()]);

        $farTrip = $this->trip(now()->addDays(6)->toDateString());
        $farTrip->participants()->create([
            'name' => 'Masih Jauh', 'whatsapp' => '081200000001', 'pax' => 1,
        ]);

        AdminNotification::syncReminders();
        AdminNotification::syncReminders();

        $reminders = AdminNotification::where('type', 'reminder_h5')->get();
        $this->assertCount(1, $reminders);
        $this->assertStringContainsString('H-5', $reminders->first()->title);
        $this->assertSame($participant->id, $reminders->first()->participant_id);

        $this->actingAs($admin)->get(route('notifications.index'))
            ->assertOk()->assertSee('Belum lunas H-5: Belum Lunas');
    }

    public function test_api_catatan_dan_notifikasi(): void
    {
        $admin = User::factory()->create(['email' => 'admin@barokahtour.local', 'password' => bcrypt('rahasia-uji')]);
        $trip = $this->trip(now()->addDays(3)->toDateString());
        $participant = $trip->participants()->create([
            'name' => 'Peserta API', 'whatsapp' => '081200000000', 'pax' => 1,
        ]);

        $token = $this->postJson('/api/login', ['email' => 'admin@barokahtour.local', 'password' => 'rahasia-uji'])
            ->assertOk()->json('token');
        $headers = ['Authorization' => 'Bearer '.$token];

        $noteId = $this->withHeaders($headers)
            ->postJson("/api/participants/{$participant->id}/notes", [
                'body' => 'Janji pelunasan besok pagi.', 'is_important' => true,
            ])->assertCreated()
            ->assertJsonPath('data.is_important', true)
            ->json('data.id');

        $this->withHeaders($headers)->getJson("/api/participants/{$participant->id}/notes")
            ->assertOk()->assertJsonPath('data.0.body', 'Janji pelunasan besok pagi.');

        // Catatan ikut di data peserta API.
        $this->withHeaders($headers)->getJson("/api/trips/{$trip->id}/participants")
            ->assertOk()
            ->assertJsonPath('data.0.notes.0.body', 'Janji pelunasan besok pagi.')
            ->assertJsonPath('data.0.important_notes_count', 1);

        $this->withHeaders($headers)->putJson("/api/notes/{$noteId}", [
            'body' => 'Sudah konfirmasi pelunasan.', 'is_important' => false,
        ])->assertOk()->assertJsonPath('data.body', 'Sudah konfirmasi pelunasan.');

        // Notifikasi: peserta baru + reminder H-3 (sync saat dibuka).
        $response = $this->withHeaders($headers)->getJson('/api/notifications')->assertOk();
        $types = collect($response->json('data'))->pluck('type');
        $this->assertContains('peserta_baru', $types);
        $this->assertContains('reminder_h5', $types);
        $this->assertGreaterThan(0, $response->json('unread_count'));

        $firstId = $response->json('data.0.id');
        $this->withHeaders($headers)->postJson("/api/notifications/{$firstId}/read")
            ->assertOk()->assertJsonPath('data.is_unread', false);

        $this->withHeaders($headers)->postJson('/api/notifications/read-all')
            ->assertOk()->assertJsonPath('unread_count', 0);

        $this->withHeaders($headers)->deleteJson("/api/notes/{$noteId}")->assertOk();
        $this->assertSame(0, $participant->notes()->count());

        $this->flushHeaders();
        $this->getJson('/api/notifications')->assertUnauthorized();
    }
}
