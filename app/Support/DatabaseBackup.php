<?php
namespace App\Support;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
class DatabaseBackup {
    public static function directory(): string { return storage_path('app/backups'); }
    public static function create(): string {
        File::ensureDirectoryExists(self::directory());
        $stamp = now()->format('Ymd-His');
        $conn = config('database.default');
        $dbPath = config("database.connections.$conn.database");
        if ($conn==='sqlite' && $dbPath && $dbPath!==':memory:' && File::exists($dbPath)) {
            $target = self::directory()."/barokah-manifest-$stamp.sqlite";
            File::copy($dbPath,$target);
        } else {
            $target = self::directory()."/barokah-manifest-$stamp.json";
            $data=[];
            foreach(['trips','participants','payments','participant_histories'] as $table){
                try { $data[$table]=DB::table($table)->get(); } catch(\Throwable $e){ $data[$table]=[]; }
            }
            File::put($target,json_encode(['app'=>'Barokah Manifest','created_at'=>now()->toIso8601String(),'data'=>$data],JSON_PRETTY_PRINT));
        }
        self::prune();
        return $target;
    }
    public static function prune(int $keep=12): void {
        $files = collect(File::files(self::directory()))->sortByDesc(fn($f)=>$f->getMTime())->values();
        foreach($files->slice($keep) as $f) File::delete($f->getPathname());
    }
    public static function list(): array {
        if(!File::exists(self::directory())) return [];
        return collect(File::files(self::directory()))->sortByDesc(fn($f)=>$f->getMTime())
            ->map(fn($f)=>['name'=>$f->getFilename(),'size'=>$f->getSize(),'modified'=>date('d M Y H:i',$f->getMTime())])->values()->all();
    }
}
