<?php
namespace App\Http\Controllers;
use App\Models\Participant;
use App\Models\Trip;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParticipantImportController extends Controller
{
    public function template(Trip $trip): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output','w'); fwrite($out,"\xEF\xBB\xBF");
            fputcsv($out,['nama','whatsapp','jumlah','titik_kumpul','sumber_lead']);
            fputcsv($out,['Contoh Nama','081234567890',2,'Bundaran Sukaraja','Instagram']);
            fclose($out);
        },'template-import-peserta.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    public function preview(Request $request, Trip $trip): View
    {
        $request->validate(['file'=>['required','file','max:5120']]);
        $path = $request->file('file')->getRealPath();
        $rows = []; $importErrors = [];
        $handle = fopen($path,'r');
        $first = fgets($handle); rewind($handle);
        $delimiter = substr_count($first,';') > substr_count($first,',') ? ';' : ',';
        $header = fgetcsv($handle,0,$delimiter);
        $header = array_map(fn($h)=>strtolower(trim(str_replace("\xEF\xBB\xBF",'',(string)$h))), $header ?: []);
        $idx = fn($names)=>collect($names)->map(fn($n)=>array_search($n,$header,true))->first(fn($v)=>$v!==false);
        $iNama=$idx(['nama','name']); $iWa=$idx(['whatsapp','wa','no_whatsapp','nomor_wa']);
        $iJml=$idx(['jumlah','pax','jumlah_orang']); $iTitik=$idx(['titik_kumpul','meeting_point','titik kumpul']);
        $iSumber=$idx(['sumber_lead','sumber','lead_source']);
        if ($iNama===false || $iWa===false) {
            fclose($handle);
            return view('trips.import-preview',['trip'=>$trip,'rows'=>[],'importErrors'=>['Header CSV wajib berisi kolom nama dan whatsapp. Unduh template untuk contoh.']]);
        }
        $existing = $trip->participants->map(fn($p)=>preg_replace('/\D+/','',$p->whatsapp))->all();
        $seen=[]; $line=1;
        while (($cols=fgetcsv($handle,0,$delimiter))!==false) {
            $line++;
            if (count(array_filter($cols,fn($c)=>trim((string)$c)!==''))===0) continue;
            $nama=trim((string)($cols[$iNama]??'')); $wa=trim((string)($cols[$iWa]??''));
            $jumlah=$iJml!==false ? (int)($cols[$iJml]??1) : 1;
            $titik=$iTitik!==false ? trim((string)($cols[$iTitik]??'')) : '';
            $sumber=$iSumber!==false ? trim((string)($cols[$iSumber]??'')) : 'Lainnya';
            if (!in_array($sumber,Participant::LEAD_SOURCES,true)) $sumber='Lainnya';
            $rowErr=[];
            if ($nama==='') $rowErr[]='nama kosong';
            $waDigits=preg_replace('/\D+/','',$wa);
            if (strlen($waDigits)<9) $rowErr[]='nomor WhatsApp tidak valid';
            if ($jumlah<1) $rowErr[]='jumlah minimal 1';
            $norm=str_starts_with($waDigits,'62') ? '0'.substr($waDigits,2) : $waDigits;
            $existingNorm=array_map(fn($n)=>str_starts_with($n,'62')?'0'.substr($n,2):$n,$existing);
            if (in_array($norm,$existingNorm,true)) $rowErr[]='nomor WA sudah ada di trip ini (duplikat)';
            if (in_array($norm,$seen,true)) $rowErr[]='nomor WA duplikat di file ini';
            $seen[]=$norm;
            $rows[]=['line'=>$line,'name'=>$nama,'whatsapp'=>$wa,'pax'=>max(1,$jumlah),'meeting_point'=>$titik?:null,'lead_source'=>$sumber,'errors'=>$rowErr];
            foreach($rowErr as $e) $importErrors[]="Baris $line: $e";
        }
        fclose($handle);
        Session::put('import_rows_'.$trip->id, array_values(array_filter($rows,fn($r)=>empty($r['errors']))));
        return view('trips.import-preview',['trip'=>$trip,'rows'=>$rows,'importErrors'=>$importErrors]);
    }

    public function store(Trip $trip)
    {
        $rows = Session::pull('import_rows_'.$trip->id,[]);
        $count=0;
        foreach($rows as $r){
            $dup=$trip->participants()->where('whatsapp',$r['whatsapp'])->exists();
            if($dup) continue;
            $trip->participants()->create(['name'=>$r['name'],'whatsapp'=>$r['whatsapp'],'pax'=>$r['pax'],'meeting_point'=>$r['meeting_point'],'lead_source'=>$r['lead_source']]);
            $count++;
        }
        return redirect()->route('trips.show',$trip)->with('success',"$count peserta berhasil diimport dari CSV.");
    }
}
