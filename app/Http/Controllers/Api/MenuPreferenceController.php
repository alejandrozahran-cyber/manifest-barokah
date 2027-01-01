<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\SettingsController;
use App\Support\MenuCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MenuPreferenceController extends SettingsController
{
    public function apiIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasValidRole(), 403);

        return response()->json([
            'data' => [
                'role' => $user->normalizedRole(),
                'items' => collect(MenuCatalog::allowedFor($user))
                    ->map(fn (array $item, string $key) => [
                        'key' => $key, 'label' => $item['label'], 'short' => $item['short'],
                    ])->values()->all(),
                'main_keys' => MenuCatalog::mainKeysFor($user),
                'defaults' => MenuCatalog::defaultsFor($user),
                'customized' => is_array($user->menu_preferences) && $user->menu_preferences !== [],
                'max_main' => MenuCatalog::MAX_MAIN,
            ],
        ]);
    }

    public function apiUpdate(Request $request): JsonResponse
    {
        $this->persistMenu($request);

        return $this->apiIndex($request);
    }

    public function apiReset(Request $request): JsonResponse
    {
        $this->clearMenu($request);

        return $this->apiIndex($request);
    }
}
