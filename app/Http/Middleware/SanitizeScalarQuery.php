<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Query string berbentuk array (?q[]=x, ?month[]=2026-12) pada
 * parameter skalar membuat cast (string)/tipe ?string melempar
 * TypeError/warning (500). Parameter query yang dikenal skalar
 * diratakan ke nilai skalar pertama (atau dibuang bila tidak ada),
 * jadi filter yang rusak diperlakukan seperti tidak diisi.
 */
class SanitizeScalarQuery
{
    private const SCALAR_KEYS = [
        'q', 'invoice_q', 'search', 'status', 'category', 'type',
        'month', 'platform', 'date', 'page', 'per_page', 'limit',
        'offset', 'trip_id', 'manual_invoice_id', 'template', 'low',
        'embed',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $query = $request->query();
        $changed = false;
        foreach (self::SCALAR_KEYS as $key) {
            if (! array_key_exists($key, $query) || ! is_array($query[$key])) {
                continue;
            }
            $scalar = null;
            array_walk_recursive($query[$key], function ($value) use (&$scalar) {
                if ($scalar === null && is_scalar($value)) {
                    $scalar = (string) $value;
                }
            });
            if ($scalar === null) {
                unset($query[$key]);
            } else {
                $query[$key] = $scalar;
            }
            $changed = true;
        }
        if ($changed) {
            $request->query->replace($query);
        }

        return $next($request);
    }
}
