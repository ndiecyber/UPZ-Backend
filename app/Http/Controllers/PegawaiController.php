<?php

namespace App\Http\Controllers;

use App\Models\Pegawai;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PegawaiController extends Controller
{
    /**
     * POST /api/public/pegawai/lookup
     * Pencarian aman data pegawai UNSIL berdasarkan kombinasi tepat NIP + Tanggal Lahir
     * untuk mengisi otomatis formulir pendaftaran Muzakki UNSIL.
     */
    public function publicLookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nip'           => 'required|string|max:30',
            'tanggal_lahir' => 'required|date_format:Y-m-d',
        ]);

        $cleanNip = preg_replace('/\D/', '', $validated['nip']) ?? '';
        if (strlen($cleanNip) < 8) {
            return response()->json([
                'message' => 'Format NIP tidak valid.',
            ], 422);
        }

        $pegawai = Pegawai::where('nip', $cleanNip)->first();

        $inputDate = $validated['tanggal_lahir'];
        $inputDateDigits = str_replace('-', '', $inputDate);
        $storedDate = $pegawai?->tanggal_lahir?->format('Y-m-d');
        $nipPrefix = substr($cleanNip, 0, 8);

        $isMatch = $pegawai !== null && (
            ($storedDate !== null && $storedDate === $inputDate) ||
            ($nipPrefix === $inputDateDigits)
        );

        if (!$isMatch) {
            return response()->json([
                'message' => 'Kombinasi NIP dan Tanggal Lahir tidak ditemukan dalam data kepegawaian UNSIL. Pastikan data yang dimasukkan sudah sesuai.',
            ], 404);
        }

        return response()->json([
            'data' => [
                'id'                             => $pegawai->id,
                'nip'                            => $pegawai->nip,
                'nik'                            => $pegawai->nik,
                'nama'                           => $pegawai->nama,
                'status_kepegawaian'             => $pegawai->status_kepegawaian,
                'kategori'                       => $pegawai->kategori,
                'fakultas'                       => $pegawai->fakultas,
                'kode_fakultas'                  => $pegawai->kode_fakultas,
                'unit_kerja'                     => $pegawai->unit_kerja,
                'jabatan'                        => $pegawai->jabatan,
                'pangkat'                        => $pegawai->pangkat,
                'golongan'                       => $pegawai->golongan,
                'jenis_kelamin'                  => $pegawai->jenis_kelamin,
                'tempat_lahir'                   => $pegawai->tempat_lahir,
                'tanggal_lahir'                  => $storedDate ?? $inputDate,
                'no_hp'                          => $pegawai->no_hp,
                'email'                          => $pegawai->email,
                'alamat_lengkap'                 => $pegawai->alamat_lengkap,
                'gaji_pokok'                     => (int) $pegawai->gaji_pokok,
                'tunjangan_fungsional'           => (int) $pegawai->tunjangan_fungsional,
                'tunjangan_profesi'              => (int) $pegawai->tunjangan_profesi,
                'tunjangan_jabatan_struktural'   => (int) $pegawai->tunjangan_jabatan_struktural,
                'tunjangan_dosen_tugas_tambahan' => (int) $pegawai->tunjangan_dosen_tugas_tambahan,
                'tunjangan_kinerja'              => (int) $pegawai->tunjangan_kinerja,
                'total_penghasilan'              => (int) $pegawai->total_penghasilan,
            ],
        ]);
    }
}
