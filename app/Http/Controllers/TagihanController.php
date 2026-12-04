<?php

namespace App\Http\Controllers;

use App\Models\Muzakki;
use App\Models\Transaksi;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TagihanController extends Controller
{
    /**
     * GET /api/tagihan
     */
    public function index(Request $request)
    {
        $tahun = (int) ($request->query('tahun') ?: now()->year);
        $bulanParam = $request->query('bulan');
        $bulan = ($bulanParam === null || $bulanParam === '') ? (int) now()->month : (int) $bulanParam;
        $status = $request->query('status', 'all');
        $kategori = $request->query('kategori', 'all');
        $search = trim((string) $request->query('search', ''));
        $perPage = min(max((int) ($request->query('per_page', 10)), 1), 100);
        $op = Muzakki::likeOperator();

        $query = Muzakki::where('tipe_muzakki', 'terdaftar');

        if ($search !== '') {
            $query->where(function ($q) use ($search, $op) {
                $q->where('nama', $op, "%{$search}%")
                  ->orWhere('nip', $op, "%{$search}%")
                  ->orWhere('nik', $op, "%{$search}%")
                  ->orWhere('no_hp', $op, "%{$search}%")
                  ->orWhere('unit_kerja', $op, "%{$search}%")
                  ->orWhere('pekerjaan', $op, "%{$search}%");
            });
        }

        if ($kategori === 'dosen_staf' || $kategori === 'unsil') {
            $query->dosenStaf();
        } elseif ($kategori === 'umum') {
            $query->umum();
        }

        $allMuzakki = $query->orderBy('nama')->get();

        $trxQuery = Transaksi::where('jenis', 'masuk')
            ->verified()
            ->when($tahun > 0, fn ($q) => $q->where('tahun', $tahun));

        if ($bulan > 0) {
            $trxQuery->where('bulan', $bulan);
        }

        $transaksiList = $trxQuery->get()->groupBy('muzakki_id');

        $items = [];
        $statTotalTarget = 0;
        $statTotalDibayar = 0;
        $statTotalBelum = 0;
        $statJumlahLunas = 0;
        $statJumlahSebagian = 0;
        $statJumlahBelum = 0;

        foreach ($allMuzakki as $m) {
            $kesepakatan = is_array($m->kesepakatan_zakat) ? $m->kesepakatan_zakat : [];
            $rincianKesepakatan = [];

            if (!empty($kesepakatan)) {
                foreach ($kesepakatan as $k) {
                    if (!is_array($k)) {
                        continue;
                    }
                    $frekuensi = strtolower($k['frekuensi'] ?? 'bulanan');
                    $nominalItem = Muzakki::extractKesepakatanNominal($k);

                    $rincianKesepakatan[] = [
                        'jenis'     => $k['jenis'] ?? ($k['komponen'] ?? 'Zakat'),
                        'frekuensi' => $frekuensi,
                        'nominal'   => $nominalItem,
                        'detail'    => $k['detail'] ?? ($k['komponen'] ?? $frekuensi),
                    ];
                }
            }

            if (empty($rincianKesepakatan)) {
                $nominalFallback = (float) ($m->nominal ?: 0);
                if ($nominalFallback > 0) {
                    $rincianKesepakatan[] = [
                        'jenis'     => $m->jenis_zakat ?: 'Zakat Penghasilan',
                        'frekuensi' => strtolower($m->frekuensi ?: 'bulanan'),
                        'nominal'   => $nominalFallback,
                        'detail'    => 'Komitmen Zakat Rutin',
                    ];
                }
            }

            // Target sesuai periode:
            // - Jika filter per bulan ($bulan > 0): hitung item berfrekuensi bulanan saja (agar zakat tahunan/ramadan tidak ditagih tiap bulan).
            // - Jika filter semua bulan ($bulan === 0): hitung target tahunan (bulanan * 12 + non-bulanan).
            $targetNominal = 0.0;
            foreach ($rincianKesepakatan as $item) {
                $freq = $item['frekuensi'];
                if ($bulan > 0) {
                    if ($freq === 'bulanan' || $freq === '') {
                        $targetNominal += $item['nominal'];
                    }
                } else {
                    $targetNominal += ($freq === 'bulanan' ? $item['nominal'] * 12 : $item['nominal']);
                }
            }

            $trxMuzakki = $transaksiList->get($m->id, collect());
            $totalDibayar = (float) $trxMuzakki->sum('nominal');
            $sisaTagihan = max(0, $targetNominal - $totalDibayar);

            if ($targetNominal > 0) {
                if ($totalDibayar >= $targetNominal) {
                    $statusBayar = 'lunas';
                    $statJumlahLunas++;
                } elseif ($totalDibayar > 0) {
                    $statusBayar = 'sebagian';
                    $statJumlahSebagian++;
                } else {
                    $statusBayar = 'belum_bayar';
                    $statJumlahBelum++;
                }
            } else {
                if ($totalDibayar > 0) {
                    $statusBayar = 'lunas';
                    $statJumlahLunas++;
                } else {
                    $statusBayar = 'bebas_tagihan';
                }
            }

            $statTotalTarget += $targetNominal;
            $statTotalDibayar += $totalDibayar;
            $statTotalBelum += $sisaTagihan;

            if ($status !== 'all') {
                if ($status === 'lunas' && $statusBayar !== 'lunas') {
                    continue;
                }
                if ($status === 'belum_bayar' && $statusBayar !== 'belum_bayar') {
                    continue;
                }
                if ($status === 'sebagian' && $statusBayar !== 'sebagian') {
                    continue;
                }
            }

            $isUnsil = $m->isUnsilKategori();

            $items[] = [
                'id'                  => $m->id,
                'muzakki_id'          => $m->id,
                'nama'                => $m->nama,
                'nip'                 => $m->nip,
                'nik'                 => $m->nik,
                'no_hp'               => $m->no_hp,
                'email'               => $m->email,
                'kategori'            => $m->kategori_label,
                'unit_kerja'          => $m->unit_kerja ?: ($isUnsil ? 'Civitas Akademika' : 'Masyarakat Umum'),
                'target_nominal'      => $targetNominal,
                'total_dibayar'       => $totalDibayar,
                'sisa_tagihan'        => $sisaTagihan,
                'status_bayar'        => $statusBayar,
                'rincian_kesepakatan' => $rincianKesepakatan,
                'transaksi_terkait'   => $trxMuzakki->map(fn ($t) => [
                    'id'         => $t->id,
                    'kode'       => $t->kode,
                    'nominal'    => $t->nominal,
                    'kategori'   => $t->kategori,
                    'metode'     => $t->metode,
                    'tanggal'    => $t->created_at ? $t->created_at->translatedFormat('d M Y, H:i') : '-',
                    'keterangan' => $t->deskripsi,
                ])->values(),
            ];
        }

        $page = max(1, (int) ($request->query('page', 1)));
        $offset = ($page - 1) * $perPage;
        $paginatedItems = array_slice($items, $offset, $perPage);
        $totalItems = count($items);
        $lastPage = (int) ceil($totalItems / max($perPage, 1));

        return response()->json([
            'data' => $paginatedItems,
            'meta' => [
                'current_page'  => $page,
                'last_page'     => max(1, $lastPage),
                'per_page'      => $perPage,
                'total'         => $totalItems,
                'total_nominal' => $statTotalTarget,
                'total_dibayar' => $statTotalDibayar,
                'total_belum'   => $statTotalBelum,
                'jumlah_lunas'  => $statJumlahLunas,
                'jumlah_belum'  => $statJumlahBelum,
            ],
        ]);
    }

    /**
     * POST /api/tagihan/catat-bayar
     */
    public function catatBayar(Request $request)
    {
        $validated = $request->validate([
            'muzakki_id' => 'required|exists:muzakki,id',
            'nominal'    => 'required|numeric|min:1000',
            'kategori'   => 'nullable|string|max:100',
            'metode'     => 'required|string|max:50',
            'tahun'      => 'required|integer|min:2020|max:2030',
            'bulan'      => 'required|integer|min:1|max:12',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $muzakki = Muzakki::findOrFail($validated['muzakki_id']);
        $kode = 'TRX-M-' . strtoupper(Str::random(6));

        $kategori = $validated['kategori'] ?: ($muzakki->jenis_zakat ?: 'Zakat Penghasilan');
        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ][$validated['bulan']] ?? 'Bulan ' . $validated['bulan'];

        $deskripsi = $validated['keterangan'] ?: ("Pembayaran Tagihan Zakat {$namaBulan} {$validated['tahun']} — {$muzakki->nama}");

        $transaksi = Transaksi::create([
            'kode'       => $kode,
            'jenis'      => 'masuk',
            'kategori'   => $kategori,
            'deskripsi'  => $deskripsi,
            'nominal'    => (int) $validated['nominal'],
            'metode'     => $validated['metode'],
            'status'     => 'terverifikasi',
            'tahun'      => $validated['tahun'],
            'bulan'      => $validated['bulan'],
            'muzakki_id' => $muzakki->id,
        ]);

        return response()->json([
            'message'   => "Pembayaran zakat atas nama {$muzakki->nama} sebesar Rp " . number_format($transaksi->nominal, 0, ',', '.') . ' berhasil dicatat.',
            'transaksi' => $transaksi->load('muzakki'),
        ], 201);
    }
}
