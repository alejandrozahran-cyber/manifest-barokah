@extends('layouts.app')
@section('title','Audit Log')
@section('content')
<span class="eyebrow">Keamanan</span>
<h1>Audit Log</h1>
<p class="muted">Catatan aksi penting admin: pembayaran, refund, reschedule, pengaturan invoice, backup, dan ganti password.</p>
<div class="card">
@forelse($logs as $log)
<div class="list-row">
    <div class="row between">
        <strong>{{ $log->summary }}</strong>
        <span class="muted">{{ $log->created_at?->format('d M Y H:i') }}</span>
    </div>
    <div class="muted">{{ $log->user_name ?? 'Sistem' }} • {{ $log->action }}{{ $log->subject_type ? ' • '.$log->subject_type.' #'.$log->subject_id : '' }}{{ $log->ip_address ? ' • '.$log->ip_address : '' }}</div>
    @if (! empty($log->details))
    <details><summary class="muted" style="cursor:pointer">Detail perubahan</summary>
        <pre class="muted" style="white-space:pre-wrap;word-break:break-word">{{ json_encode($log->details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
    </details>
    @endif
</div>
@empty
<p class="muted">Belum ada catatan audit.</p>
@endforelse
</div>
{{ $logs->links() }}
@endsection
