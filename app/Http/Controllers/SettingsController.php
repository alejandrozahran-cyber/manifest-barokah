<?php

namespace App\Http\Controllers;

use App\Support\MenuCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings: rumah untuk menu yang jarang dibuka — Audit Log,
 * Cadangan Data, Sesi Perangkat, Reminder H-5, Ganti Password —
 * plus pengaturan Menu Utama per user (dock HP + sidebar).
 * Item operasional hanya ditampilkan untuk role operasional;
 * rute tujuannya sendiri tetap dijaga middleware role.
 */
class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('settings.index', [
            'menuItems' => MenuCatalog::allowedFor($user),
            'mainMenuKeys' => MenuCatalog::mainKeysFor($user),
            'maxMainMenu' => MenuCatalog::MAX_MAIN,
        ]);
    }

    /** Simpan pilihan menu utama user ini saja. */
    public function updateMenu(Request $request): RedirectResponse
    {
        $this->persistMenu($request);

        return back()->with('success', 'Menu utama tersimpan. Dock & sidebar langsung mengikuti pilihanmu.');
    }

    /** Inti validasi urutan katalog dan role, dipakai web serta API. */
    protected function persistMenu(Request $request): void
    {
        $user = $request->user();
        abort_unless($user->hasValidRole(), 403);
        $allowed = array_keys(MenuCatalog::allowedFor($user));

        $data = $request->validate([
            'menu' => ['required', 'array', 'min:1', 'max:'.MenuCatalog::MAX_MAIN],
            'menu.*' => ['string', Rule::in($allowed)],
        ], [
            'menu.required' => 'Pilih minimal 1 menu utama ya.',
            'menu.max' => 'Menu utama maksimal '.MenuCatalog::MAX_MAIN.' supaya dock tetap rapi. Sisanya otomatis masuk Lainnya.',
        ]);

        $keys = array_values(array_filter(
            $allowed,
            fn (string $key) => in_array($key, $data['menu'], true)
        ));

        $user->forceFill(['menu_preferences' => $keys])->save();
    }

    /** Kembalikan menu utama ke bawaan role. */
    public function resetMenu(Request $request): RedirectResponse
    {
        $this->clearMenu($request);

        return back()->with('success', 'Menu utama dikembalikan ke bawaan.');
    }

    protected function clearMenu(Request $request): void
    {
        abort_unless($request->user()->hasValidRole(), 403);
        $request->user()->forceFill(['menu_preferences' => null])->save();
    }
}
