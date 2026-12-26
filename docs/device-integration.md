# Integrasi Perangkat IoT (ESP32 + MFRC522)

Panduan ini menjelaskan skema rangkaian (wiring), konfigurasi server lokal **Laragon**, upload firmware ESP32, dan kontrak REST API untuk **Smart NFC Attendance System**.

> **Peringatan Penting:** Modul **MFRC522 WAJIB disuplai 3.3V** (jangan dihubungkan ke 5V/VIN karena dapat merusak modul secara permanen).

---

## 1. Skema Rangkaian (Wiring)

### A. MFRC522 (SPI — 3.3V)
| Pin MFRC522 | Pin ESP32 | Keterangan |
|---|---|---|
| VCC (3.3V) | **3V3** | WAJIB 3.3V |
| GND | GND | Ground bersama |
| SDA (SS) | **GPIO 5** | Chip Select (SS) |
| SCK | **GPIO 18** | Hardware SPI Clock |
| MOSI | **GPIO 23** | Hardware SPI MOSI |
| MISO | **GPIO 19** | Hardware SPI MISO |
| RST | **GPIO 4** | Reset |
| IRQ | *(kosong)* | Tidak dipakai |

### B. LCD 16x2 I2C (PCF8574 — 5V)
| Pin LCD I2C | Pin ESP32 | Keterangan |
|---|---|---|
| VCC | **5V / VIN** | Suplai backlight & kontras |
| GND | GND | Ground bersama |
| SDA | **GPIO 21** | Hardware I2C SDA |
| SCL | **GPIO 22** | Hardware I2C SCL |

*(Alamat I2C umumnya `0x27`, jika layar kosong coba `0x3F` di `config.h` dan putar trimpot biru di belakang LCD).*

### C. Buzzer 5V via Transistor NPN (misal BC547 / 2N2222 / S8050)
ESP32 bekerja pada logika 3.3V sehingga buzzer 5V dikendalikan melalui transistor NPN:

| Komponen | Terhubung ke |
|---|---|
| **ESP32 GPIO 25** | Resistor **1 kΩ** → kaki **Basis (B)** transistor |
| Kaki **Emitter (E)** transistor | **GND** |
| Kaki **Collector (C)** transistor | Pin **Negatif (-)** buzzer 5V |
| Pin **Positif (+)** buzzer 5V | **5V / VIN** ESP32 |

*(Tips: jika buzzer bersifat induktif/pasif, opsional tambahkan dioda 1N4148/1N4007 paralel terbalik di kedua kaki buzzer).*

### D. LED Indikator
| Komponen | Pin ESP32 | Keterangan |
|---|---|---|
| LED Hijau (+) | **GPIO 26** → resistor 220–330 Ω | Katoda (-) ke GND |
| LED Merah (+) | **GPIO 27** → resistor 220–330 Ω | Katoda (-) ke GND |

---

## 2. Persiapan Server Lokal (Laragon)

1. Pastikan **MySQL** di Laragon menyala dan buat database `smart_nfc_attendance`.
2. Konfigurasi `.env`:
   ```env
   APP_TIMEZONE=Asia/Jakarta
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=smart_nfc_attendance
   DB_USERNAME=root
   DB_PASSWORD=

   NFC_DEVICE_TOKEN=ganti-dengan-token-acak-panjang
   NFC_SCAN_COOLDOWN_SECONDS=60
   NFC_ENROLLMENT_TTL_SECONDS=120
   ```
3. Jalankan migrasi dan seeder:
   ```bash
   php artisan migrate --seed
   ```
4. Cek IPv4 laptop pada Wi-Fi yang sama dengan ESP32:
   ```powershell
   ipconfig
   ```
   Contoh hasil: `192.168.1.100`.
5. Jalankan Laravel agar bisa diakses dari jaringan lokal (bukan hanya `127.0.0.1`):
   ```bash
   php artisan serve --host=0.0.0.0 --port=8000
   ```
6. Jika ESP32 gagal terhubung (`SERVER OFFLINE`), izinkan port **8000** (TCP Inbound) pada **Windows Defender Firewall** untuk jaringan *Private*.

*(Opsional: untuk produksi/internet publik gunakan domain **HTTPS** dan ganti `WiFiClient` menjadi `WiFiClientSecure` dengan sertifikat CA server).*

---

## 3. Setup Firmware ESP32 (PlatformIO / VS Code)

Struktur folder firmware sudah mengikuti standar **PlatformIO**:
```text
firmware/smart_nfc_esp32/
├── platformio.ini
├── include/
│   ├── config.example.h
│   └── config.h          (dibuat manual, otomatis di-ignore Git)
└── src/
    └── main.cpp
```

Langkah upload:
1. Buka VS Code dengan ekstensi **PlatformIO IDE**.
2. Klik **Open Project** lalu pilih folder `firmware/smart_nfc_esp32`.
3. Salin `include/config.example.h` menjadi `include/config.h`, lalu isi:
   - `WIFI_SSID` dan `WIFI_PASSWORD` (wajib Wi-Fi **2.4 GHz**)
   - `API_BASE_URL` (contoh: `http://192.168.1.100:8000`)
   - `DEVICE_TOKEN` (harus sama persis dengan `NFC_DEVICE_TOKEN` di `.env`)
4. Library (`MFRC522`, `LiquidCrystal_I2C`, `ArduinoJson`) otomatis diunduh dari `platformio.ini` saat build pertama.
5. Klik **PlatformIO: Upload** (atau jalankan `pio run -t upload` di terminal folder tersebut), lalu pantau log lewat **Serial Monitor** (`115200` baud).

---

## 4. Alur Kerja (Tanpa Tombol Fisik)

### A. Pendaftaran Kartu Mahasiswa (Web → Tap)
1. Buka menu **NFC & Perangkat** di web.
2. Tambahkan mahasiswa (jika belum ada), lalu klik tombol **Daftar kartu**.
3. LCD ESP32 otomatis berganti ke `MODE DAFTAR NFC` / `NIM:<nim>` dalam ~3 detik.
4. Tempelkan kartu NFC baru pada reader MFRC522.
5. Server menautkan UID kartu (HEX huruf besar tanpa pemisah, mis. `A1B2C3D4`), mengakhiri mode daftar, dan LCD menampilkan `KARTU TERDAFTAR`.

### B. Absensi Harian Otomatis (Auto Check-In / Check-Out)
- **Tap ke-1** → otomatis **Check-In** (`present` jika `<= attendance_start`, `late` jika `> attendance_start`).
- **Tap sebelum jeda cooldown (`60 detik`)** → diabaikan (`HTTP 429`) untuk mencegah *double-tap* tidak sengaja.
- **Tap ke-2 (setelah cooldown)** → otomatis **Check-Out**.
- **Tap ke-3 dan seterusnya** → ditolak (`HTTP 409`).
- **Kartu belum terdaftar** → ditolak (`HTTP 404`) dan UID tercatat di log perangkat web.

---

## 5. Kontrak API

Semua endpoint memerlukan header:
```http
Authorization: Bearer <NFC_DEVICE_TOKEN>
Content-Type: application/json
Accept: application/json
```

| Method & Endpoint | Fungsi |
|---|---|
| `GET /api/device/nfc/status` | Ping server, waktu WIB, dan info `pending_enrollment` aktif |
| `POST /api/device/nfc/scan` | Absen otomatis (check-in/out) **atau** enrollment jika mode daftar aktif |
| `POST /api/device/nfc/enroll` | Registrasi kartu langsung dengan `{ "student_number", "nfc_uid", "device_id" }` |

### Contoh Payload `POST /api/device/nfc/scan`
```json
{
  "nfc_uid": "A1B2C3D4",
  "device_id": "ESP32-NFC-01"
}
```

### Contoh Respons `200 OK`
```json
{
  "event": "attendance_check_in",
  "status": "present",
  "student_number": "2026001",
  "name": "Budi Santoso",
  "time": "07:15",
  "message": "Absen masuk berhasil",
  "line1": "HADIR 07:15",
  "line2": "Budi Santoso"
}
```

### Pola Indikator LED & Buzzer
| Kondisi | LCD | LED | Buzzer |
|---|---|---|---|
| Check-in tepat waktu | `HADIR HH:MM` | Hijau ON | 1× beep pendek |
| Check-out / Daftar sukses | `PULANG HH:MM` / `KARTU TERDAFTAR` | Hijau ON | 2× beep pendek |
| Check-in terlambat | `TERLAMBAT HH:MM` | Hijau + Merah kedip | 2× beep sedang |
| Cooldown / Sudah absen | `TUNGGU SEBENTAR` / `SUDAH ABSEN` | Merah kedip | 2× beep singkat |
| Kartu tak dikenal / Error | `TIDAK TERDAFTAR` / `SERVER OFFLINE` | Merah ON | 1× beep panjang |
