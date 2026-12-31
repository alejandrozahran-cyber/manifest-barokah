<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureRole;
use App\Support\PublicSite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicSiteController extends Controller
{
    public function home(Request $request): Response
    {
        $links = '<'.PublicSite::URL.'/llms.txt>; rel="describedby"; type="text/markdown", '
            .'<'.PublicSite::URL.'/>; rel="alternate"; type="text/markdown"';
        // Negotiate only the fixed public representation, never admin data.
        if ($request->prefers(['text/html', 'text/markdown']) === 'text/markdown') {
            $response = response(PublicSite::markdown(), 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
        } elseif ($request->user()) {
            $response = app(EnsureRole::class)->handle($request,
                fn () => response(app(DashboardController::class)->index()), 'operasional');
        } else {
            $response = response()->view('auth.login', ['publicPage' => PublicSite::pages()['/'], 'publicPath' => '/']);
        }
        $response->headers->set('Link', $links);
        $response->setVary(['Accept', 'Cookie']);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function page(Request $request): Response
    {
        $path = '/'.$request->path();

        return response()->view('public.page', [
            'publicPage' => PublicSite::pages()[$path], 'publicPath' => $path,
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function sitemap(): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        // Content modification time, not the date of every crawl.
        $lastmod = gmdate('Y-m-d', max(filemtime(app_path('Support/PublicSite.php')),
            filemtime(resource_path('views/public/page.blade.php')),
            filemtime(resource_path('views/auth/login.blade.php'))));
        foreach (PublicSite::pages() as $path => $page) {
            $xml .= '<url><loc>'.PublicSite::URL.$path.'</loc><lastmod>'.$lastmod.'</lastmod></url>';
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function llms(): Response
    {
        return response(PublicSite::markdown(), 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }

    public function card(): Response
    {
        return response()->json([
            'name' => 'Barokah Manifest Public Information', 'version' => '1.0.0',
            'description' => 'Stateless, read-only MCP endpoint for fixed public site information only.',
            'endpoint' => PublicSite::URL.'/mcp', 'transport' => 'streamable-http',
            'protocolVersion' => '2025-03-26', 'capabilities' => ['tools' => (object) []],
            'tools' => [PublicSite::tool()],
        ]);
    }

    public function mcp(Request $request): Response
    {
        // MCP requires Origin validation; this endpoint never uses the caller's account.
        if ($request->headers->has('Origin') && $request->header('Origin') !== PublicSite::URL) {
            return response()->json(['error' => 'Origin not allowed'], 403);
        }
        if (strlen($request->getContent()) > 8192) {
            return response()->json(['error' => 'Request too large'], 413);
        }
        $rpc = json_decode($request->getContent(), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->rpcError(null, -32700, 'Parse error');
        }
        if (! is_array($rpc) || ($rpc['jsonrpc'] ?? null) !== '2.0' || ! is_string($rpc['method'] ?? null)
            || (isset($rpc['id']) && ! is_string($rpc['id']) && ! is_int($rpc['id']))) {
            return $this->rpcError(null, -32600, 'Invalid Request');
        }
        if (! array_key_exists('id', $rpc)) {
            return response('', 202);
        }
        $id = $rpc['id'];
        $params = $rpc['params'] ?? [];
        if (! is_array($params)) {
            return $this->rpcError($id, -32602, 'Invalid params');
        }
        $result = match ($rpc['method']) {
            'initialize' => ['protocolVersion' => '2025-03-26', 'capabilities' => ['tools' => (object) []],
                'serverInfo' => ['name' => 'Barokah Manifest Public Information', 'version' => '1.0.0']],
            'ping' => (object) [],
            'tools/list' => ['tools' => [PublicSite::tool()]],
            'tools/call' => ($params['name'] ?? null) === 'public_site_info'
                && in_array($params['arguments'] ?? [], [[], (object) []], true)
                ? ['content' => [['type' => 'text', 'text' => json_encode(PublicSite::info(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]]]
                : null,
            default => null,
        };
        if ($result === null) {
            return $this->rpcError($id, $rpc['method'] === 'tools/call' ? -32602 : -32601,
                $rpc['method'] === 'tools/call' ? 'Unknown tool or invalid arguments' : 'Method not found');
        }

        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    private function rpcError(mixed $id, int $code, string $message): Response
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => compact('code', 'message')]);
    }
}
