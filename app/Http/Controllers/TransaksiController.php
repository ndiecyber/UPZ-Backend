<?php

namespace App\Http\Controllers;

use App\Models\Muzakki;
use App\Models\Transaksi;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TransaksiController extends Controller
{
    /**
     * GET /api/transaksi/pengumpulan
     * List transaksi jenis masuk terverifikasi dengan filter dan pagination.
     */
    public function indexPengumpulan(Request $request)
    {
        $op = Muzakki::likeOperator();

        $query = Transaksi::with('muzakki:id,nama')
            ->where('jenis', 'masuk')
            ->verified()
            ->when($request->search, function ($q) use ($request, $op) {
                $q->where(function ($inner) use ($request, $op) {
                    $inner->where('kode', $op, "%{$request->search}%")
                          ->orWhereHas('muzakki', fn ($m) => $m->where('nama', $op, "%{$request->search}%"));
                });
            })
            ->when($request->kategori, fn ($q) => $q->where('kategori', $request->kategori))
            ->when($request->bulan && (int) $request->bulan !== 0, fn ($q) => $q->where('bulan', (int) $request->bulan))
            ->when($request->tahun && (int) $request->tahun !== 0, fn ($q) => $q->where('tahun', (int) $request->tahun))
            ->orderByDesc('created_at');

        $totalNominal = Transaksi::where('jenis', 'masuk')
            ->verified()
            ->when($request->kategori, fn ($q) => $q->where('kategori', $request->kategori))
            ->when($request->bulan && (int) $request->bulan !== 0, fn ($q) => $q->where('bulan', (int) $request->bulan))
            ->when($request->tahun && (int) $request->tahun !== 0, fn ($q) => $q->where('tahun', (int) $request->tahun))
            ->when($request->search, function ($q) use ($request, $op) {
                $q->where(function ($inner) use ($request, $op) {
                    $inner->where('kode', $op, "%{$request->search}%")
                          ->orWhereHas('muzakki', fn ($m) => $m->where('nama', $op, "%{$request->search}%"));
                });
            })
            ->sum('nominal');

        $perPage = min((int) $request->get('per_page', 10), 100);
        $data = $query->paginate($perPage);

        return response()->json([
            'data' => $data->map(fn ($t) => [
                'id'         => $t->id,
                'kode'       => $t->kode,
                'nama'       => $t->muzakki?->nama ?? 'Anonim',
                'kategori'   => $t->kategori,
                'nominal'    => $t->nominal,
                'metode'     => $t->metode,
                'tanggal'    => $t->created_at->toDateTimeString(),
                'keterangan' => $t->deskripsi,
            ]),
            'meta' => [
                'current_page'  => $data->currentPage(),
                'last_page'     => $data->lastPage(),
                'per_page'      => $data->perPage(),
                'total'         => $data->total(),
                'total_nominal' => $totalNominal,
            ],
        ]);
    }

    /**
     * GET /api/transaksi/penyaluran
     * List transaksi jenis keluar terverifikasi dengan filter dan pagination.
     */
    public function indexPenyaluran(Request $request)
    {
        $op = Muzakki::likeOperator();

        $query = Transaksi::with(['mustahik:id,nama', 'program:id,nama'])
            ->where('jenis', 'keluar')
            ->verified()
            ->when($request->search, function ($q) use ($request, $op) {
                $q->where(function ($inner) use ($request, $op) {
                    $inner->where('kode', $op, "%{$request->search}%")
                          ->orWhereHas('mustahik', fn ($m) => $m->where('nama', $op, "%{$request->search}%"));
                });
            })
            ->when($request->bulan && (int) $request->bulan !== 0, fn ($q) => $q->where('bulan', (int) $request->bulan))
            ->when($request->tahun && (int) $request->tahun !== 0, fn ($q) => $q->where('tahun', (int) $request->tahun))
            ->orderByDesc('created_at');

        $totalNominal = Transaksi::where('jenis', 'keluar')
            ->verified()
            ->when($request->bulan && (int) $request->bulan !== 0, fn ($q) => $q->where('bulan', (int) $request->bulan))
            ->when($request->tahun && (int) $request->tahun !== 0, fn ($q) => $q->where('tahun', (int) $request->tahun))
            ->when($request->search, function ($q) use ($request, $op) {
                $q->where(function ($inner) use ($request, $op) {
                    $inner->where('kode', $op, "%{$request->search}%")
                          ->orWhereHas('mustahik', fn ($m) => $m->where('nama', $op, "%{$request->search}%"));
                });
            })
            ->sum('nominal');

        $perPage = min((int) $request->get('per_page', 10), 100);
        $data    = $query->paginate($perPage);

        return response()->json([
            'data' => $data->map(fn($t) => [
                'id'       => $t->id,
                'kode'     => $t->kode,
                'nama'     => $t->mustahik?->nama ?? 'Tidak Diketahui',
                'program'  => $t->program?->nama ?? '-',
                'nominal'  => $t->nominal,
                'metode'   => $t->metode,
                'tanggal'  => $t->created_at->toDateTimeString(),
                'keterangan' => $t->deskripsi,
            ]),
            'meta' => [
                'current_page' => $data->currentPage(),
                'last_page'    => $data->lastPage(),
                'per_page'     => $data->perPage(),
                'total'        => $data->total(),
                'total_nominal'=> $totalNominal,
            ],
        ]);
    }

    /**
     * POST /api/transaksi/pengumpulan
     */
    public function storePengumpulan(Request $request)
    {
        $validated = $request->validate([
            'muzakki_id' => 'nullable|exists:muzakki,id',
            'kategori'   => 'required|string|max:50',
            'nominal'    => 'required|integer|min:1',
            'metode'     => 'nullable|string|max:50',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $now  = now();
        $kode = 'TRX-M-' . strtoupper(Str::random(6));

        $transaksi = Transaksi::create([
            'kode'       => $kode,
            'jenis'      => 'masuk',
            'kategori'   => $validated['kategori'],
            'deskripsi'  => $validated['keterangan'] ?? ('Pengumpulan ' . $validated['kategori']),
            'nominal'    => $validated['nominal'],
            'metode'     => $validated['metode'] ?? null,
            'tahun'      => $now->year,
            'bulan'      => $now->month,
            'muzakki_id' => $validated['muzakki_id'] ?? null,
        ]);

        return response()->json($transaksi->load('muzakki'), 201);
    }

    /**
     * POST /api/transaksi/penyaluran
     */
    public function storePenyaluran(Request $request)
    {
        $validated = $request->validate([
            'mustahik_id'=> 'nullable|exists:mustahik,id',
            'program_id' => 'nullable|exists:program_penyaluran,id',
            'nominal'    => 'required|integer|min:1',
            'metode'     => 'nullable|string|max:50',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $now  = now();
        $kode = 'TRX-K-' . strtoupper(Str::random(6));

        $desc = $validated['keterangan'] ?? null;
        if (!$desc) {
            $desc = 'Penyaluran';
            if (!empty($validated['program_id'])) {
                $program = \App\Models\ProgramPenyaluran::find($validated['program_id']);
                if ($program) {
                    $desc .= ' – ' . $program->nama;
                }
            }
        }

        $transaksi = Transaksi::create([
            'kode'       => $kode,
            'jenis'      => 'keluar',
            'kategori'   => 'Penyaluran',
            'deskripsi'  => $desc,
            'nominal'    => $validated['nominal'],
            'metode'     => $validated['metode'] ?? null,
            'tahun'      => $now->year,
            'bulan'      => $now->month,
            'mustahik_id'=> $validated['mustahik_id'] ?? null,
            'program_id' => $validated['program_id'] ?? null,
        ]);

        return response()->json($transaksi->load(['mustahik', 'program']), 201);
    }

    /**
     * DELETE /api/transaksi/{id}
     * Hapus transaksi berdasarkan ID. Hanya Administrator yang diizinkan.
     */
    public function destroy(Request $request, $id)
    {
        if ($request->user()->role !== 'administrator') {
            return response()->json(['message' => 'Hanya Administrator yang dapat menghapus transaksi.'], 403);
        }

        $transaksi = Transaksi::findOrFail($id);
        $transaksi->delete();

        return response()->json(['message' => 'Transaksi berhasil dihapus.']);
    }
}
