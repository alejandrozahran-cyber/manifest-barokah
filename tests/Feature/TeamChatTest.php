<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use App\Support\DatabaseBackup;
use App\Support\TeamChatMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TeamChatTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        foreach (DB::table('team_chat_messages')->whereNotNull('media_name')->pluck('media_name') as $name) {
            if ($path = TeamChatMedia::path($name)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    private function headers(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    private function group(array $actor, array $members): int
    {
        return $this->postJson('/api/team-chat/groups', ['name' => 'Tim Uji', 'client_id' => (string) Str::uuid(), 'members' => $members], $actor)->assertCreated()->json('id');
    }

    private function snap(int $group, array $auth, string $kind): int
    {
        $image = UploadedFile::fake()->image('snap.jpg', 40, 40);

        return $this->withHeaders($auth)->post('/api/team-chat/groups/'.$group.'/messages', ['client_id' => (string) Str::uuid(), 'kind' => $kind, 'photo' => $image], ['Accept' => 'application/json'])->assertCreated()->json('id');
    }

    public function test_memberships_role_and_message_deduplication(): void
    {
        $a = User::factory()->operasional()->create();
        $b = User::factory()->tourLeader()->create();
        $c = User::factory()->owner()->create();
        $d = User::factory()->marketing()->create();
        $ha = $this->headers($a);
        $hb = $this->headers($b);
        $hc = $this->headers($c);
        $hd = $this->headers($d);
        $this->getJson('/api/team-chat/groups')->assertUnauthorized();
        $group = $this->group($ha, [$b->id]);
        $base = '/api/team-chat/groups/'.$group;
        $this->getJson($base, $hc)->assertNotFound();
        $this->getJson($base.'/messages', $hd)->assertNotFound();
        $this->getJson('/api/team-chat/groups', $hc)->assertJsonCount(0, 'data');
        $body = ['kind' => 'text', 'body' => '<script>tes</script>', 'client_id' => (string) Str::uuid()];
        $first = $this->postJson($base.'/messages', $body, $ha)->assertCreated()->json('id');
        $this->postJson($base.'/messages', $body, $ha)->assertCreated()->assertJsonPath('id', $first);
        $this->assertDatabaseCount('team_chat_messages', 1);
        $this->getJson($base.'/messages', $hb)->assertOk()->assertJsonPath('data.0.body', '<script>tes</script>');
        $this->getJson('/api/team-chat/groups', $hb)->assertJsonPath('data.0.unread', 1);
        $this->postJson($base.'/read', ['last_id' => $first], $hb)->assertOk();
        $this->getJson('/api/team-chat/groups', $hb)->assertJsonPath('data.0.unread', 0);
        $this->putJson($base.'/members', ['members' => [$c->id]], $hb)->assertForbidden();
        $this->putJson($base.'/members', ['members' => [$c->id, $d->id]], $ha)->assertOk();
        $this->getJson($base.'/messages', $hb)->assertNotFound();
        $this->getJson($base.'/messages', $hc)->assertJsonCount(0, 'data');
        $this->postJson($base.'/messages', ['kind' => 'text', 'body' => 'Owner chat', 'client_id' => (string) Str::uuid()], $hc)->assertCreated();
        $this->getJson($base.'/messages', $hd)->assertJsonPath('data.0.body', 'Owner chat');
        $this->putJson($base.'/members', ['members' => [$b->id, $c->id, $d->id]], $ha)->assertOk();
        $this->getJson($base.'/messages', $hb)->assertJsonCount(0, 'data');
    }

    public function test_snap_once_per_recipient_and_expiry_with_no_replay(): void
    {
        $a = User::factory()->operasional()->create();
        $b = User::factory()->tourLeader()->create();
        $c = User::factory()->marketing()->create();
        $d = User::factory()->owner()->create();
        $ha = $this->headers($a);
        $hb = $this->headers($b);
        $hc = $this->headers($c);
        $hd = $this->headers($d);
        $group = $this->group($ha, [$b->id, $c->id]);
        $base = '/api/team-chat/groups/'.$group;
        $once = $this->snap($group, $ha, 'once');
        $path = $base.'/snaps/'.$once;
        $this->getJson($base.'/messages', $hb)->assertJsonPath('data.0.can_open', true)->assertJsonMissingPath('data.0.media_name');
        $this->postJson($path, [], $hd)->assertNotFound();
        $this->postJson($path, [], $ha)->assertNotFound();
        $this->post($path, [], $hb + ['Idempotency-Key' => 'same-snap-once'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->postJson($path, [], $hb + ['Idempotency-Key' => 'same-snap-once'])->assertStatus(410);
        $this->post($path, [], $hc)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->postJson($path, [], $hc)->assertStatus(410);
        $this->getJson($base.'/messages', $hb)->assertJsonPath('data.0.can_open', false)->assertJsonPath('data.0.opened', true);
        $this->assertSame(1, TeamChatMedia::prune());
        $this->assertNull(DB::table('team_chat_messages')->where('id', $once)->value('media_name'));
        $day = $this->snap($group, $ha, 'snap24');
        $dayPath = $base.'/snaps/'.$day;
        $r1 = $this->post($dayPath, [], $hb)->assertOk();
        $r2 = $this->post($dayPath, [], $hb)->assertOk();
        $this->assertSame($r1->getContent(), $r2->getContent());
        $this->assertStringContainsString('no-store', $r1->headers->get('Cache-Control'));
        $this->putJson($base.'/members', ['members' => [$b->id, $d->id]], $ha)->assertOk();
        $this->postJson($dayPath, [], $hc)->assertNotFound();
        $this->postJson($dayPath, [], $hd)->assertNotFound();
        $file = DB::table('team_chat_messages')->where('id', $day)->value('media_name');
        $this->assertNotNull(TeamChatMedia::path($file));
        [$backup] = DatabaseBackup::exportTables();
        $saved = collect($backup['team_chat_messages'])->firstWhere('id', $day);
        $this->assertArrayNotHasKey('media_name', $saved);
        $this->assertArrayNotHasKey('media_mime', $saved);
        $this->assertNull($saved['body']);
        $this->travel(25)->hours();
        $this->postJson($dayPath, [], $hb)->assertStatus(410);
        $this->assertSame(1, TeamChatMedia::prune());
        $this->assertNull(TeamChatMedia::path($file));
        $this->assertNull(DB::table('team_chat_messages')->where('id', $day)->value('media_name'));
    }

    public function test_web_and_api_share_same_chat_without_public_snap_links(): void
    {
        $a = User::factory()->operasional()->create();
        $b = User::factory()->marketing()->create();
        $ha = $this->headers($a);
        $group = $this->group($ha, [$b->id]);
        $this->actingAs($b)->get('/team-chat')->assertOk()->assertSee('Obrolan Tim');
        $path = '/team-chat/groups/'.$group.'/messages';
        $this->actingAs($b)->postJson($path, ['kind' => 'text', 'body' => 'Pesan web uji', 'client_id' => (string) Str::uuid()])->assertCreated();
        auth()->forgetGuards();
        $this->getJson('/api/team-chat/groups/'.$group.'/messages', $ha)->assertOk()->assertJsonPath('data.0.body', 'Pesan web uji');
    }
}
