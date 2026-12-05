<?php

namespace App\Http\Controllers;

use App\Models\Muzakki;
use App\Models\Transaksi;
use App\Models\User;
use App\Traits\SendsMuzakkiCredentials;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MuzakkiAccountController extends Controller
{
    use SendsMuzakkiCredentials;

    /**
     * POST /api/muzakki/create-account (PROTECTED: administrator & operator only)
     * Membuat akun muzakki untuk data muzakki yang belum memiliki akun user.
     */
    public function createAccount(Request $request)
    {
        $validated = $request->validate([
            'nama'       => 'required|string|max:150',
            'nip'        => 'required|string|max:30',
            'email'      => 'nullable|email|max:100',
            'noHp'       => 'required|string|max:25',
            'password'   => 'required|string|min:6',
            'unit_kerja' => 'nullable|string|max:200',
        ]);

        $rawEmail = $validated['email'] ?? null;
        $emailForAccount = $rawEmail ?: ($validated['noHp'] . '@muzakki.unsil');

        // Cek apakah user sudah ada berdasarkan email (termasuk synthetic email), NIP, atau no_hp
        $existingUser = User::where('nip', $validated['nip'])
            ->orWhere('no_hp', $validated['noHp'])
            ->orWhere('email', $emailForAccount)
            ->first();

        if ($existingUser) {
            return response()->json([
                'success' => false,
                'message' => 'Akun dengan email, nomor HP, atau NIP ini sudah terdaftar.',
            ], 422);
        }

        // Role selalu dikunci ke 'muzakki' — tidak pernah menerima role dari request
        $user = User::create([
            'name'           => $validated['nama'],
            'email'          => $emailForAccount,
            'password'       => Hash::make($validated['password']),
            'role'           => 'muzakki',
            'nip'            => $validated['nip'],
            'no_hp'          => $validated['noHp'],
            'unit_kerja'     => $validated['unit_kerja'] ?? null,
            'is_first_login' => true,
            'temp_password'  => null,
        ]);

        $whatsappSent = $this->sendWhatsAppCredentials(
            $validated['noHp'],
            $validated['nama'],
            $rawEmail ?: $validated['noHp'],
            $validated['password']
        );

        return response()->json([
            'success'       => true,
            'whatsapp_sent' => $whatsappSent,
            'message'       => $whatsappSent
                ? 'Akun muzakki berhasil dibuat dan kredensial telah dikirim via WhatsApp.'
                : 'Akun muzakki berhasil dibuat, namun pengiriman kredensial via WhatsApp gagal. Mohon sampaikan kredensial secara manual atau periksa layanan WhatsApp.',
            'user'          => [
                'id'    => $user->id,
                'name'  => $user->name,
                'email' => $user->email,
                'nip'   => $user->nip,
                'role'  => $user->role,
            ],
        ], 201);
    }

    /**
     * POST /api/muzakki/login
     */
    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|string',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)
            ->orWhere('no_hp', $request->email)
            ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email/No HP atau password salah.',
            ], 401);
        }

        if ($user->role !== 'muzakki') {
            return response()->json([
                'success' => false,
                'message' => 'Akun ini tidak memiliki akses ke halaman muzakki.',
            ], 403);
        }

        $user->tokens()->delete();
        $token = $user->createToken('muzakki-token')->plainTextToken;

        $muzakki = $this->findMuzakkiForUser($user);

        return response()->json([
            'success' => true,
            'token'   => $token,
            'user'    => [
                'id'             => $user->id,
                'name'           => $user->name,
                'email'          => $user->email,
                'nip'            => $user->nip,
                'no_hp'          => $user->no_hp,
                'role'           => $user->role,
                'is_first_login' => (bool) ($user->is_first_login ?? false),
                'unit_kerja'     => $user->unit_kerja,
            ],
            'muzakki' => $muzakki ? [
                'id'                => $muzakki->id,
                'npwz'              => $muzakki->npwz,
                'nama'              => $muzakki->nama,
                'nik'               => $muzakki->nik,
                'nip'               => $muzakki->nip,
                'unit_kerja'        => $muzakki->unit_kerja,
                'kategori'          => $muzakki->kategori_label,
                'pekerjaan'         => $muzakki->pekerjaan,
                'alamat_lengkap'    => $muzakki->alamat_lengkap,
                'jenis_zakat'       => $muzakki->jenis_zakat,
                'nominal'           => $muzakki->nominal,
                'frekuensi'         => $muzakki->frekuensi,
                'kesepakatan_zakat' => $muzakki->kesepakatan_zakat,
                'metode_pembayaran' => $muzakki->metode_pembayaran,
                'created_at'        => $muzakki->created_at?->toISOString(),
            ] : null,
        ]);
    }

    /**
     * POST /api/muzakki/set-password
     */
    public function setPassword(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'new_password'              => 'required|string|min:6|confirmed',
            'new_password_confirmation' => 'required|string',
        ]);

        $user->update([
            'password'       => Hash::make($validated['new_password']),
            'is_first_login' => false,
            'temp_password'  => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diatur.',
        ]);
    }

    /**
     * PUT /api/muzakki/password
     * Ubah password dari halaman pengaturan muzakki (verifikasi password lama).
     */
    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password'          => 'required|string',
            'new_password'              => 'required|string|min:6|confirmed',
            'new_password_confirmation' => 'required|string',
        ]);

        if (!Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password lama tidak sesuai.',
            ], 422);
        }

        $user->update([
            'password'       => Hash::make($validated['new_password']),
            'is_first_login' => false,
            'temp_password'  => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diubah.',
        ]);
    }

    /**
     * GET /api/muzakki/profile
     */
    public function profile(Request $request)
    {
        $user = $request->user();
        $muzakki = $this->findMuzakkiForUser($user);

        return response()->json([
            'success' => true,
            'user'    => [
                'id'         => $user->id,
                'name'       => $user->name,
                'email'      => $user->email,
                'nip'        => $user->nip,
                'no_hp'      => $user->no_hp,
                'unit_kerja' => $user->unit_kerja,
                'role'       => $user->role,
            ],
            'muzakki' => $muzakki ? array_merge($muzakki->toArray(), [
                'npwz'     => $muzakki->npwz,
                'kategori' => $muzakki->kategori_label,
            ]) : null,
        ]);
    }

    /**
     * PUT /api/muzakki/profile
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $muzakki = $this->findMuzakkiForUser($user);

        $validated = $request->validate([
            'name'           => 'required|string|max:150',
            'email'          => ['required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->id)],
            'no_hp'          => 'nullable|string|max:25',
            'nik'            => ['nullable', 'string', 'regex:/^\d{16}$/'],
            'alamat_lengkap' => 'nullable|string|max:500',
            'pekerjaan'      => 'nullable|string|max:100',
        ], [
            'nik.regex' => 'NIK harus terdiri dari 16 digit angka.',
        ]);

        $hasNikInput = array_key_exists('nik', $validated);
        $cleanNik = $hasNikInput && !empty($validated['nik'])
            ? preg_replace('/\D/', '', (string) $validated['nik'])
            : null;

        if ($muzakki && $hasNikInput && $cleanNik !== null) {
            $dupNik = Muzakki::where('tipe_muzakki', 'terdaftar')
                ->where('id', '!=', $muzakki->id)
                ->whereNotNull('nik')
                ->get(['id', 'nik'])
                ->first(fn ($m) => preg_replace('/\D/', '', (string) $m->nik) === $cleanNik);

            if ($dupNik) {
                return response()->json([
                    'success' => false,
                    'message' => "NIK {$cleanNik} sudah terdaftar pada muzakki lain.",
                    'errors'  => [
                        'nik' => ["NIK {$cleanNik} sudah terdaftar pada muzakki lain."],
                    ],
                ], 422);
            }
        }

        DB::transaction(function () use ($user, $muzakki, $validated, $hasNikInput, $cleanNik) {
            $user->update([
                'name'  => $validated['name'],
                'email' => $validated['email'],
                'no_hp' => $validated['no_hp'] ?? $user->no_hp,
            ]);

            if ($muzakki) {
                $muzakkiPayload = [
                    'nama'           => $validated['name'],
                    'email'          => $validated['email'],
                    'no_hp'          => $validated['no_hp'] ?? $muzakki->no_hp,
                    'alamat_lengkap' => $validated['alamat_lengkap'] ?? $muzakki->alamat_lengkap,
                    'pekerjaan'      => $validated['pekerjaan'] ?? $muzakki->pekerjaan,
                ];

                if ($hasNikInput) {
                    $muzakkiPayload['nik'] = $cleanNik;
                }

                $muzakki->update($muzakkiPayload);
            }
        });

        $freshMuzakki = $muzakki?->fresh();

        return response()->json([
            'success' => true,
            'message' => 'Profil muzakki berhasil diperbarui.',
            'user'    => [
                'id'         => $user->id,
                'name'       => $user->name,
                'email'      => $user->email,
                'nip'        => $user->nip,
                'no_hp'      => $user->no_hp,
                'unit_kerja' => $user->unit_kerja,
                'role'       => $user->role,
            ],
            'muzakki' => $freshMuzakki ? array_merge($freshMuzakki->toArray(), [
                'npwz'     => $freshMuzakki->npwz,
                'kategori' => $freshMuzakki->kategori_label,
            ]) : null,
        ]);
    }

    /**
     * GET /api/muzakki/dashboard
     */
    public function dashboard(Request $request)
    {
        $user = $request->user();
        $muzakki = $this->findMuzakkiForUser($user);

        if (!$muzakki) {
            return response()->json([
                'success' => false,
                'message' => 'Data muzakki tidak ditemukan.',
            ], 404);
        }

        $transaksi = Transaksi::where('muzakki_id', $muzakki->id)
            ->where('jenis', 'masuk')
            ->orderByDesc('created_at')
            ->get();

        $currentYear = (int) date('Y');
        $transaksiTahunIniVerified = $transaksi->filter(function ($t) use ($currentYear) {
            $tahunTrx = (int) ($t->tahun ?: date('Y', strtotime($t->created_at)));
            return $tahunTrx === $currentYear && ($t->status ?? 'terverifikasi') === 'terverifikasi';
        });

        $totalZakatTahunIni = (int) $transaksiTahunIniVerified->sum('nominal');
        $jumlahPembayaran = $transaksiTahunIniVerified->count();
        $zakatBulanan = $jumlahPembayaran > 0
            ? (int) round($totalZakatTahunIni / $jumlahPembayaran)
            : (int) ($muzakki->nominal ?? 0);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id'         => $user->id,
                    'name'       => $user->name,
                    'email'      => $user->email,
                    'nip'        => $user->nip,
                    'no_hp'      => $user->no_hp,
                    'role'       => $user->role,
                    'unit_kerja' => $user->unit_kerja,
                ],
                'muzakki' => [
                    'id'                => $muzakki->id,
                    'npwz'              => $muzakki->npwz,
                    'nama'              => $muzakki->nama,
                    'nik'               => $muzakki->nik,
                    'nip'               => $muzakki->nip,
                    'jenis_kelamin'     => $muzakki->jenis_kelamin,
                    'email'             => $muzakki->email,
                    'no_hp'             => $muzakki->no_hp,
                    'kategori'          => $muzakki->kategori_label,
                    'unit_kerja'        => $muzakki->unit_kerja,
                    'pekerjaan'         => $muzakki->pekerjaan,
                    'alamat_lengkap'    => $muzakki->alamat_lengkap,
                    'jenis_zakat'       => $muzakki->jenis_zakat,
                    'frekuensi'         => $muzakki->frekuensi,
                    'nominal'           => $muzakki->nominal,
                    'kesepakatan_zakat' => $muzakki->kesepakatan_zakat,
                    'metode_pembayaran' => $muzakki->metode_pembayaran,
                    'created_at'        => $muzakki->created_at?->toISOString(),
                ],
                'stats' => [
                    'total_zakat_tahun_ini' => $totalZakatTahunIni,
                    'jumlah_pembayaran'     => $jumlahPembayaran,
                    'zakat_bulanan'         => $zakatBulanan,
                    'tahun'                 => $currentYear,
                ],
                'transaksi' => $transaksi->take(10)->map(fn ($t) => $this->formatTransaksi($t))->values(),
            ],
        ]);
    }

    /**
     * GET /api/muzakki/transaksi
     * Riwayat lengkap & ringkasan laporan zakat untuk muzakki yang login.
     */
    public function transaksiList(Request $request)
    {
        $user = $request->user();
        $muzakki = $this->findMuzakkiForUser($user);

        if (!$muzakki) {
            return response()->json([
                'success' => false,
                'message' => 'Data muzakki tidak ditemukan.',
            ], 404);
        }

        $tahun = $request->query('tahun');
        $bulan = $request->query('bulan');

        $query = Transaksi::where('muzakki_id', $muzakki->id)
            ->where('jenis', 'masuk')
            ->when($tahun && $tahun !== 'all', fn ($q) => $q->where('tahun', (int) $tahun))
            ->when($bulan && $bulan !== 'all' && (int) $bulan > 0, fn ($q) => $q->where('bulan', (int) $bulan))
            ->orderByDesc('created_at');

        $rows = $query->get();
        $verified = $rows->where('status', 'terverifikasi');

        $perJenis = $verified->groupBy('kategori')->map(fn ($group, $kat) => [
            'jenis'  => $kat,
            'total'  => (int) $group->sum('nominal'),
            'jumlah' => $group->count(),
        ])->values();

        $namaBulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $perBulan = collect(range(1, 12))->map(function ($b) use ($verified, $namaBulan) {
            return [
                'bulan'   => $namaBulan[$b - 1],
                'nominal' => (int) $verified->where('bulan', $b)->sum('nominal'),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data'    => $rows->map(fn ($t) => $this->formatTransaksi($t))->values(),
            'summary' => [
                'total_zakat'      => (int) $verified->sum('nominal'),
                'total_transaksi'  => $verified->count(),
                'per_jenis'        => $perJenis,
                'per_bulan'        => $perBulan,
            ],
        ]);
    }

    /**
     * POST /api/muzakki/bayar
     * Pencatatan penunaian zakat dari Portal Muzakki (status menunggu_verifikasi).
     */
    public function bayarZakat(Request $request)
    {
        $user = $request->user();
        $muzakki = $this->findMuzakkiForUser($user);

        if (!$muzakki) {
            return response()->json([
                'success' => false,
                'message' => 'Data muzakki tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'kategori'   => 'required|string|max:100',
            'nominal'    => 'required|integer|min:10000',
            'metode'     => 'required|string|max:50',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $now = now();
        $transaksi = Transaksi::create([
            'kode'       => 'DON-' . strtoupper(Str::random(6)),
            'jenis'      => 'masuk',
            'kategori'   => $validated['kategori'],
            'deskripsi'  => $validated['keterangan'] ?: ('Penunaian ' . $validated['kategori'] . ' oleh ' . $muzakki->nama),
            'nominal'    => (int) $validated['nominal'],
            'metode'     => $validated['metode'],
            'status'     => 'menunggu_verifikasi',
            'tahun'      => $now->year,
            'bulan'      => $now->month,
            'muzakki_id' => $muzakki->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Permohonan pembayaran zakat berhasil dicatat dan menunggu verifikasi admin UPZ.',
            'data'    => $this->formatTransaksi($transaksi),
        ], 201);
    }

    private function formatTransaksi(Transaksi $t): array
    {
        $statusCode = $t->status ?? 'terverifikasi';
        $statusLabel = match ($statusCode) {
            'menunggu_verifikasi' => 'Proses',
            'ditolak'             => 'Ditolak',
            default               => 'Lunas',
        };

        return [
            'id'          => $t->id,
            'kode'        => $t->kode,
            'tanggal'     => $t->created_at?->format('d M Y') ?? '-',
            'created_at'  => $t->created_at?->toISOString(),
            'jenis_zakat' => $t->kategori ?? 'Zakat Penghasilan',
            'periode'     => ($t->bulan && $t->tahun)
                ? date('F Y', mktime(0, 0, 0, $t->bulan, 1, $t->tahun))
                : ($t->created_at?->format('F Y') ?? '-'),
            'nominal'     => (int) $t->nominal,
            'metode'      => $t->metode ?? 'Transfer Bank',
            'status'      => $statusLabel,
            'status_code' => $statusCode,
            'deskripsi'   => $t->deskripsi,
        ];
    }

    /**
     * Cari profil muzakki berdasarkan user yang login.
     */
    private function findMuzakkiForUser(User $user): ?Muzakki
    {
        return Muzakki::where(function ($query) use ($user) {
            $hasCondition = false;

            if (!empty($user->nip)) {
                $query->where('nip', $user->nip);
                $hasCondition = true;
            }

            if (!empty($user->email)) {
                $hasCondition ? $query->orWhere('email', $user->email) : $query->where('email', $user->email);
                $hasCondition = true;
            }

            if (!empty($user->no_hp)) {
                $hasCondition ? $query->orWhere('no_hp', $user->no_hp) : $query->where('no_hp', $user->no_hp);
                $hasCondition = true;
            }

            if (!$hasCondition) {
                $query->whereRaw('1 = 0');
            }
        })->first();
    }
}
