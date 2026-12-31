<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PublicSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicAgentReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_home_metadata_schema_links_and_webmcp(): void
    {
        $response = $this->get('/')->assertOk()->assertHeader('X-Robots-Tag', 'index, follow')
            ->assertSee('<title>Barokah Manifest — Barokah Tour Indonesia</title>', false)
            ->assertSee('<link rel="canonical" href="'.PublicSite::URL.'/">', false)
            ->assertSee('name="description"', false)->assertSee('public-webmcp.js', false)
            ->assertSee('tel:+6285930005544', false)->assertSee('mailto:admbarokahtour@gmail.com', false);
        foreach (array_keys(PublicSite::pages()) as $path) {
            $response->assertSee('href="'.$path.'"', false);
        }
        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $response->getContent(), $matches);
        $schema = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['Organization', 'WebSite', 'WebPage'], array_column($schema['@graph'], '@type'));
        $this->assertSame(PublicSite::info()['telephone'], $schema['@graph'][0]['telephone']);
        $this->assertArrayNotHasKey('sameAs', $schema['@graph'][0]);
        $this->assertStringContainsString('<'.PublicSite::URL.'/llms.txt>; rel="describedby"; type="text/markdown"', $response->headers->get('Link'));
        $script = file_get_contents(public_path('js/public-webmcp.js'));
        foreach (['navigator.modelContext', 'context.registerTool(', 'inputSchema:', 'execute:', 'typeof context.registerTool', 'public_site_info'] as $needle) {
            $this->assertStringContainsString($needle, $script);
        }
    }

    public function test_markdown_negotiation_and_html_preferences(): void
    {
        $response = $this->get('/', ['Accept' => 'text/markdown'])->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertHeader('X-Robots-Tag', 'index, follow')->assertSee('# Barokah Manifest', false)
            ->assertDontSee('<html', false);
        $this->assertContains('Accept', $response->getVary());
        $this->assertContains('Cookie', $response->getVary());
        $this->assertStringContainsString('rel="alternate"; type="text/markdown"', $response->headers->get('Link'));
        $this->get('/', ['Accept' => 'text/markdown;q=0, text/html'])->assertOk()->assertSee('<html', false);
        $this->get('/', ['Accept' => '*/*'])->assertOk()->assertSee('<html', false);
    }

    public function test_sitemap_and_llms_only_list_canonical_public_pages(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);
        $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $xml->getNamespaces()['']);
        $this->assertSame(array_map(fn ($path) => PublicSite::URL.$path, array_keys(PublicSite::pages())),
            array_map(fn ($url) => (string) $url->loc, iterator_to_array($xml->url, false)));
        foreach ($xml->url as $url) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $url->lastmod);
        }
        $llms = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertSee('# Barokah Manifest', false)->assertSee(PublicSite::SUMMARY);
        foreach (PublicSite::pages() as $path => $page) {
            $llms->assertSee('['.$page['title'].']('.PublicSite::URL.$path.')', false);
            $this->get($path)->assertOk();
        }
        foreach (['/api/', '/storage/', '/denah/', '/settings', '/login'] as $private) {
            $response->assertDontSee($private, false);
        }
    }

    public function test_robots_preserves_private_exclusions_but_allows_public_pages(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Content-Signal: search=yes, ai-train=no', $robots);
        $this->assertStringContainsString('Sitemap: '.PublicSite::URL.'/sitemap.xml', $robots);
        $this->assertStringContainsString('Disallow: /', $robots);
        foreach (array_keys(PublicSite::pages()) as $path) {
            $this->assertStringContainsString('Allow: '.$path.'$', $robots);
        }
        // All five named agents use this wildcard group (no overriding bot blocks).
        $this->assertSame(1, substr_count($robots, 'User-agent:'));
        $this->assertStringContainsString('User-agent: *', $robots);
    }

    public function test_server_card_and_real_read_only_mcp_endpoint(): void
    {
        $card = $this->get('/.well-known/mcp/server-card.json')->assertOk()
            ->assertJsonPath('endpoint', PublicSite::URL.'/mcp')->assertJsonPath('version', '1.0.0');
        $this->assertSame(['tools'], array_keys($card->json('capabilities')));
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => []])
            ->assertOk()->assertJsonPath('result.protocolVersion', '2025-03-26');
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])
            ->assertOk()->assertJsonPath('result.tools.0.name', 'public_site_info');
        $call = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call',
            'params' => ['name' => 'public_site_info', 'arguments' => (object) []]])->assertOk();
        $this->assertSame(PublicSite::info(), json_decode($call->json('result.content.0.text'), true));
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call',
            'params' => ['name' => 'delete_participant']])->assertJsonPath('error.code', -32602);
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call',
            'params' => ['name' => 'public_site_info', 'arguments' => ['secret' => true]]])->assertJsonPath('error.code', -32602);
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 6, 'method' => 'unknown'])->assertJsonPath('error.code', -32601);
        $this->postJson('/mcp', [])->assertJsonPath('error.code', -32600);
    }

    public function test_authenticated_home_behavior_and_private_routes_are_preserved(): void
    {
        $this->get('/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/daftar-trip')->assertRedirect('/login');
        $operational = User::create(['name' => 'Test Operations', 'username' => 'test-operations',
            'email' => 'operations@example.test', 'password' => bcrypt('test-only-password'), 'role' => 'operasional']);
        $this->actingAs($operational)->get('/')->assertOk()->assertSee('Dashboard')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->actingAs($operational)->get('/', ['Accept' => 'text/markdown'])->assertOk()
            ->assertDontSee('Ringkasan operasional')->assertSee('# Barokah Manifest', false);
        $marketing = User::create(['name' => 'Test Marketing', 'username' => 'test-marketing',
            'email' => 'marketing@example.test', 'password' => bcrypt('test-only-password'), 'role' => 'marketing']);
        $this->actingAs($marketing)->get('/')->assertRedirect(route('marketing.index'));
    }
}
