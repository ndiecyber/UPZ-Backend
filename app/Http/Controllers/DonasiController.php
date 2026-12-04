<?php

namespace App\Http\Controllers;

use App\Models\Muzakki;
use App\Models\ProgramPenyaluran;
use App\Models\Transaksi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DonasiController extends Controller
{
    /**
     * POST /api/donasi (PUBLIC – tanpa auth)
     * Donasi online dibuat dengan status 'menunggu_verifikasi' agar tidak memanipulasi saldo resmi sebelum diverifikasi admin.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'kategori'     => 'required|string|max:100',
            'nominal'      => 'required|integer|min:10000',
            'metode'       => 'required|in:transfer-bank,qris,e-wallet',
            'anonim'       => 'boolean',
            'nama_donatur' => 'nullable|string|max:100',
            'email'        => 'nullable|email|max:100',
            'telepon'      => 'nullable|string|max:20',
            'keterangan'   => 'nullable|string|max:255',
            'program_id'   => 'nullable|integer|exists:program_penyaluran,id',
            'muzakki_id'   => 'nullable|integer|exists:muzakki,id',
        ]);

        $now = now();
        $kode = 'DON-' . strtoupper(Str::random(6));
        $program = null;
        $muzakki = null;

        if (!empty($validated['muzakki_id'])) {
            $muzakki = Muzakki::where('id', $validated['muzakki_id'])
                ->where('tipe_muzakki', 'terdaftar')
                ->first();
        }

        if (!empty($validated['program_id'])) {
            $program = ProgramPenyaluran::find($validated['program_id']);
        }

        $deskripsi = $validated['keterangan'] ?? null;

        if (!$deskripsi) {
            if ($program) {
                $deskripsi = 'Donasi Online – ' . $validated['kategori'] . ' untuk Program ' . $program->nama;
            } else {
                $deskripsi = 'Penunaian ' . $validated['kategori'];
            }

            $namaTampil = $muzakki?->nama ?: ($validated['nama_donatur'] ?? null);
            if (!empty($namaTampil) && !($validated['anonim'] ?? false)) {
                $deskripsi .= ' oleh ' . $namaTampil;
            }
        }

        $transaksi = Transaksi::create([
            'kode'       => $kode,
            'jenis'      => 'masuk',
            'kategori'   => $validated['kategori'],
            'deskripsi'  => $deskripsi,
            'nominal'    => $validated['nominal'],
            'metode'     => $this->resolveMetodeLabel($validated['metode']),
            'status'     => 'menunggu_verifikasi',
            'tahun'      => $now->year,
            'bulan'      => $now->month,
            'program_id' => $validated['program_id'] ?? null,
            'muzakki_id' => $muzakki?->id ?? null,
        ]);

        return response()->json([
            'kode'         => $transaksi->kode,
            'kategori'     => $transaksi->kategori,
            'nominal'      => $transaksi->nominal,
            'metode'       => $transaksi->metode,
            'status'       => $transaksi->status,
            'program_id'   => $transaksi->program_id,
            'program_nama' => $program?->nama,
            'created_at'   => $transaksi->created_at,
            'message'      => 'Donasi berhasil dicatat dan sedang menunggu verifikasi pembayaran oleh admin UPZ.',
        ], 201);
    }

    /**
     * GET /api/donasi (PROTECTED)
     */
    public function index(Request $request)
    {
        $perPage = min((int) $request->query('per_page', 10), 100);
        $search = $request->query('search', '');
        $status = $request->query('status', 'all');
        $op = Muzakki::likeOperator();

        $query = Transaksi::with('program:id,nama')
            ->where('jenis', 'masuk')
            ->where('kode', 'like', 'DON-%')
            ->when($status !== 'all' && $status !== '', fn ($q) => $q->where('status', $status))
            ->when($search, fn ($q) => $q->where(function ($inner) use ($search, $op) {
                $inner->where('kode', $op, "%{$search}%")
                      ->orWhere('deskripsi', $op, "%{$search}%")
                      ->orWhere('kategori', $op, "%{$search}%");
            }))
            ->orderByDesc('created_at');

        $data = $query->paginate($perPage);

        $verifiedTotal = (int) Transaksi::where('jenis', 'masuk')
            ->where('kode', 'like', 'DON-%')
            ->verified()
            ->sum('nominal');

        $pendingCount = Transaksi::where('jenis', 'masuk')
            ->where('kode', 'like', 'DON-%')
            ->where('status', 'menunggu_verifikasi')
            ->count();

        $topMetode = Transaksi::where('jenis', 'masuk')
            ->where('kode', 'like', 'DON-%')
            ->verified()
            ->selectRaw('metode, COUNT(*) as cnt')
            ->groupBy('metode')
            ->orderByDesc('cnt')
            ->value('metode') ?? 'Transfer Bank';

        return response()->json([
            'data' => $data->map(fn ($t) => [
                'id'           => $t->id,
                'kode'         => $t->kode,
                'kategori'     => $t->kategori,
                'nominal'      => $t->nominal,
                'metode'       => $t->metode,
                'status'       => $t->status ?? 'terverifikasi',
                'deskripsi'    => $t->deskripsi,
                'program_id'   => $t->program_id,
                'program_nama' => $t->program?->nama,
                'tanggal'      => $t->created_at->toDateTimeString(),
            ]),
            'meta' => [
                'current_page'  => $data->currentPage(),
                'last_page'     => $data->lastPage(),
                'per_page'      => $data->perPage(),
                'total'         => $data->total(),
                'total_nominal' => $verifiedTotal,
                'pending_count' => $pendingCount,
                'top_metode'    => $topMetode,
            ],
        ]);
    }

    /**
     * PATCH /api/donasi/{id}/verify (PROTECTED)
     */
    public function verify($id)
    {
        $transaksi = Transaksi::where('jenis', 'masuk')
            ->where('kode', 'like', 'DON-%')
            ->findOrFail($id);

        $transaksi->update(['status' => 'terverifikasi']);
        $this->clearDashboardCache($transaksi->tahun);

        return response()->json([
            'message' => "Donasi {$transaksi->kode} berhasil diverifikasi dan masuk pembukuan.",
            'data'    => $transaksi,
        ]);
    }

    /**
     * PATCH /api/donasi/{id}/reject (PROTECTED)
     */
    public function reject($id)
    {
        $transaksi = Transaksi::where('jenis', 'masuk')
            ->where('kode', 'like', 'DON-%')
            ->findOrFail($id);

        $transaksi->update(['status' => 'ditolak']);
        $this->clearDashboardCache($transaksi->tahun);

        return response()->json([
            'message' => "Donasi {$transaksi->kode} ditolak.",
            'data'    => $transaksi,
        ]);
    }

    private function clearDashboardCache(?int $tahun): void
    {
        if ($tahun) {
            Cache::forget('dashboard_stats_' . $tahun);
            Cache::forget('dashboard_ringkasan_' . $tahun);
        }
        Cache::forget('dashboard_stats_all');
        Cache::forget('dashboard_ringkasan_all');
    }

    private function resolveMetodeLabel(string $id): string
    {
        return match ($id) {
            'transfer-bank' => 'Transfer Bank',
            'qris'          => 'QRIS',
            'e-wallet'      => 'E-Wallet',
            default         => $id,
        };
    }
}
