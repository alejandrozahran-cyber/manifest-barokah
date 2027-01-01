<?php

namespace App\Support;

use App\Models\User;

/**
 * Katalog menu navigasi Manifest. Satu sumber kebenaran untuk:
 * dock HP, sidebar desktop, panel Lainnya, dan pengaturan
 * "Menu Utama" di Settings (per user, dibatasi role).
 *
 * Menu utama maksimal 4 (dock HP: 4 menu + Lainnya). Sisanya
 * otomatis masuk panel Lainnya. Ikon garis tipis, dirender di
 * dalam lingkaran kaca oleh layout.
 */
class MenuCatalog
{
    public const MAX_MAIN = 4;

    /** @return array<string, array{label:string, short:string, route:string, roles:array<int,string>, active:array<int,string>, icon:string}> */
    public static function items(): array
    {
        return [
            'dashboard' => [
                'label' => 'Dashboard', 'short' => 'Beranda', 'route' => 'dashboard',
                'roles' => [User::ROLE_OPERASIONAL], 'active' => ['dashboard'],
                'icon' => '<rect x="3.5" y="3.5" width="7.5" height="7.5" rx="2.2"/><rect x="13" y="3.5" width="7.5" height="7.5" rx="2.2"/><rect x="3.5" y="13" width="7.5" height="7.5" rx="2.2"/><rect x="13" y="13" width="7.5" height="7.5" rx="2.2"/>',
            ],
            'trips' => [
                'label' => 'Daftar Trip', 'short' => 'Trip', 'route' => 'trips.index',
                'roles' => [User::ROLE_OPERASIONAL],
                'active' => ['trips.*', 'seat-maps.*', 'participants.seats.*'],
                'icon' => '<path d="M4 16.5 5.6 7.8A2 2 0 0 1 7.6 6.2h8.8a2 2 0 0 1 2 1.6L20 16.5"/><path d="M3.5 16.5h17v2.2a1.3 1.3 0 0 1-1.3 1.3H4.8a1.3 1.3 0 0 1-1.3-1.3Z"/><circle cx="7.4" cy="13.2" r="1.1" fill="currentColor" stroke="none"/><circle cx="16.6" cy="13.2" r="1.1" fill="currentColor" stroke="none"/>',
            ],
            'guidebooks' => [
                'label' => 'Buku Panduan', 'short' => 'Panduan', 'route' => 'guidebooks.index',
                'roles' => [User::ROLE_OPERASIONAL], 'active' => ['guidebooks.*'],
                'icon' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>',
            ],
            'packages' => [
                'label' => 'Buat Paket', 'short' => 'Paket', 'route' => 'packages.index',
                'roles' => [User::ROLE_OPERASIONAL],
                'active' => ['packages.*', 'vendor-prices.*', 'ai-memories.*'],
                'icon' => '<path d="M12 3v3M12 18v3M3 12h3M18 12h3"/><rect x="7" y="7" width="10" height="10" rx="3"/><circle cx="10" cy="11" r=".6" fill="currentColor"/><circle cx="14" cy="11" r=".6" fill="currentColor"/><path d="M10 14.5c.6.5 1.3.8 2 .8s1.4-.3 2-.8"/>',
            ],
            'keuangan' => [
                'label' => 'Keuangan', 'short' => 'Keuangan', 'route' => 'keuangan.index',
                'roles' => [User::ROLE_OPERASIONAL], 'active' => ['keuangan.*'],
                'icon' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
            ],
            'notifications' => [
                'label' => 'Notifikasi', 'short' => 'Notif', 'route' => 'notifications.index',
                'roles' => [User::ROLE_OPERASIONAL], 'active' => ['notifications.*'],
                'icon' => '<path d="M18 9a6 6 0 1 0-12 0c0 6-2.5 7-2.5 7h17S18 15 18 9"/><path d="M10 20a2.2 2.2 0 0 0 4 0"/>',
            ],
            'invoice' => [
                'label' => 'Invoice Peserta', 'short' => 'Invoice', 'route' => 'invoices.dashboard',
                'roles' => [User::ROLE_OPERASIONAL],
                'active' => ['invoices.dashboard', 'participants.invoice*'],
                'icon' => '<path d="M6 3.5h12V21l-2-1.4-2 1.4-2-1.4L10 21l-2-1.4L6 21Z"/><path d="m9 12.5 2 2 4-4.5"/>',
            ],
            'invoice-advance' => [
                'label' => 'Invoice Lanjutan', 'short' => 'Inv. Lanjut', 'route' => 'invoices.advance.index',
                'roles' => [User::ROLE_OPERASIONAL],
                'active' => ['invoices.advance.index', 'invoices.advance.show', 'invoices.advance.create', 'invoices.advance.edit'],
                'icon' => '<path d="M7 3.5h8L19.5 8v12.5H7Z"/><path d="M15 3.5V8h4.5M10 13h5M10 16.5h5"/>',
            ],
            'penawaran' => [
                'label' => 'Penawaran', 'short' => 'Penawaran', 'route' => 'invoices.advance.estimates.index',
                'roles' => [User::ROLE_OPERASIONAL], 'active' => ['invoices.advance.estimates.*'],
                'icon' => '<path d="M5 4.5h14v15H5Z"/><path d="M8.5 9h7M8.5 12.5h7M8.5 16h4"/>',
            ],
            'trash' => [
                'label' => 'Sampah', 'short' => 'Sampah', 'route' => 'trash.index',
                'roles' => [User::ROLE_OPERASIONAL], 'active' => ['trash.*'],
                'icon' => '<path d="M4.5 6.5h15M9.5 6V4.2A1.2 1.2 0 0 1 10.7 3h2.6a1.2 1.2 0 0 1 1.2 1.2V6M6.5 6.5l.8 12A2 2 0 0 0 9.3 20.4h5.4a2 2 0 0 0 2-1.9l.8-12M10 10.5v6M14 10.5v6"/>',
            ],
            'marketing' => [
                'label' => 'Digital Marketing', 'short' => 'Marketing', 'route' => 'marketing.index',
                'roles' => [User::ROLE_MARKETING], 'active' => ['marketing.index', 'marketing.contents.*'],
                'icon' => '<path d="m3.5 11 14-5.5v13L3.5 13Z"/><path d="M7 13.2V18a2 2 0 0 0 4 0v-3.4"/><path d="M20.5 9.5a4.4 4.4 0 0 1 0 5"/>',
            ],
            'ideas' => [
                'label' => 'Bank Ide', 'short' => 'Ide', 'route' => 'marketing.ideas.index',
                'roles' => [User::ROLE_MARKETING], 'active' => ['marketing.ideas.*'],
                'icon' => '<path d="M9.5 18.5h5M10.5 21h3"/><path d="M12 3a6 6 0 0 1 3.5 10.9c-.7.5-1 1-1 2.1h-5c0-1.1-.3-1.6-1-2.1A6 6 0 0 1 12 3Z"/>',
            ],
            'strategy' => [
                'label' => 'Strategi', 'short' => 'Strategi', 'route' => 'marketing.strategy',
                'roles' => [User::ROLE_MARKETING], 'active' => ['marketing.strategy'],
                'icon' => '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1" fill="currentColor" stroke="none"/>',
            ],
            'report' => [
                'label' => 'Laporan', 'short' => 'Laporan', 'route' => 'marketing.report',
                'roles' => [User::ROLE_MARKETING], 'active' => ['marketing.report*'],
                'icon' => '<path d="M5 20.5h14.5"/><path d="M7.5 20.5v-6M12 20.5V9M16.5 20.5v-9"/>',
            ],
            'tour-leader' => [
                'label' => 'Trip Saya', 'short' => 'Trip Saya', 'route' => 'tour-leader.index',
                'roles' => [User::ROLE_TOUR_LEADER],
                'active' => ['tour-leader.*'],
                'icon' => '<path d="M12 21s-7-5.5-7-11a7 7 0 0 1 14 0c0 5.5-7 11-7 11Z"/><circle cx="12" cy="10" r="2.8"/>',
            ],
            'laporan-trip' => [
                'label' => 'Laporan Trip', 'short' => 'Laporan', 'route' => 'tour-leader-reports.index',
                'roles' => [User::ROLE_TOUR_LEADER, User::ROLE_OWNER, User::ROLE_OPERASIONAL, User::ROLE_MARKETING],
                'active' => ['tour-leader-reports.*'],
                'icon' => '<path d="M7 3.5h7l4 4v13H7Z"/><path d="M14 3.5v4h4M10 12h5M10 15.5h5"/>',
            ],
            'pantau' => [
                'label' => 'Pantau Lapangan', 'short' => 'Pantau', 'route' => 'pantau.index',
                'roles' => [User::ROLE_OWNER, User::ROLE_OPERASIONAL, User::ROLE_MARKETING],
                'active' => ['pantau.*'],
                'icon' => '<path d="M12 21s-7-5.5-7-11a7 7 0 0 1 14 0c0 5.5-7 11-7 11Z"/><circle cx="12" cy="10" r="2.8"/><path d="M4 4.5 7 7M20 4.5 17 7"/>',
            ],
            'sharelock' => [
                'label' => 'Status Sharelock', 'short' => 'Sharelock', 'route' => 'sharelock.index',
                'roles' => [User::ROLE_OPERASIONAL, User::ROLE_MARKETING, User::ROLE_TOUR_LEADER, User::ROLE_OWNER],
                'active' => ['sharelock.*'],
                'icon' => '<path d="M12 21s-7-5.5-7-11a7 7 0 0 1 14 0c0 5.5-7 11-7 11Z"/><circle cx="12" cy="10" r="2.8"/>',
            ],
            'team-chat' => [
                'label' => 'Obrolan Tim', 'short' => 'Chat', 'route' => 'team-chat.index',
                'roles' => [User::ROLE_OPERASIONAL, User::ROLE_MARKETING, User::ROLE_TOUR_LEADER, User::ROLE_OWNER],
                'active' => ['team-chat.*'],
                'icon' => '<path d="M4 5h16v11H9l-5 4V5Z"/><path d="M8 9h8M8 12h5"/>',
            ],
            'settings' => [
                'label' => 'Settings', 'short' => 'Settings', 'route' => 'settings.index',
                'roles' => [User::ROLE_OPERASIONAL, User::ROLE_MARKETING, User::ROLE_TOUR_LEADER, User::ROLE_OWNER],
                'active' => ['settings.*', 'backups.*', 'audit-log.*', 'password.*', 'api-tokens.*', 'reminders.*'],
                'icon' => '<circle cx="12" cy="12" r="3.2"/><path d="M12 2.8v3M12 18.2v3M2.8 12h3M18.2 12h3M5.5 5.5l2.1 2.1M16.4 16.4l2.1 2.1M18.5 5.5l-2.1 2.1M7.6 16.4l-2.1 2.1"/>',
            ],
        ];
    }

    /** Item yang boleh dilihat role user ini, urutan katalog. */
    public static function allowedFor(User $user): array
    {
        $role = $user->normalizedRole();

        // Owner memantau semua menu; tour leader hanya menu
        // lapangannya + settings (dibatasi roles per item).
        return array_filter(
            self::items(),
            fn (array $item) => $role !== null
                && ($role === User::ROLE_OWNER
                    || in_array($role, $item['roles'], true))
        );
    }

    /**
     * Menu utama bawaan per role. Role kosong/tidak dikenal TIDAK
     * dapat menu apa pun (bukan dianggap operasional): layout
     * mengindeks katalog dengan key ini, jadi key di luar katalog
     * role-nya membuat halaman 500 untuk akun role invalid.
     */
    public static function defaultsFor(User $user): array
    {
        return match ($user->normalizedRole()) {
            User::ROLE_MARKETING => ['marketing', 'pantau', 'ideas', 'report'],
            // Operasional (Teh Syifa) sama-sama memantau lokasi
            // tour leader seperti owner, jadi Pantau masuk dock
            // utama; Buku Panduan tetap ada di panel Lainnya.
            User::ROLE_OPERASIONAL => ['dashboard', 'trips', 'pantau', 'packages'],
            User::ROLE_TOUR_LEADER => ['tour-leader', 'laporan-trip', 'sharelock', 'settings'],
            User::ROLE_OWNER => ['pantau', 'dashboard', 'keuangan', 'marketing'],
            default => [],
        };
    }

    /**
     * Menu utama pilihan user (tersimpan di menu_preferences),
     * selalu divalidasi ulang terhadap role: key asing/role lain
     * dibuang, maksimal MAX_MAIN, kosong = bawaan.
     *
     * @return array<int, string>
     */
    public static function mainKeysFor(User $user): array
    {
        $allowed = array_keys(self::allowedFor($user));
        if ($allowed === []) {
            return [];
        }
        $saved = is_array($user->menu_preferences ?? null) ? $user->menu_preferences : [];
        // Preferensi rusak (nested array/objek) dibuang, bukan 500.
        $saved = array_filter($saved, fn ($v) => is_string($v));
        $keys = array_values(array_filter(
            array_unique($saved),
            fn (string $key) => in_array($key, $allowed, true)
        ));

        if ($keys === []) {
            return array_values(array_filter(
                self::defaultsFor($user),
                fn (string $key) => in_array($key, $allowed, true)
            ));
        }

        return array_slice($keys, 0, self::MAX_MAIN);
    }

    /** Sisa menu (panel Lainnya), urutan katalog. */
    public static function moreKeysFor(User $user): array
    {
        return array_values(array_diff(
            array_keys(self::allowedFor($user)),
            self::mainKeysFor($user)
        ));
    }
}
