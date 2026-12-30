<?php
namespace Tests\Feature;
use App\Models\Participant;
use App\Models\Trip;
use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BarokahManifestFeaturesTest extends TestCase {
    use RefreshDatabase;
    private User $admin; private Trip $trip;
    protected function setUp(): void {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->trip = Trip::create(['name'=>'Open Trip Uji','departure_date'=>now()->addDays(3)->toDateString(),'price_per_person'=>100000,'seat_quota'=>50]);
    }
    private function participant(array $attrs=[]): Participant {
        return $this->trip->participants()->create(array_merge(['name'=>'Peserta Uji','whatsapp'=>'081234567890','pax'=>2,'lead_source'=>'Instagram'],$attrs));
    }
    public function test_import_csv_preview_anti_duplikat_dan_store(): void {
        $this->participant();
        $csv = "nama,whatsapp,jumlah,titik_kumpul,sumber_lead\nBaru Satu,081111111111,1,Sukaraja,TikTok\npeserta  uji,6281234567890,1,Sukaraja,Instagram\nKeluarga Uji,081234567890,1,Sukaraja,Instagram\nRusak,123,1,,Facebook\n";
        $file = UploadedFile::fake()->createWithContent('peserta.csv',$csv);
        $preview=$this->actingAs($this->admin)->post(route('participants.import.preview',$this->trip),['file'=>$file])
            ->assertOk()->assertSee('Baru Satu')->assertSee('duplikat');
        // Store wajib preview_token sekali pakai dari halaman preview.
        $this->assertSame(1,preg_match('/name="preview_token" value="([A-Za-z0-9]{32})"/',$preview->getContent(),$m));
        $this->actingAs($this->admin)->post(route('participants.import.store',$this->trip),['preview_token'=>$m[1]])->assertRedirect();
        $this->assertSame(3, Participant::count());
        $this->assertDatabaseHas('participants',['trip_id'=>$this->trip->id,'name'=>'Keluarga Uji']);
        $this->assertSame('TikTok', Participant::where('name','Baru Satu')->value('lead_source'));
        $this->actingAs($this->admin)->get(route('participants.import.template',$this->trip))->assertOk();
    }
    public function test_reminder_h5_dan_sumber_lead_di_laporan(): void {
        $p=$this->participant(); $p->payments()->create(['amount'=>50000,'paid_at'=>now()->toDateString()]);
        $tripH5=Trip::create(['name'=>'Trip H5','departure_date'=>now()->addDays(5)->toDateString(),'price_per_person'=>100000,'seat_quota'=>10]);
        $tripH5->participants()->create(['name'=>'Peserta H5','whatsapp'=>'083333333333','pax'=>1,'lead_source'=>'TikTok']);
        $tripH6=Trip::create(['name'=>'Trip H6','departure_date'=>now()->addDays(6)->toDateString(),'price_per_person'=>100000,'seat_quota'=>10]);
        $tripH6->participants()->create(['name'=>'Peserta H6','whatsapp'=>'084444444444','pax'=>1,'lead_source'=>'TikTok']);
        $this->actingAs($this->admin)->get(route('reminders.index'))->assertOk()
            ->assertSee('Reminder Belum Lunas H-5')->assertSee('H-3')->assertSee('H-5')
            ->assertSee('Peserta Uji')->assertSee('Peserta H5')->assertDontSee('Peserta H6')
            ->assertSee('Tagih via WA')->assertSee(urlencode('Keberangkatan tinggal 5 hari lagi (H-5)'), false);
        $this->actingAs($this->admin)->get(route('trips.report',$this->trip))->assertOk()
            ->assertSee('Per sumber lead:')->assertSee('Instagram: 1 nama')->assertSee('uang masuk Rp50.000');
    }
    public function test_tidak_ada_fitur_check_in_hari_h(): void {
        $p=$this->participant();
        // Route check-in web sudah dihapus.
        $this->actingAs($this->admin)->post('/participants/'.$p->id.'/check-in')->assertNotFound();
        // Tidak ada tombol/stat/label check-in di halaman trip & laporan.
        $this->actingAs($this->admin)->get(route('trips.show',$this->trip))->assertOk()
            ->assertDontSee('Check-in hari H')->assertDontSee('Check-in Naik Bus');
        $this->actingAs($this->admin)->get(route('trips.report',$this->trip))->assertOk()
            ->assertDontSee('Check-in hari H');
        // Kolom Check-in tidak ada lagi di CSV laporan web.
        $csv=$this->actingAs($this->admin)->get(route('trips.csv',$this->trip))->assertOk();
        $this->assertStringNotContainsString('Check-in', $csv->streamedContent());
    }
    public function test_refund_dan_reschedule_tercatat(): void {
        $p=$this->participant(); $p->payments()->create(['amount'=>200000,'paid_at'=>now()->toDateString()]);
        $this->actingAs($this->admin)->post(route('participants.refund',$p),['refund_amount'=>150000,'refund_note'=>'Batal'])->assertRedirect();
        $p=$p->fresh();
        $this->assertSame('Refund',$p->status()); $this->assertSame(50000,$this->trip->fresh()->moneyIn());
        $this->assertSame(50,$this->trip->fresh()->seatsLeft());
        $this->assertDatabaseHas('participant_histories',['participant_id'=>$p->id,'type'=>'refund','amount'=>150000]);

        $other=Trip::create(['name'=>'Trip Lain','departure_date'=>now()->addDays(20)->toDateString(),'price_per_person'=>100000,'seat_quota'=>50]);
        $q=$this->participant(['name'=>'Pindah','whatsapp'=>'082222222222']);
        $this->actingAs($this->admin)->post(route('participants.reschedule',$q),['to_trip_id'=>$other->id,'note'=>'Pindah tanggal'])->assertRedirect();
        $this->assertSame($other->id,$q->fresh()->trip_id);
        $this->assertDatabaseHas('participant_histories',['participant_id'=>$q->id,'type'=>'reschedule','to_trip_id'=>$other->id]);
    }
    public function test_backup_manual_dan_download(): void {
        $this->participant();
        $this->actingAs($this->admin)->post(route('backups.store'))->assertRedirect();
        $backups=DatabaseBackup::list(); $this->assertNotEmpty($backups);
        $this->actingAs($this->admin)->get(route('backups.index'))->assertOk()->assertSee($backups[0]['name']);
        $this->actingAs($this->admin)->get(route('backups.download',$backups[0]['name']))->assertOk();
        foreach($backups as $b) File::delete(DatabaseBackup::directory().'/'.$b['name']);
    }
    public function test_branding_barokah_manifest(): void {
        $this->actingAs($this->admin)->get('/')->assertOk()->assertSee('Barokah Manifest')->assertDontSee('barokahevent');
    }
}
