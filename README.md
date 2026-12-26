# Smart NFC Attendance System

Sistem absensi mahasiswa berbasis **IoT (ESP32 + MFRC522 NFC/RFID)** dengan dashboard administrasi **Laravel**, database lokal **MySQL (Laragon)**, serta dukungan **LCD 16x2 I2C, Buzzer 5V (transistor NPN), dan LED indikator** tanpa tombol fisik.

---

## Arsitektur Sistem

```mermaid
flowchart LR
    Card["Kartu NFC / RFID"] -->|13.56 MHz| RC522["MFRC522 (SPI 3.3V)"]
    RC522 --> ESP["ESP32 DevKit V1"]
    ESP --> LCD["LCD 16x2 I2C"]
    ESP --> Buzzer["Buzzer 5V (Transistor NPN)"]
    ESP --> LED["LED Merah & Hijau"]
    ESP -->|"HTTP REST + Bearer Token"| API["Laravel API (/api/device/nfc/*)"]
    API --> DB["MySQL (Laragon)"]
    Web["Dashboard Admin Web"] <--> API
```

## Fitur Utama

- **Absensi otomatis tanpa tombol fisik**:
  - Tap ke-1 → otomatis **Check-In** (`Hadir` / `Terlambat` mengikuti jam masuk di Pengaturan).
  - Jeda *anti double-tap* (`NFC_SCAN_COOLDOWN_SECONDS`, default `60` detik).
  - Tap ke-2 → otomatis **Check-Out**.
  - Tap ke-3+ → ditolak (`HTTP 409`).
- **Pendaftaran kartu NFC dari web (tanpa tombol fisik)**:
  - Admin klik **Daftar kartu** di halaman **NFC & Perangkat** → LCD ESP32 otomatis menampilkan mode daftar → mahasiswa cukup menempelkan kartu baru pada reader MFRC522.
  - Mendukung ganti kartu dan lepas tautan kartu jika kartu hilang/rusak.
- **Monitoring real-time**: tabel riwayat perangkat diperbarui otomatis tiap 5 detik.
- **Manajemen mahasiswa & filter dinamis** (pencarian, jurusan, program studi, kelas, status).
- **Laporan absensi per hari & kelas** lengkap dengan fitur **Ekspor CSV**.
- **Scheduler alpha otomatis**: setiap hari kerja pukul `23:59` (`Asia/Jakarta`).
- **Firmware ESP32 siap pakai** di [`firmware/smart_nfc_esp32/`](firmware/smart_nfc_esp32/).

## Komponen Perangkat Keras

- ESP32 DevKit V1
- Sensor NFC/RFID **MFRC522** (wajib **3.3V**)
- LCD **16x2 I2C** (PCF8574)
- **Buzzer 5V** + transistor NPN (BC547 / 2N2222 / S8050) + resistor 1 kΩ
- **LED Hijau** & **LED Merah** + resistor 220–330 Ω

Detail lengkap skema rangkaian & troubleshooting tersedia di [`docs/device-integration.md`](docs/device-integration.md).

## Instalasi Lokal (Laragon)

```bash
git clone https://github.com/firnandahabib34-gif/smart-nfc-attendance-system.git
cd smart-nfc-attendance-system

composer install
npm install
npm run build

cp .env.example .env
php artisan key:generate
```

1. Nyalakan **MySQL** di Laragon dan buat database `smart_nfc_attendance`.
2. Atur koneksi database dan token perangkat di `.env`:
   ```env
   APP_TIMEZONE=Asia/Jakarta
   DB_DATABASE=smart_nfc_attendance
   NFC_DEVICE_TOKEN=isi-token-acak-panjang
   ```
3. Jalankan migrasi & seeder akun admin:
   ```bash
   php artisan migrate --seed
   ```
   *(Akun admin default hasil seeder: `admin@smartnfc.com` / `admin12345` — segera ganti setelah login).*
4. Jalankan server agar dapat dijangkau ESP32 pada Wi-Fi yang sama:
   ```bash
   php artisan serve --host=0.0.0.0 --port=8000
   ```

## Konfigurasi ESP32 (PlatformIO)

1. Buka folder `firmware/smart_nfc_esp32/` sebagai project di **PlatformIO (VS Code)**.
2. Salin `include/config.example.h` menjadi `include/config.h` *(sudah masuk `.gitignore`)* lalu isi Wi-Fi (2.4 GHz), IP laptop (`ipconfig`), dan `DEVICE_TOKEN` yang sama dengan `.env`.
3. Library (`MFRC522`, `LiquidCrystal_I2C`, `ArduinoJson`) akan otomatis terpasang melalui `platformio.ini`.
4. Klik **Upload** (atau jalankan `pio run -t upload`) dan pantau lewat Serial Monitor `115200` baud.

## Endpoint API Perangkat

Semua endpoint menggunakan header `Authorization: Bearer <NFC_DEVICE_TOKEN>`.

- `GET /api/device/nfc/status` — cek status server & mode daftar kartu aktif.
- `POST /api/device/nfc/scan` — proses tap kartu otomatis (check-in / check-out / auto-enroll).
- `POST /api/device/nfc/enroll` — daftar/perbarui kartu langsung berdasarkan NIM.

## Menjalankan Pengujian

```bash
php artisan test
```

## Lisensi

Proyek pembelajaran Politeknik Negeri Batam — menggunakan framework Laravel (MIT License).
