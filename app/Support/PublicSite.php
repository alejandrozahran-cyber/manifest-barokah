<?php

namespace App\Support;

/** Verified public facts: login copy, package print footer and invoice settings. */
final class PublicSite
{
    public const URL = 'https://manifest.barokahevent.com';

    public const SUMMARY = 'Barokah Manifest adalah aplikasi admin Barokah Tour Indonesia untuk mengelola manifest peserta, kursi, dan invoice.';

    public static function pages(): array
    {
        return [
            '/' => ['title' => 'Barokah Manifest', 'description' => self::SUMMARY],
            '/tentang' => ['title' => 'Tentang', 'description' => 'Informasi tentang aplikasi admin Barokah Manifest.'],
            '/kontak' => ['title' => 'Kontak', 'description' => 'Kontak Barokah Tour Indonesia.'],
            '/ketentuan' => ['title' => 'Ketentuan Penggunaan', 'description' => 'Panduan penggunaan halaman publik dan akses admin.'],
            '/privasi' => ['title' => 'Privasi', 'description' => 'Informasi akses data dan privasi di Barokah Manifest.'],
        ];
    }

    public static function info(): array
    {
        return [
            'name' => 'Barokah Tour Indonesia', 'url' => self::URL.'/',
            'description' => self::SUMMARY,
            'telephone' => '+6285930005544', 'email' => 'admbarokahtour@gmail.com',
            'address' => 'Jl. Bhayangkara Gotong Royong, Gg. Kencana No. 30, Sukabumi',
            'pages' => array_map(fn ($path, $page) => ['url' => self::URL.$path] + $page,
                array_keys(self::pages()), array_values(self::pages())),
        ];
    }

    public static function graph(string $path = '/'): array
    {
        $info = self::info();

        return ['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'Organization', '@id' => self::URL.'/#organization',
                'name' => $info['name'], 'url' => $info['url'],
                'telephone' => $info['telephone'], 'email' => $info['email'],
                'address' => ['@type' => 'PostalAddress', 'streetAddress' => $info['address']],
                'contactPoint' => ['@type' => 'ContactPoint', 'contactType' => 'Kontak',
                    'telephone' => $info['telephone'], 'email' => $info['email']]],
            ['@type' => 'WebSite', '@id' => self::URL.'/#website', 'url' => self::URL.'/',
                'name' => 'Barokah Manifest', 'publisher' => ['@id' => self::URL.'/#organization']],
            ['@type' => 'WebPage', '@id' => self::URL.$path.'#webpage', 'url' => self::URL.$path,
                'name' => self::pages()[$path]['title'], 'description' => self::pages()[$path]['description'],
                'inLanguage' => 'id', 'isPartOf' => ['@id' => self::URL.'/#website'],
                'about' => ['@id' => self::URL.'/#organization']],
        ]];
    }

    public static function markdown(): string
    {
        $text = '# Barokah Manifest'."\n\n".self::SUMMARY."\n\n"
            ."Manifest, kursi, dan invoice dalam satu tempat. Masuk sebagai admin untuk mengelola peserta Barokah Tour Indonesia.\n\n"
            .'[Masuk sebagai Admin]('.self::URL."/login) — akses admin memerlukan login.\n\n## Halaman publik\n\n";
        foreach (self::info()['pages'] as $page) {
            $text .= '- ['.$page['title'].']('.$page['url'].') — '.$page['description']."\n";
        }

        return $text."\n## Kontak\n\n"
            ."- [0859-3000-5544](tel:+6285930005544)\n"
            ."- [admbarokahtour@gmail.com](mailto:admbarokahtour@gmail.com)\n"
            .'- '.self::info()['address']."\n\nData peserta, pembayaran, dan dokumen admin bukan informasi publik.\n";
    }

    public static function tool(): array
    {
        return ['name' => 'public_site_info',
            'description' => 'Mengembalikan informasi kontak dan tautan halaman publik Barokah Manifest. Hanya baca; tanpa data admin atau peserta.',
            'inputSchema' => ['type' => 'object', 'properties' => (object) [], 'additionalProperties' => false],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'openWorldHint' => false]];
    }
}
