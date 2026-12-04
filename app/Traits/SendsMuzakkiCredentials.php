<?php

namespace App\Traits;

use App\Mail\MuzakkiCredentialsMail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

trait SendsMuzakkiCredentials
{
    /**
     * Kirim kredensial login muzakki melalui layanan WhatsApp (Baileys).
     */
    protected function sendWhatsAppCredentials(string $phone, string $nama, string $loginIdentifier, string $password): bool
    {
        try {
            $whatsappServiceUrl = rtrim((string) env('WHATSAPP_SERVICE_URL', 'http://localhost:3001'), '/');

            $frontendUrl = rtrim((string) (env('FRONTEND_URL') ?: env('APP_URL', 'https://upz.unsil.ac.id')), '/');
            if (str_contains($frontendUrl, 'backend') || str_contains($frontendUrl, ':8000')) {
                $frontendUrl = 'https://upz-zakat-unsil.vercel.app';
            }
            $loginUrl = "{$frontendUrl}/muzakki/masuk";

            $message = "🔐 *Akun UPZ Zakat UNSIL Anda*\n\n"
                . "Assalamu'alaikum *{$nama}*,\n\n"
                . "Akun muzakki Anda telah berhasil dibuat!\n\n"
                . "📧 Email/No HP: *{$loginIdentifier}*\n"
                . "🔑 Password: *{$password}*\n\n"
                . "Silakan login di:\n"
                . "{$loginUrl}\n\n"
                . "⚠️ *Penting:* Segera ganti password Anda setelah login pertama kali untuk keamanan akun.\n\n"
                . "_Pesan otomatis dari UPZ Zakat Universitas Siliwangi_";

            $headers = [];
            $apiKey = env('WHATSAPP_API_KEY');
            if (!empty($apiKey)) {
                $headers['x-api-key'] = $apiKey;
            }

            $response = Http::timeout(10)
                ->withHeaders($headers)
                ->post("{$whatsappServiceUrl}/send", [
                    'phone'   => $phone,
                    'message' => $message,
                ]);

            if ($response->successful()) {
                Log::info('WhatsApp credentials sent successfully', ['phone' => $phone]);
                return true;
            }

            Log::error('Failed to send WhatsApp credentials', [
                'phone'  => $phone,
                'status' => $response->status(),
            ]);
            return false;
        } catch (\Throwable $e) {
            Log::error('WhatsApp service error: ' . $e->getMessage(), [
                'phone'     => $phone,
                'exception' => get_class($e),
            ]);
            return false;
        }
    }

    /**
     * Kirim kredensial login muzakki melalui email.
     */
    protected function sendEmailCredentials(string $email, string $nama, string $emailForLogin, string $password): bool
    {
        try {
            Mail::to($email)->send(new MuzakkiCredentialsMail(
                $nama,
                $emailForLogin,
                $password
            ));

            Log::info('Email credentials sent successfully', ['email' => $email]);
            return true;
        } catch (\Throwable $e) {
            Log::error('Email service error: ' . $e->getMessage(), [
                'email'     => $email,
                'exception' => get_class($e),
            ]);
            return false;
        }
    }
}
