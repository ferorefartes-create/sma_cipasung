<?php

namespace App\Services;

use App\Models\Guru;
use App\Models\Pengajuan;
use App\Models\Presensi;
use Carbon\CarbonPeriod;
use Illuminate\Validation\ValidationException;

class PresensiService
{
    public function absenMasuk(Guru $guru, ?string $kodeQr = null, string $metodeInput = 'Scan Alat'): Presensi
    {
        $presensi = Presensi::firstOrNew([
            'guru_id' => $guru->id,
            'tanggal' => now()->toDateString(),
        ]);

        if (! $presensi->jam_masuk) {
            $presensi->jam_masuk = now()->format('H:i:s');
        }

        $presensi->status = 'hadir';
        $presensi->metode_input = $metodeInput;

        if ($kodeQr) {
            $presensi->kode_qr = $kodeQr;
        }

        $presensi->save();

        return $presensi;
    }

    public function absenPulang(Guru $guru, ?string $kodeQr = null, string $metodeInput = 'Scan Alat'): Presensi
    {
        $presensi = Presensi::where('guru_id', $guru->id)
            ->whereDate('tanggal', today())
            ->first();

        if (! $presensi || ! $presensi->jam_masuk) {
            throw ValidationException::withMessages([
                'kode_qr' => 'Presensi pulang tidak dapat disimpan sebelum presensi masuk.',
            ]);
        }

        $updates = [
            'kode_qr' => $kodeQr ?: $presensi->kode_qr,
            'metode_input' => $metodeInput,
        ];

        if (! $presensi->jam_pulang) {
            $updates['jam_pulang'] = now()->format('H:i:s');
        }

        $presensi->update($updates);

        return $presensi;
    }

    public function absenDariKartu(string $token, string $jenis = 'masuk'): Presensi
    {
        $guru = Guru::where('token_qr', $token)->where('status', 'aktif')->first();

        if (! $guru) {
            throw ValidationException::withMessages([
                'kode_qr' => 'Kartu QR guru tidak valid atau guru sudah nonaktif.',
            ]);
        }

        $izin = $this->pengajuanDisetujuiHariIni($guru);

        if ($izin) {
            $this->sinkronkanPengajuanDisetujui($izin);

            throw ValidationException::withMessages([
                'kode_qr' => 'Guru ini memiliki pengajuan '.$izin->jenis.' yang sudah disetujui hari ini, sehingga tidak dicatat hadir dari scan alat.',
            ]);
        }

        if ($jenis === 'pulang') {
            return $this->absenPulang($guru, $token);
        }

        return $this->absenMasuk($guru, $token);
    }

    public function sinkronkanPengajuanDisetujui(Pengajuan $pengajuan): void
    {
        foreach (CarbonPeriod::create($pengajuan->tanggal_mulai, $pengajuan->tanggal_selesai) as $tanggal) {
            Presensi::updateOrCreate(
                ['guru_id' => $pengajuan->guru_id, 'tanggal' => $tanggal->toDateString()],
                [
                    'status' => $pengajuan->jenis,
                    'metode_input' => 'Form Web',
                    'keterangan' => $pengajuan->alasan,
                ]
            );
        }
    }

    private function pengajuanDisetujuiHariIni(Guru $guru): ?Pengajuan
    {
        return Pengajuan::where('guru_id', $guru->id)
            ->where('status', 'disetujui')
            ->whereDate('tanggal_mulai', '<=', today())
            ->whereDate('tanggal_selesai', '>=', today())
            ->first();
    }
}
