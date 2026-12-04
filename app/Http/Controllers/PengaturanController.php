<?php

namespace App\Http\Controllers;

use App\Models\Pengaturan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PengaturanController extends Controller
{
    private const ALLOWED_KEYS = ['beranda', 'kontak', 'footer', 'sistem'];

    /**
     * Data default jika database belum memiliki record
     */
    protected function getDefaults(): array
    {
        return [
            'beranda' => [
                'hero' => [
                    'badge'     => 'Transparan • Amanah • Profesional',
                    'judul'     => 'Menunaikan Zakat, Membersamai Umat',
                    'deskripsi' => 'Unit Pengumpul Zakat (UPZ) Universitas Siliwangi hadir untuk memudahkan sivitas akademika dan masyarakat dalam menunaikan zakat, infak, dan sedekah secara aman, transparan, dan terpercaya.',
                    'foto'      => null,
                ],
                'kutipan' => [
                    'isi'    => 'Ambillah zakat dari sebagian harta mereka, dengan zakat itu kamu membersihkan dan mensucikan mereka.',
                    'sumber' => 'QS. At-Taubah: 103',
                ],
                'infoTambahan' => [
                    'taglineBanner' => 'Bersama zakat, kita bangun kebaikan dan keberkahan.',
                    'labelMuzakki'  => 'Muzakki Terdaftar',
                    'labelMustahik' => 'Mustahik Terbantu',
                ],
            ],
            'kontak' => [
                'kantor' => [
                    'namaGedung'    => 'Gedung Rektorat UNSIL Lantai 1',
                    'alamat'        => 'Jl. Siliwangi No. 24, Kahuripan, Kec. Tawang, Kota Tasikmalaya, Jawa Barat 46115',
                    'whatsapp'      => '081992300590',
                    'email'         => 'upz@unsil.ac.id',
                    'googleMapsUrl' => 'https://maps.google.com/?q=Universitas+Siliwangi',
                ],
                'jamOperasional' => [
                    'hariKerja' => 'Senin – Jumat',
                    'jamKerja'  => '09.00 – 16.00 WIB',
                    'hariLibur' => 'Sabtu, Minggu, & Hari Libur',
                    'jamLibur'  => 'Tutup',
                ],
                'sosialMedia' => [
                    'facebook'  => ['handle' => '@upzzakatunsil', 'url' => 'https://facebook.com/upzzakatunsil'],
                    'instagram' => ['handle' => '@upzzakat.unsil', 'url' => 'https://instagram.com/upzzakat.unsil'],
                    'twitter'   => ['handle' => '@upzzakatunsil', 'url' => 'https://twitter.com/upzzakatunsil'],
                    'youtube'   => ['handle' => 'UPZ Zakat Unsil', 'url' => 'https://youtube.com/@upzzakatunsil'],
                ],
            ],
            'footer' => [
                'brand' => [
                    'nama'    => 'UPZ Unsil',
                    'subnama' => 'Universitas Siliwangi',
                ],
                'deskripsi' => 'Unit Pengumpul Zakat (UPZ) Universitas Siliwangi berkomitmen dalam mengelola dan menyalurkan zakat, infak, dan sedekah secara amanah, transparan, dan tepat sasaran.',
                'kontak' => [
                    'alamat'   => 'Jl. Siliwangi No. 24, Kahuripan, Kec. Tawang, Kota Tasikmalaya, Jawa Barat 46115',
                    'whatsapp' => '081992300590',
                    'email'    => 'upz@unsil.ac.id',
                ],
                'sosialMedia' => [
                    'instagram' => 'https://instagram.com/upzzakat.unsil',
                    'facebook'  => 'https://facebook.com/upzzakatunsil',
                    'youtube'   => 'https://youtube.com/@upzzakatunsil',
                ],
                'tagline' => 'Amanah • Transparan • Tepat Sasaran',
            ],
            'sistem' => [
                'profil' => [
                    'namaLembaga'       => 'Unit Pengumpul Zakat (UPZ) Universitas Siliwangi',
                    'namaSingkat'       => 'UPZ Unsil',
                    'alamat'            => 'Jl. Siliwangi No. 24, Kahuripan, Kec. Tawang, Kota Tasikmalaya, Jawa Barat 46115',
                    'whatsapp'          => '081234567890',
                    'email'             => 'upz@unsil.ac.id',
                    'website'           => 'https://upz.unsil.ac.id',
                    'rekeningUtamaBank' => 'Bank Syariah Indonesia (BSI)',
                    'rekeningUtamaNo'   => '7123456789',
                    'rekeningUtamaAn'   => 'UPZ Unsil',
                    'rekeningInfaqBank' => 'Bank Syariah Indonesia (BSI)',
                    'rekeningInfaqNo'   => '7987654321',
                    'rekeningInfaqAn'   => 'Infaq UPZ Unsil',
                ],
                'zakat' => [
                    'hargaEmasPerGram'   => 1350000,
                    'nisabZakatMaalGram' => 85,
                    'hargaBerasPerKg'    => 15000,
                    'kadarZakatPersen'   => 2.5,
                    'persentaseHakAmil'  => 12.5,
                    'updateTerakhirEmas' => date('Y-m-d'),
                ],
                'kategori' => [
                    'asnafList'     => ['Fakir Miskin', 'Gharim', 'Muallaf', 'Ibnu Sabil', 'Fi Sabilillah', 'Amil'],
                    'jenisDanaList' => ['Zakat Fitrah', 'Zakat Maal', 'Zakat Profesi/Penghasilan', 'Infaq', 'Sedekah', 'Fidyah', 'Dana Kemanusiaan'],
                ],
                'privasi' => [
                    'defaultAnonimPublik'          => false,
                    'tampilkanDonasiOnlineDiLanding'=> true,
                    'tampilkanNominalDiDonasiTerbaru'=> true,
                    'retensiLogBulan'              => 24,
                ],
                'umum' => [
                    'zonaWaktu'        => 'Asia/Jakarta (WIB)',
                    'mataUang'         => 'IDR (Rp)',
                    'formatTanggal'    => 'DD MMMM YYYY',
                    'modePemeliharaan' => false,
                ],
            ],
        ];
    }

    /**
     * GET /api/public/pengaturan
     */
    public function publicAll(): JsonResponse
    {
        $defaults = $this->getDefaults();
        $stored = Pengaturan::whereIn('key', self::ALLOWED_KEYS)->pluck('value', 'key')->toArray();

        $result = [];
        foreach ($defaults as $k => $def) {
            $result[$k] = isset($stored[$k]) && is_array($stored[$k])
                ? array_replace_recursive($def, $stored[$k])
                : $def;
        }

        return response()->json([
            'success' => true,
            'data'    => $result,
        ]);
    }

    /**
     * GET /api/public/pengaturan/{key}
     */
    public function publicShow(string $key): JsonResponse
    {
        if (!in_array($key, self::ALLOWED_KEYS, true)) {
            return response()->json([
                'success' => false,
                'message' => "Pengaturan untuk key '{$key}' tidak ditemukan.",
            ], 404);
        }

        $defaults = $this->getDefaults();
        $record = Pengaturan::where('key', $key)->first();

        $defaultVal = $defaults[$key];
        $data = ($record && is_array($record->value))
            ? array_replace_recursive($defaultVal, $record->value)
            : $defaultVal;

        return response()->json([
            'success' => true,
            'key'     => $key,
            'data'    => $data,
        ]);
    }

    /**
     * GET /api/pengaturan/{key}
     */
    public function show(string $key): JsonResponse
    {
        return $this->publicShow($key);
    }

    /**
     * POST/PUT /api/pengaturan/{key}
     */
    public function update(Request $request, string $key): JsonResponse
    {
        if (!in_array($key, self::ALLOWED_KEYS, true)) {
            return response()->json([
                'success' => false,
                'message' => "Key pengaturan '{$key}' tidak valid.",
            ], 422);
        }

        // Pengaturan sistem (nisab, rekening utama, privasi) khusus administrator
        if ($key === 'sistem' && $request->user()?->role !== 'administrator') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Administrator yang dapat mengubah pengaturan sistem.',
            ], 403);
        }

        $value = $request->input('value');
        if (!is_array($value)) {
            $rawAll = $request->except(['_token', '_method']);
            $value = is_array($rawAll) ? $rawAll : [];
        }

        if (empty($value)) {
            return response()->json([
                'success' => false,
                'message' => 'Payload pengaturan tidak boleh kosong.',
            ], 422);
        }

        $pengaturan = Pengaturan::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );

        return response()->json([
            'success' => true,
            'message' => "Pengaturan {$key} berhasil diperbarui.",
            'key'     => $key,
            'data'    => $pengaturan->value,
        ]);
    }
}
