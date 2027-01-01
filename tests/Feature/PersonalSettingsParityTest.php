<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PersonalSettingsParityTest extends TestCase
{
    use RefreshDatabase;

    private string $originalPublic;

    private string $temporaryPublic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalPublic = public_path();
        $this->temporaryPublic = sys_get_temp_dir().'/manifest-profile-'.bin2hex(random_bytes(12));
        File::makeDirectory($this->temporaryPublic, 0755, true);
        $this->app->usePublicPath($this->temporaryPublic);
    }

    protected function tearDown(): void
    {
        $this->app->usePublicPath($this->originalPublic);
        File::deleteDirectory($this->temporaryPublic);
        parent::tearDown();
    }

    private function bearer(User $user): array
    {
        $result = ApiToken::issue($user, 'synthetic-device');

        return ['Authorization' => 'Bearer '.$result[1], 'Accept' => 'application/json'];
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('foto.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jJ5sAAAAASUVORK5CYII='));
    }

    public function test_each_role_changes_only_own_avatar_and_reads_own_photo(): void
    {
        $other = User::factory()->operasional()->create();
        foreach (['operasional', 'owner', 'marketing', 'tour_leader'] as $role) {
            $actor = User::factory()->{$role === 'tour_leader' ? 'tourLeader' : $role}()->create();
            $headers = $this->bearer($actor);
            $this->getJson('/api/settings/profile', $headers)->assertOk()
                ->assertJsonPath('data.role', $role)->assertJsonPath('data.has_photo', false);
            $this->post('/api/settings/profile/avatar', ['user_id' => $other->id, 'photo' => $this->photo()], $headers)
                ->assertUnprocessable();
            $this->post('/api/settings/profile/avatar', ['role' => 'owner', 'photo' => $this->photo()], $headers)
                ->assertUnprocessable();
            $this->post('/api/settings/profile/avatar', ['name' => 'Not allowed', 'photo' => $this->photo()], $headers)
                ->assertUnprocessable();
            $this->post('/api/settings/profile/avatar', ['photo' => $this->photo()], $headers)
                ->assertOk()->assertJsonPath('data.has_photo', true);
            $this->assertEquals($actor->name, $actor->fresh()->name);
            $this->assertNull($other->fresh()->photo_path);
            $this->assertFileExists(public_path($actor->fresh()->photo_path));
            $this->get('/api/settings/profile/photo', $headers)->assertOk()
                ->assertHeader('Content-Type', 'image/png');
            $this->post('/api/settings/profile/avatar', ['photo' => UploadedFile::fake()->createWithContent('bad.png', 'bad')], $headers)
                ->assertUnprocessable();
            $this->assertFileExists(public_path($actor->fresh()->photo_path));
        }
        $this->getJson('/api/settings/profile/photo')->assertUnauthorized();
    }

    public function test_replacement_preserves_shared_photo_and_cleans_unreferenced_photo(): void
    {
        $actor = User::factory()->owner()->create();
        $other = User::factory()->operasional()->create();
        $headers = $this->bearer($actor);
        $this->post('/api/settings/profile/avatar', ['photo' => $this->photo()], $headers)->assertOk();
        $shared = $actor->fresh()->photo_path;
        $other->forceFill(['photo_path' => $shared])->save();
        $this->post('/api/settings/profile/avatar', ['photo' => $this->photo()], $headers)->assertOk();
        $this->assertFileExists(public_path($shared));
        $second = $actor->fresh()->photo_path;
        $this->assertNotSame($shared, $second);
        $this->post('/api/settings/profile/avatar', ['photo' => $this->photo()], $headers)->assertOk();
        $this->assertFileDoesNotExist(public_path($second));
        $this->assertFileExists(public_path($actor->fresh()->photo_path));
        $this->assertFileExists(public_path($other->fresh()->photo_path));
    }

    public function test_tl_can_edit_own_details_but_not_other_roles(): void
    {
        $tl = User::factory()->tourLeader()->create();
        $admin = User::factory()->operasional()->create();
        $fields = ['name' => 'TL Baru', 'whatsapp' => '081234567890', 'experience' => 'Synthetic'];
        $this->postJson('/api/tour-leader/profile', $fields, $this->bearer($admin))->assertForbidden();
        $this->postJson('/api/tour-leader/profile', $fields + ['id' => $admin->id], $this->bearer($tl))->assertUnprocessable();
        $this->postJson('/api/tour-leader/profile', $fields, $this->bearer($tl))->assertOk()
            ->assertJsonPath('data.name', 'TL Baru');
        $this->assertSame('TL Baru', $tl->fresh()->name);
        $this->assertNotEquals('TL Baru', $admin->fresh()->name);
    }

    public function test_menu_preferences_role_scoped_and_reset(): void
    {
        $actor = User::factory()->operasional()->create();
        $headers = $this->bearer($actor);
        $this->getJson('/api/settings/menu', $headers)->assertOk()->assertJsonPath('data.customized', false);
        $this->postJson('/api/settings/menu', ['menu' => ['marketing']], $headers)->assertUnprocessable();
        $this->postJson('/api/settings/menu', ['menu' => ['trips', 'dashboard']], $headers)
            ->assertOk()->assertJsonPath('data.main_keys', ['dashboard', 'trips'])->assertJsonPath('data.customized', true);
        $this->postJson('/api/settings/menu/reset', [], $headers)->assertOk()->assertJsonPath('data.customized', false);
    }

    public function test_revoke_all_includes_current_but_never_another_account(): void
    {
        $actor = User::factory()->operasional()->create();
        $other = User::factory()->owner()->create();
        $headers = $this->bearer($actor);
        $this->bearer($actor);
        $otherHeaders = $this->bearer($other);
        $actor->deviceTokens()->create(['token' => 'synthetic-a', 'platform' => 'android']);
        $other->deviceTokens()->create(['token' => 'synthetic-b', 'platform' => 'android']);
        $this->postJson('/api/tokens/revoke-all', [], $headers)->assertOk()
            ->assertJsonPath('data.all_revoked', true)->assertJsonPath('data.revoked', 2);
        $this->assertSame(0, $actor->apiTokens()->count());
        $this->assertSame(0, $actor->deviceTokens()->count());
        $this->assertSame(1, $other->apiTokens()->count());
        $this->assertSame(1, $other->deviceTokens()->count());
        $this->getJson('/api/settings/profile', $headers)->assertUnauthorized();
        $this->getJson('/api/settings/profile', $otherHeaders)->assertOk();
    }
}
