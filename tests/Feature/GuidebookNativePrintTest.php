<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Guidebook;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class GuidebookNativePrintTest extends TestCase
{
    use RefreshDatabase;

    private string $originalPublic;

    private string $fixturePublic;

    protected function setUp(): void
    {
        parent::setUp();
        // Synthetic fixtures only; never replace actual fixed pages or photos.
        $this->originalPublic = public_path();
        $this->fixturePublic = sys_get_temp_dir().'/guidebook-native-'.Str::random(24);
        File::ensureDirectoryExists($this->fixturePublic.'/images/guidebook-fixed');
        File::ensureDirectoryExists($this->fixturePublic.'/images/guidebooks');
        File::ensureDirectoryExists($this->fixturePublic.'/css');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a3MsAAAAASUVORK5CYII=');
        foreach (['about', 'doa1', 'doa2', 'tatib', 'back'] as $name) {
            File::put($this->fixturePublic.'/images/guidebook-fixed/'.$name.'.jpg', $png);
        }
        File::put($this->fixturePublic.'/images/guidebooks/foto-uji.png', $png);
        File::put($this->fixturePublic.'/css/guidebook-bg.css', '.gb-cover{background-color:#00AAFF}');
        $this->app->usePublicPath($this->fixturePublic);
    }

    protected function tearDown(): void
    {
        if (isset($this->originalPublic)) {
            $this->app->usePublicPath($this->originalPublic);
        }
        if (isset($this->fixturePublic)) {
            File::deleteDirectory($this->fixturePublic);
        }
        parent::tearDown();
    }

    private function auth(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }

    public function test_native_print_is_self_contained_with_static_seats_and_same_roles(): void
    {
        $guidebook = Guidebook::create([
            'title' => 'Panduan Native Uji',
            'content' => [
                ...Guidebook::defaultContent(),
                'destination' => 'Tujuan Uji',
                'total_seats' => '5',
                'seat_start' => '7',
                'seats_left' => '1',
                'seats_right' => '2',
                'back_row_seats' => '2',
                'participants' => "Peserta Pertama\n\nPeserta <script> Ketiga\n\nPeserta Kelima",
                'cover_photo_1' => 'images/guidebooks/foto-uji.png',
                'crew_photos' => ['images/guidebooks/foto-uji.png'],
            ],
        ]);
        $route = '/api/guidebooks/'.$guidebook->id.'/print?native=1';
        $this->getJson($route)->assertUnauthorized();
        foreach ([User::factory()->marketing()->create(), User::factory()->tourLeader()->create()] as $user) {
            $this->getJson($route, $this->auth($user))->assertForbidden();
        }

        foreach ([User::factory()->operasional()->create(), User::factory()->owner()->create()] as $user) {
            $html = $this->get($route, $this->auth($user))->assertOk()
                ->assertHeader('Content-Type', 'text/html; charset=utf-8')
                ->assertSee('Tujuan Uji', false)
                ->assertSee('<div class="seat">7</div>', false)
                ->assertSee('<div class="seat">11</div>', false)
                ->assertSee('Peserta &lt;script&gt; Ketiga', false)
                ->assertSee('data:image/png;base64,', false)
                ->assertSee('.gb-cover{background-color:#00AAFF}', false)
                ->assertDontSee('<script', false)
                ->assertDontSee('https://fonts.googleapis', false)
                ->assertDontSee('src="http', false)
                ->assertDontSee('href="http', false)
                ->getContent();
            $this->assertStringContainsString('<td>7</td><td>Peserta Pertama</td>', $html);
            $this->assertStringContainsString('<td>9</td><td>Peserta &lt;script&gt; Ketiga</td>', $html);
            $this->assertStringContainsString('<td>11</td><td>Peserta Kelima</td>', $html);
        }
        // Web / existing clients retain the interactive template.
        $this->get('/api/guidebooks/'.$guidebook->id.'/print',
            $this->auth(User::factory()->operasional()->create()))
            ->assertOk()->assertSee('window.gbRenderSeats', false);
    }

    public function test_native_print_fails_closed_for_invalid_missing_or_huge_asset(): void
    {
        $user = User::factory()->operasional()->create();
        $headers = $this->auth($user);
        $guidebook = Guidebook::create([
            'title' => 'Panduan Aset Uji',
            'content' => [...Guidebook::defaultContent(), 'bus_photo' => '../../secret.png'],
        ]);
        $route = '/api/guidebooks/'.$guidebook->id.'/print?native=1';
        $this->getJson($route, $headers)->assertUnprocessable();
        $guidebook->update(['content' => [...Guidebook::defaultContent(),
            'bus_photo' => 'images/guidebooks/missing.png']]);
        $this->getJson($route, $headers)->assertUnprocessable();

        $largePath = $this->fixturePublic.'/images/guidebooks/large.png';
        $file = fopen($largePath, 'w');
        ftruncate($file, 5 * 1024 * 1024 + 1);
        fclose($file);
        $guidebook->update(['content' => [...Guidebook::defaultContent(),
            'bus_photo' => 'images/guidebooks/large.png']]);
        $this->getJson($route, $headers)->assertStatus(413);
    }

    public function test_mobile_multipart_preserves_seat_positions_and_remaining_crew_photo(): void
    {
        $headers = $this->auth(User::factory()->operasional()->create());
        $photo = fn () => new UploadedFile($this->fixturePublic.'/images/guidebooks/foto-uji.png',
            'photo.png', 'image/png', null, true);
        $created = $this->post('/api/guidebooks', [
            'title' => 'Panduan Foto Uji',
            'content' => [
                'total_seats' => '3',
                'seat_start' => '7',
                'seats_left' => '1',
                'seats_right' => '2',
                'itinerary_note' => 'Catatan Uji',
            ],
            'seat_names' => ['Peserta A', '', 'Peserta C'],
            'crew_members' => [
                ['name' => 'Crew A', 'phone' => '081', 'role' => 'GUIDE'],
                ['name' => 'Crew B', 'phone' => '082', 'role' => 'CREW'],
            ],
            'crew_photo_refs' => ['-1', '-1'],
            'crew_photos' => [$photo(), $photo()],
            'cover_photo_1' => $photo(),
        ], $headers)->assertCreated();
        $id = $created->json('data.id');
        $photos = $created->json('data.content.crew_photos');
        $cover = $created->json('data.content.cover_photo_1');
        $this->assertSame("Peserta A\n\nPeserta C", $created->json('data.content.participants'));
        $this->assertNotSame($photos[0], $photos[1]);
        $this->assertFileExists(public_path($photos[0]));
        $this->assertFileExists(public_path($photos[1]));

        $updated = $this->post('/api/guidebooks/'.$id, [
            '_method' => 'PUT',
            'title' => 'Panduan Foto Uji Revisi',
            'content' => ['total_seats' => '3'],
            'seat_names' => ['Peserta A', '', 'Peserta C'],
            'crew_members' => [['name' => 'Crew B', 'phone' => '082', 'role' => 'CREW']],
            'crew_photo_refs' => ['1'],
            'crew_photo_remove' => ['0'],
            'remove_photos' => ['cover_photo_1' => '1'],
            'hotel_photo' => $photo(),
        ], $headers)->assertOk();
        $this->assertSame([$photos[1]], $updated->json('data.content.crew_photos'));
        $this->assertSame('Crew B | 082 | CREW', $updated->json('data.content.crew'));
        $this->assertSame("Peserta A\n\nPeserta C", $updated->json('data.content.participants'));
        $this->assertSame('', $updated->json('data.content.cover_photo_1'));
        $this->assertSame('Catatan Uji', $updated->json('data.content.itinerary_note'));
        $this->assertFileDoesNotExist(public_path($photos[0]));
        $this->assertFileDoesNotExist(public_path($cover));
        $this->assertFileExists(public_path($photos[1]));
        $this->assertFileExists(public_path($updated->json('data.content.hotel_photo')));
    }
}
