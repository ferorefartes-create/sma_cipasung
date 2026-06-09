<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PresensiService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TerminalScanController extends Controller
{
    public function store(Request $request, PresensiService $presensiService)
    {
        $data = $request->validate([
            'kode_qr' => ['required', 'string', 'max:500'],
            'jenis_scan' => ['required', 'in:masuk,pulang'],
        ]);

        try {
            $presensi = $presensiService->absenDariKartu($this->extractToken($data['kode_qr']), $data['jenis_scan']);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $exception->validator->errors()->first('kode_qr'),
                ], 422);
            }

            return back()->withErrors($exception->errors());
        }

        $message = $data['jenis_scan'] === 'pulang'
            ? $presensi->guru->nama.' berhasil scan pulang pukul '.$presensi->jam_pulang.'.'
            : $presensi->guru->nama.' berhasil scan masuk pukul '.$presensi->jam_masuk.'.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'speech' => $data['jenis_scan'] === 'pulang'
                    ? 'Terima kasih Bapak dan Ibu. Presensi pulang berhasil.'
                    : 'Terima kasih Bapak atau Ibu. Presensi masuk berhasil.',
                'jenis_scan' => $data['jenis_scan'],
                'guru' => $presensi->guru->nama,
                'jam_masuk' => $presensi->jam_masuk,
                'jam_pulang' => $presensi->jam_pulang,
            ]);
        }

        return back()->with('success', $message);
    }

    private function extractToken(string $value): string
    {
        $path = parse_url($value, PHP_URL_PATH);

        return trim($path ? basename($path) : $value);
    }
}
