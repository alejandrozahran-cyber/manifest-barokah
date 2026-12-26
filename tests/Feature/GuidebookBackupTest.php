<?php
namespace Tests\Feature;
use App\Models\Guidebook;
use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Backup/restore buku panduan + fotonya (audit 26 Des 2026). */
class GuidebookBackupTest extends TestCase
{
    use RefreshDatabase;

    private function pngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=');
    }

    public function test_backup_memuat_guidebooks_dan_fotonya_lalu_restore_konsisten(): void
    {
        $admin = User::create(['name' => 'Admin', 'username' => 'adminuji',
            'email' => 'a@example.test', 'password' => bcrypt('rahasia-uji'), 'role' => 'operasional']);
        File::ensureDirectoryExists(public_path('images/guidebooks'));
        $cover = public_path('images/guidebooks/uji-backup-cover.png');
        $crew = public_path('images/guidebooks/uji-backup-crew.png');
        File::put($cover, $this->pngBytes());
        File::put($crew, $this->pngBytes());
        $g = Guidebook::create(['title' => 'Panduan Backup', 'content' => array_merge(
            Guidebook::defaultContent(),
            ['hotel_name' => 'Hotel Backup',
             'cover_photo_1' => 'images/guidebooks/uji-backup-cover.png',
             'crew_photos' => ['images/guidebooks/uji-backup-crew.png']])]);

        $path = DatabaseBackup::create();
        try {
            $payload = DatabaseBackup::read($path);
            $this->assertArrayHasKey('guidebooks', $payload['data']);
            $this->assertSame('Panduan Backup', $payload['data']['guidebooks'][0]['title']);
            $filePaths = array_column($payload['files'], 'path');
            $this->assertContains('images/guidebooks/uji-backup-cover.png', $filePaths);
            $this->assertContains('images/guidebooks/uji-backup-crew.png', $filePaths);
            $kinds = array_column($payload['files'], 'kind', 'path');
            $this->assertSame('guidebook_photo', $kinds['images/guidebooks/uji-backup-cover.png']);

            // Keadaan berubah total: buku + foto hilang, ada foto yatim.
            $g->delete();
            File::delete([$cover, $crew]);
            $orphan = public_path('images/guidebooks/uji-backup-yatim.png');
            File::put($orphan, $this->pngBytes());
            Guidebook::create(['title' => 'Panduan Lain', 'content' => Guidebook::defaultContent()]);

            $result = DatabaseBackup::restore($path);
            $this->assertSame(1, $result['tables']['guidebooks']);
            $restored = Guidebook::sole();
            $this->assertSame('Panduan Backup', $restored->title);
            $this->assertSame('Hotel Backup', $restored->content['hotel_name']);
            $this->assertFileExists($cover);
            $this->assertFileExists($crew);
            $this->assertFileDoesNotExist($orphan);
        } finally {
            @unlink($path);
            @unlink($path.'.sha256');
            @unlink($path.'.meta.json');
            @unlink($cover);
            @unlink($crew);
            @unlink(public_path('images/guidebooks/uji-backup-yatim.png'));
        }
    }

    public function test_backup_create_menolak_file_melebihi_batas_restore(): void
    {
        User::create(['name' => 'Admin', 'username' => 'adminuji',
            'email' => 'a@example.test', 'password' => bcrypt('rahasia-uji'), 'role' => 'operasional']);
        File::ensureDirectoryExists(public_path('images/guidebooks'));
        $big = public_path('images/guidebooks/uji-backup-besar.png');
        // Satu byte di atas batas per file yang sama dengan restore.
        File::put($big, str_repeat('x', DatabaseBackup::MAX_FILE_BYTES + 1));
        Guidebook::create(['title' => 'Panduan Besar', 'content' => array_merge(
            Guidebook::defaultContent(),
            ['hotel_photo' => 'images/guidebooks/uji-backup-besar.png'])]);
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessageMatches('/melebihi batas/');
            DatabaseBackup::create();
        } finally {
            @unlink($big);
        }
    }
}
