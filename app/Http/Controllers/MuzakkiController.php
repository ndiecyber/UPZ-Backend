<?php

namespace App\Http\Controllers;

use App\Models\Muzakki;
use App\Models\User;
use App\Traits\SendsMuzakkiCredentials;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MuzakkiController extends Controller
{
    use SendsMuzakkiCredentials;

    /**
     * GET /api/public/muzakki
     * Daftar transparansi publik (TANPA data sensitif/PII seperti NIK, NIP, HP, email, alamat, tanggal lahir, atau nominal).
     */
    public function publicList(Request $request)
    {
        $search = $request->query('search');
        $kategori = $request->query('kategori');
        $op = Muzakki::likeOperator();

        $query = Muzakki::query()->where('tipe_muzakki', 'terdaftar');

        if ($search) {
            $query->where(function ($q) use ($search, $op) {
                $q->where('nama', $op, "%{$search}%")
                  ->orWhere('unit_kerja', $op, "%{$search}%")
                  ->orWhere('pekerjaan', $op, "%{$search}%")
                  ->orWhere('kategori', $op, "%{$search}%");
            });
        }

        if ($kategori === 'unsil' || $kategori === 'dosen_staf') {
            $query->dosenStaf();
        } elseif ($kategori === 'umum') {
            $query->umum();
        }

        $allMuzakki = $query->orderBy('nama')->get([
            'id',
            'nama',
            'kategori',
            'unit_kerja',
            'pekerjaan',
            'nip',
            'created_at',
        ]);

        $totalDosenStaf = Muzakki::where('tipe_muzakki', 'terdaftar')->dosenStaf()->count();
        $totalUmum = Muzakki::where('tipe_muzakki', 'terdaftar')->umum()->count();

        $list = $allMuzakki->map(function ($m) {
            return [
                'id'             => $m->id,
                'nama'           => $m->nama,
                'pekerjaan'      => $m->pekerjaan,
                'unit_kerja'     => $m->unit_kerja,
                'kategori'       => $m->kategori_label,
                'created_at'     => $m->created_at ? $m->created_at->toISOString() : null,
                'tanggal_daftar' => $m->created_at ? $m->created_at->translatedFormat('d M Y') : '-',
            ];
        });

        return response()->json([
            'data'  => $list,
            'stats' => [
                'total'      => $totalDosenStaf + $totalUmum,
                'dosen_staf' => $totalDosenStaf,
                'umum'       => $totalUmum,
            ],
        ]);
    }

    /**
     * POST /api/public/muzakki/lookup
     * Pencarian aman per individu berdasarkan kecocokan tepat NIP/NIK atau No HP
     * untuk fitur Tunaikan Zakat / Donasi (tidak mengekspos list global & PII).
     */
    public function publicLookup(Request $request)
    {
        $validated = $request->validate([
            'mode'       => 'required|in:nip,hp',
            'identifier' => 'required|string|max:50',
        ]);

        $digits = preg_replace('/\D/', '', $validated['identifier']);
        if ($digits === '' || strlen($digits) < 6) {
            return response()->json([
                'message' => 'Nomor identitas tidak valid.',
            ], 422);
        }

        $candidates = Muzakki::where('tipe_muzakki', 'terdaftar')
            ->when($validated['mode'] === 'nip', function ($q) use ($digits) {
                $q->where(function ($sub) use ($digits) {
                    $sub->where('nip', $digits)
                        ->orWhere('nik', $digits)
                        ->orWhere('nip', 'like', "%{$digits}%")
                        ->orWhere('nik', 'like', "%{$digits}%");
                });
            }, function ($q) use ($digits) {
                $q->where('no_hp', 'like', "%{$digits}%");
            })
            ->get();

        $found = $candidates->first(function (Muzakki $m) use ($validated, $digits) {
            if ($validated['mode'] === 'nip') {
                $nip = preg_replace('/\D/', '', (string) $m->nip);
                $nik = preg_replace('/\D/', '', (string) $m->nik);
                return ($nip !== '' && $nip === $digits) || ($nik !== '' && $nik === $digits);
            }
            $hp = preg_replace('/\D/', '', (string) $m->no_hp);
            return $hp !== '' && $hp === $digits;
        });

        if (!$found) {
            return response()->json([
                'message' => 'Data muzakki tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'data' => [
                'id'                => $found->id,
                'nama'              => $found->nama,
                'kategori'          => $found->kategori_label,
                'unit_kerja'        => $found->unit_kerja,
                'jenis_zakat'       => $found->jenis_zakat,
                'frekuensi'         => $found->frekuensi,
                'nominal'           => $found->nominal,
                'kesepakatan_zakat' => $found->kesepakatan_zakat,
                'metode_pembayaran' => $found->metode_pembayaran,
                'pilihan_bank'      => $found->pilihan_bank,
                'pilihan_ewallet'   => $found->pilihan_ewallet,
            ],
        ]);
    }

    /**
     * POST /api/public/muzakki/register
     * Pendaftaran muzakki baru dari halaman publik (menolak duplikat, tidak menimpa record orang lain).
     */
    public function publicRegister(Request $request)
    {
        $validated = $request->validate([
            'nama'              => 'required|string|max:150',
            'nik'               => 'nullable|string|max:30',
            'nip'               => 'nullable|string|max:30',
            'jenis_kelamin'     => 'nullable|string|max:20',
            'tempat_lahir'      => 'nullable|string|max:100',
            'tanggal_lahir'     => 'nullable|string|max:50',
            'pekerjaan'         => 'nullable|string|max:100',
            'alamat_lengkap'    => 'nullable|string',
            'email'             => 'nullable|email|max:100',
            'no_hp'             => 'nullable|string|max:25',
            'kategori'          => 'nullable|string|max:50',
            'unit_kerja'        => 'nullable|string|max:200',
            'jenis_zakat'       => 'nullable|string|max:200',
            'frekuensi'         => 'nullable|string|max:100',
            'nominal'           => 'nullable|numeric|min:0',
            'metode_pembayaran' => 'nullable|string|max:100',
            'pilihan_bank'      => 'nullable|string|max:100',
            'pilihan_ewallet'   => 'nullable|string|max:100',
            'kesepakatan_zakat' => 'nullable',
        ]);

        // Validasi keunikan untuk mencegah penimpaan data muzakki yang sudah ada
        if (!empty($validated['nip'])) {
            $cleanNip = preg_replace('/\D/', '', $validated['nip']);
            $dupNip = Muzakki::where('tipe_muzakki', 'terdaftar')
                ->whereNotNull('nip')
                ->get(['id', 'nip'])
                ->first(fn ($m) => preg_replace('/\D/', '', (string) $m->nip) === $cleanNip);
            if ($dupNip) {
                return response()->json([
                    'message' => "NIP {$validated['nip']} sudah terdaftar sebagai Muzakki.",
                ], 422);
            }
        }

        if (!empty($validated['nik'])) {
            $cleanNik = preg_replace('/\D/', '', $validated['nik']);
            $dupNik = Muzakki::where('tipe_muzakki', 'terdaftar')
                ->whereNotNull('nik')
                ->get(['id', 'nik'])
                ->first(fn ($m) => preg_replace('/\D/', '', (string) $m->nik) === $cleanNik);
            if ($dupNik) {
                return response()->json([
                    'message' => "NIK {$validated['nik']} sudah terdaftar sebagai Muzakki.",
                ], 422);
            }
        }

        if (!empty($validated['no_hp'])) {
            $cleanHp = preg_replace('/\D/', '', $validated['no_hp']);
            $dupHp = Muzakki::where('tipe_muzakki', 'terdaftar')
                ->whereNotNull('no_hp')
                ->get(['id', 'no_hp'])
                ->first(fn ($m) => preg_replace('/\D/', '', (string) $m->no_hp) === $cleanHp);
            if ($dupHp) {
                return response()->json([
                    'message' => "Nomor HP {$validated['no_hp']} sudah terdaftar sebagai Muzakki.",
                ], 422);
            }
        }

        if (!empty($validated['email'])) {
            $op = Muzakki::likeOperator();
            $dupEmail = Muzakki::where('tipe_muzakki', 'terdaftar')
                ->where('email', $op, trim($validated['email']))
                ->exists();
            if ($dupEmail) {
                return response()->json([
                    'message' => "Email {$validated['email']} sudah terdaftar sebagai Muzakki.",
                ], 422);
            }
        }

        $kategoriDefault = !empty($validated['kategori'])
            ? $validated['kategori']
            : (!empty($validated['nip']) ? 'Dosen & Staf UNSIL' : 'Muzakki Umum');

        $kesepakatan = $validated['kesepakatan_zakat'] ?? null;
        if (is_string($kesepakatan)) {
            $decoded = json_decode($kesepakatan, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $kesepakatan = $decoded;
            }
        }

        $nominalTotal = isset($validated['nominal']) ? (float) $validated['nominal'] : null;
        $jenisZakatSummary = $validated['jenis_zakat'] ?? null;

        if (is_array($kesepakatan) && count($kesepakatan) > 0) {
            $sum = 0;
            $labels = [];
            foreach ($kesepakatan as $item) {
                if (is_array($item)) {
                    $sum += Muzakki::extractKesepakatanNominal($item);
                    if (!empty($item['jenis'])) {
                        $labels[] = $item['jenis'];
                    } elseif (!empty($item['komponen'])) {
                        $labels[] = $item['komponen'];
                    }
                }
            }
            if ($nominalTotal === null || $nominalTotal <= 0) {
                $nominalTotal = $sum;
            }
            if (empty($jenisZakatSummary) && count($labels) > 0) {
                $jenisZakatSummary = implode(', ', array_unique($labels));
            }
        }

        $generatedPassword = null;
        $emailForAccount = null;

        $muzakki = DB::transaction(function () use (
            $validated,
            $kategoriDefault,
            $kesepakatan,
            $nominalTotal,
            $jenisZakatSummary,
            &$generatedPassword,
            &$emailForAccount
        ) {
            $created = Muzakki::create([
                'nama'              => $validated['nama'],
                'nik'               => !empty($validated['nik']) ? preg_replace('/\D/', '', $validated['nik']) : null,
                'nip'               => $validated['nip'] ?? null,
                'jenis_kelamin'     => $validated['jenis_kelamin'] ?? null,
                'tempat_lahir'      => $validated['tempat_lahir'] ?? null,
                'tanggal_lahir'     => $validated['tanggal_lahir'] ?? null,
                'pekerjaan'         => $validated['pekerjaan'] ?? null,
                'alamat_lengkap'    => $validated['alamat_lengkap'] ?? null,
                'email'             => $validated['email'] ?? null,
                'no_hp'             => $validated['no_hp'] ?? null,
                'kategori'          => $kategoriDefault,
                'unit_kerja'        => $validated['unit_kerja'] ?? ($kategoriDefault === 'Muzakki Umum' ? 'Masyarakat Umum' : null),
                'jenis_zakat'       => $jenisZakatSummary,
                'frekuensi'         => $validated['frekuensi'] ?? null,
                'nominal'           => $nominalTotal,
                'metode_pembayaran' => $validated['metode_pembayaran'] ?? null,
                'pilihan_bank'      => $validated['pilihan_bank'] ?? null,
                'pilihan_ewallet'   => $validated['pilihan_ewallet'] ?? null,
                'kesepakatan_zakat' => $kesepakatan,
                'tipe_muzakki'      => 'terdaftar',
            ]);

            if (!empty($validated['no_hp'])) {
                $candidateEmail = ($validated['email'] ?? null) ?: ($validated['no_hp'] . '@muzakki.unsil');
                $existingUser = User::where('no_hp', $validated['no_hp'])
                    ->orWhere('email', $candidateEmail)
                    ->when(!empty($validated['nip']), fn ($q) => $q->orWhere('nip', $validated['nip']))
                    ->first();

                if (!$existingUser) {
                    $generatedPassword = Str::random(10);
                    $emailForAccount = $candidateEmail;

                    User::create([
                        'name'           => $validated['nama'],
                        'email'          => $emailForAccount,
                        'password'       => Hash::make($generatedPassword),
                        'role'           => 'muzakki',
                        'nip'            => $validated['nip'] ?? null,
                        'no_hp'          => $validated['no_hp'],
                        'unit_kerja'     => $validated['unit_kerja'] ?? null,
                        'is_first_login' => true,
                        'temp_password'  => null,
                    ]);
                }
            }

            return $created;
        });

        $accountCreated = $generatedPassword !== null;
        $whatsappSent = false;
        $emailSent = false;

        if ($accountCreated && !empty($validated['no_hp'])) {
            $whatsappSent = $this->sendWhatsAppCredentials(
                $validated['no_hp'],
                $validated['nama'],
                $emailForAccount,
                $generatedPassword
            );

            if (!empty($validated['email']) && filter_var($validated['email'], FILTER_VALIDATE_EMAIL)) {
                $emailSent = $this->sendEmailCredentials(
                    $validated['email'],
                    $validated['nama'],
                    $validated['email'],
                    $generatedPassword
                );
            }

            Log::info("User account created for muzakki: {$validated['nama']}", [
                'muzakki_id'    => $muzakki->id,
                'whatsapp_sent' => $whatsappSent,
                'email_sent'    => $emailSent,
            ]);
        }

        $message = 'Pendaftaran Muzakki berhasil! Anda kini terdaftar sebagai Muzakki UPZ Zakat UNSIL.';
        if ($accountCreated && !$whatsappSent && !$emailSent) {
            $message = 'Pendaftaran Muzakki berhasil, namun pengiriman kredensial login via WhatsApp/Email gagal. Silakan hubungi admin UPZ untuk mendapatkan akses portal Muzakki.';
        }

        return response()->json([
            'success'         => true,
            'message'         => $message,
            'account_created' => $accountCreated,
            'whatsapp_sent'   => $whatsappSent,
            'email_sent'      => $emailSent,
            'data'            => $muzakki,
        ], 201);
    }

    /**
     * GET /api/muzakki
     */
    public function index(Request $request)
    {
        $op = Muzakki::likeOperator();
        $query = Muzakki::where('tipe_muzakki', 'terdaftar')->withCount('transaksi');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search, $op) {
                $q->where('nama', $op, "%{$search}%")
                  ->orWhere('nik', $op, "%{$search}%")
                  ->orWhere('nip', $op, "%{$search}%")
                  ->orWhere('email', $op, "%{$search}%")
                  ->orWhere('no_hp', $op, "%{$search}%")
                  ->orWhere('unit_kerja', $op, "%{$search}%")
                  ->orWhere('pekerjaan', $op, "%{$search}%")
                  ->orWhere('alamat_lengkap', $op, "%{$search}%")
                  ->orWhere('tempat_lahir', $op, "%{$search}%")
                  ->orWhere('kategori', $op, "%{$search}%");
            });
        }

        if ($kategori = $request->query('kategori')) {
            if ($kategori === 'dosen_staf' || $kategori === 'dosen/staf' || $kategori === 'unsil') {
                $query->dosenStaf();
            } elseif ($kategori === 'umum') {
                $query->umum();
            }
        }

        $perPage = min((int) $request->query('per_page', 10), 100);
        $data = $query->orderByDesc('created_at')->paginate($perPage);

        $totalDosenStaf = Muzakki::where('tipe_muzakki', 'terdaftar')->dosenStaf()->count();
        $totalUmum = Muzakki::where('tipe_muzakki', 'terdaftar')->umum()->count();

        return response()->json([
            'data' => $data->items(),
            'meta' => [
                'current_page'     => $data->currentPage(),
                'last_page'        => $data->lastPage(),
                'per_page'         => $data->perPage(),
                'total'            => $data->total(),
                'total_dosen_staf' => $totalDosenStaf,
                'total_umum'       => $totalUmum,
            ],
        ]);
    }

    /**
     * GET /api/muzakki/options
     */
    public function options(Request $request)
    {
        $search = $request->query('search', '');
        $op = Muzakki::likeOperator();

        $data = Muzakki::where('tipe_muzakki', 'terdaftar')
            ->when($search, fn ($q) => $q->where('nama', $op, "%{$search}%"))
            ->orderBy('nama')
            ->limit(30)
            ->get(['id', 'nama', 'unit_kerja', 'kategori']);

        return response()->json($data);
    }

    /**
     * POST /api/muzakki
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama'              => 'required|string|max:150',
            'nik'               => 'nullable|string|max:30',
            'nip'               => 'nullable|string|max:30',
            'jenis_kelamin'     => 'nullable|string|max:20',
            'tempat_lahir'      => 'nullable|string|max:100',
            'tanggal_lahir'     => 'nullable|string|max:50',
            'pekerjaan'         => 'nullable|string|max:100',
            'alamat_lengkap'    => 'nullable|string',
            'email'             => 'nullable|email|max:100',
            'no_hp'             => 'nullable|string|max:25',
            'kategori'          => 'nullable|string|max:50',
            'unit_kerja'        => 'nullable|string|max:200',
            'jenis_zakat'       => 'nullable|string|max:200',
            'frekuensi'         => 'nullable|string|max:100',
            'nominal'           => 'nullable|numeric|min:0',
            'metode_pembayaran' => 'nullable|string|max:100',
            'pilihan_bank'      => 'nullable|string|max:100',
            'pilihan_ewallet'   => 'nullable|string|max:100',
            'kesepakatan_zakat' => 'nullable|array',
        ]);

        $validated['tipe_muzakki'] = 'terdaftar';
        $muzakki = Muzakki::create($validated);

        return response()->json($muzakki, 201);
    }

    /**
     * PUT /api/muzakki/{muzakki}
     */
    public function update(Request $request, Muzakki $muzakki)
    {
        $validated = $request->validate([
            'nama'              => 'sometimes|required|string|max:150',
            'nik'               => 'nullable|string|max:30',
            'nip'               => 'nullable|string|max:30',
            'jenis_kelamin'     => 'nullable|string|max:20',
            'tempat_lahir'      => 'nullable|string|max:100',
            'tanggal_lahir'     => 'nullable|string|max:50',
            'pekerjaan'         => 'nullable|string|max:100',
            'alamat_lengkap'    => 'nullable|string',
            'email'             => 'nullable|email|max:100',
            'no_hp'             => 'nullable|string|max:25',
            'kategori'          => 'nullable|string|max:50',
            'unit_kerja'        => 'nullable|string|max:200',
            'jenis_zakat'       => 'nullable|string|max:200',
            'frekuensi'         => 'nullable|string|max:100',
            'nominal'           => 'nullable|numeric|min:0',
            'metode_pembayaran' => 'nullable|string|max:100',
            'pilihan_bank'      => 'nullable|string|max:100',
            'pilihan_ewallet'   => 'nullable|string|max:100',
            'kesepakatan_zakat' => 'nullable|array',
        ]);

        $muzakki->update($validated);

        return response()->json($muzakki);
    }

    /**
     * DELETE /api/muzakki/{muzakki}
     */
    public function destroy(Muzakki $muzakki)
    {
        $hadTransactions = $muzakki->transaksi()->count();

        DB::transaction(function () use ($muzakki) {
            // Hanya hapus akun User ber-role muzakki (jangan pernah menghapus admin/operator)
            if (!empty($muzakki->no_hp) || !empty($muzakki->email) || !empty($muzakki->nip)) {
                $user = User::where('role', 'muzakki')
                    ->where(function ($q) use ($muzakki) {
                        $added = false;
                        if (!empty($muzakki->no_hp)) {
                            $q->where('no_hp', $muzakki->no_hp);
                            $added = true;
                        }
                        if (!empty($muzakki->email)) {
                            $added ? $q->orWhere('email', $muzakki->email) : $q->where('email', $muzakki->email);
                            $added = true;
                        }
                        if (!empty($muzakki->nip)) {
                            $added ? $q->orWhere('nip', $muzakki->nip) : $q->where('nip', $muzakki->nip);
                        }
                    })->first();

                if ($user) {
                    $user->tokens()->delete();
                    $user->delete();
                    Log::info('Muzakki user account deleted along with muzakki', [
                        'user_id'    => $user->id,
                        'muzakki_id' => $muzakki->id,
                    ]);
                }
            }

            $muzakki->delete();
        });

        $msg = $hadTransactions > 0
            ? "Muzakki berhasil dihapus. {$hadTransactions} riwayat transaksi tetap tersimpan di pembukuan."
            : 'Muzakki berhasil dihapus.';

        return response()->json(['message' => $msg]);
    }
}
