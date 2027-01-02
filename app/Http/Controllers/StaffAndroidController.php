<?php

namespace App\Http\Controllers;

use App\Support\StaffAndroidRelease;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class StaffAndroidController extends Controller
{
    public function index(Request $request, StaffAndroidRelease $release): Response
    {
        abort_unless($request->user()?->hasValidRole(), 403);

        return response()->view('staff-android.index', [
            'release' => $release->verified(),
        ]);
    }

    public function download(Request $request, StaffAndroidRelease $release): HttpResponse
    {
        abort_unless($request->user()?->hasValidRole(), 403);

        $artifact = $release->verified(! $request->isMethod('HEAD'));
        if ($artifact === null) {
            return response()->view('staff-android.index', ['release' => null], 404);
        }

        $filename = 'My-Team-Barokah-'.$artifact['version'].'-'.$artifact['version_code'].'.apk';
        $headers = [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Content-Length' => (string) $artifact['size'],
            'Accept-Ranges' => 'none',
        ];

        if ($request->isMethod('HEAD')) {
            return response('', 200, $headers + ['Content-Disposition' => 'attachment; filename="'.$filename.'"']);
        }

        $stream = $artifact['stream'];
        abort_unless(is_resource($stream), 503);

        return response()->streamDownload(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $filename, $headers);
    }
}
