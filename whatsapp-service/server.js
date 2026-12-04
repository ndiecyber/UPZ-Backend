import express from 'express';
import makeWASocket, { 
  DisconnectReason, 
  useMultiFileAuthState,
  fetchLatestBaileysVersion 
} from '@whiskeysockets/baileys';
import qrcode from 'qrcode-terminal';
import pino from 'pino';

const app = express();
app.use(express.json({ limit: '1mb' }));

// Tangani JSON body tidak valid agar selalu mengembalikan JSON (bukan HTML Express)
app.use((err, req, res, next) => {
  if (err instanceof SyntaxError && err.status === 400 && 'body' in err) {
    return res.status(400).json({
      success: false,
      message: 'Format JSON pada body permintaan tidak valid.',
      error: 'Format JSON tidak valid.',
    });
  }
  return next(err);
});

const API_KEY = process.env.WHATSAPP_API_KEY || '';

function requireApiKey(req, res, next) {
  if (!API_KEY) {
    return next();
  }
  const provided =
    req.headers['x-api-key'] ||
    (req.headers.authorization?.startsWith('Bearer ')
      ? req.headers.authorization.slice(7)
      : '');
  if (provided !== API_KEY) {
    return res.status(401).json({
      success: false,
      message: 'Akses ditolak: API key tidak valid.',
      error: 'Akses ditolak: API key tidak valid.',
    });
  }
  return next();
}

let sock = null;
let qrCodeData = null;
let isConnected = false;
let reconnectTimer = null;
let reconnectAttempt = 0;

const logger = pino({ level: 'silent' }); // Silent untuk production

function scheduleReconnect() {
  if (reconnectTimer) return;
  const delayMs = Math.min(30000, 2000 * Math.pow(2, reconnectAttempt));
  reconnectAttempt += 1;
  console.log(`⏳ Mencoba menghubungkan ulang WhatsApp dalam ${Math.round(delayMs / 1000)} detik...`);
  reconnectTimer = setTimeout(() => {
    reconnectTimer = null;
    connectToWhatsApp();
  }, delayMs);
}

// Initialize WhatsApp connection
async function connectToWhatsApp() {
  try {
    const { state, saveCreds } = await useMultiFileAuthState('./auth_info_baileys');
    const { version } = await fetchLatestBaileysVersion();

    sock = makeWASocket({
      version,
      logger,
      printQRInTerminal: true,
      auth: state,
      getMessage: async () => ({ conversation: '' })
    });

    sock.ev.on('connection.update', (update) => {
      const { connection, lastDisconnect, qr } = update;

      if (qr) {
        qrCodeData = qr;
        qrcode.generate(qr, { small: true });
        console.log('📱 Scan QR code untuk menghubungkan WhatsApp');
      }

      if (connection === 'close') {
        const shouldReconnect = lastDisconnect?.error?.output?.statusCode !== DisconnectReason.loggedOut;
        console.log('Koneksi terputus, reconnect:', shouldReconnect);
        isConnected = false;

        if (shouldReconnect) {
          scheduleReconnect();
        }
      } else if (connection === 'open') {
        console.log('✅ WhatsApp terhubung!');
        isConnected = true;
        qrCodeData = null;
        reconnectAttempt = 0;
        if (reconnectTimer) {
          clearTimeout(reconnectTimer);
          reconnectTimer = null;
        }
      }
    });

    sock.ev.on('creds.update', saveCreds);
  } catch (error) {
    console.error('❌ Gagal menginisialisasi koneksi WhatsApp:', error);
    isConnected = false;
    scheduleReconnect();
  }
}

// Format nomor WhatsApp ke format internasional
function formatPhoneNumber(phone) {
  // Hapus karakter non-digit
  let cleaned = String(phone).replace(/\D/g, '');
  if (cleaned.length < 8) {
    return null;
  }

  // Jika diawali 0, ganti dengan 62
  if (cleaned.startsWith('0')) {
    cleaned = '62' + cleaned.substring(1);
  }

  // Jika belum ada kode negara, tambahkan 62
  if (!cleaned.startsWith('62')) {
    cleaned = '62' + cleaned;
  }

  return cleaned + '@s.whatsapp.net';
}

// Endpoint untuk mengirim pesan
app.post('/send', requireApiKey, async (req, res) => {
  try {
    const { phone, message } = req.body || {};

    if (typeof phone !== 'string' || !phone.trim() || typeof message !== 'string' || !message.trim()) {
      return res.status(400).json({
        success: false,
        message: 'Parameter phone dan message wajib berupa teks dan tidak boleh kosong.',
        error: 'Parameter phone dan message wajib berupa teks dan tidak boleh kosong.'
      });
    }

    const formattedPhone = formatPhoneNumber(phone);
    if (!formattedPhone) {
      return res.status(400).json({
        success: false,
        message: 'Format nomor telepon tidak valid (minimal 8 digit angka).',
        error: 'Format nomor telepon tidak valid (minimal 8 digit angka).'
      });
    }

    if (!isConnected || !sock) {
      return res.status(503).json({
        success: false,
        message: 'WhatsApp belum terhubung. Silakan scan QR code terlebih dahulu.',
        error: 'WhatsApp belum terhubung. Silakan scan QR code terlebih dahulu.',
        qrAvailable: !!qrCodeData
      });
    }

    // Kirim pesan
    await sock.sendMessage(formattedPhone, { text: message });

    console.log(`✅ Pesan terkirim ke ${phone}`);

    return res.json({
      success: true,
      message: 'Pesan berhasil dikirim',
      to: phone
    });

  } catch (error) {
    console.error('❌ Error mengirim pesan:', error);
    return res.status(500).json({
      success: false,
      message: 'Gagal mengirim pesan WhatsApp. Silakan coba lagi nanti.',
      error: 'Gagal mengirim pesan WhatsApp.'
    });
  }
});

// Endpoint untuk cek status koneksi
app.get('/status', requireApiKey, (req, res) => {
  res.json({
    connected: isConnected,
    qrAvailable: !!qrCodeData,
    qr: qrCodeData
  });
});

// Endpoint untuk mendapatkan QR code
app.get('/qr', requireApiKey, (req, res) => {
  if (qrCodeData) {
    res.json({
      success: true,
      qr: qrCodeData,
      message: 'Scan QR code dengan WhatsApp Anda'
    });
  } else if (isConnected) {
    res.json({
      success: true,
      message: 'WhatsApp sudah terhubung, tidak perlu scan QR'
    });
  } else {
    res.json({
      success: false,
      message: 'QR code belum tersedia, tunggu sebentar...'
    });
  }
});

// Health check
app.get('/health', (req, res) => {
  res.json({ status: 'ok', service: 'UPZ WhatsApp Service' });
});

const PORT = process.env.PORT || 3001;

app.listen(PORT, () => {
  console.log(`🚀 WhatsApp Service berjalan di port ${PORT}`);
  connectToWhatsApp();
});
