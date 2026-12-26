#pragma once

// Salin file ini menjadi "include/config.h" lalu sesuaikan nilainya.
// JANGAN commit include/config.h ke GitHub karena berisi password Wi-Fi & token API.

// ===== Wi-Fi (wajib 2.4 GHz, satu jaringan dengan laptop/Laragon) =====
#define WIFI_SSID       "NAMA_WIFI_ANDA"
#define WIFI_PASSWORD   "PASSWORD_WIFI_ANDA"

// ===== Server Laravel (Laragon lokal) =====
// Cek IP laptop lewat Command Prompt: ipconfig -> IPv4 Address
// Jalankan server: php artisan serve --host=0.0.0.0 --port=8000
#define API_BASE_URL    "http://192.168.1.100:8000"
#define DEVICE_TOKEN    "ISI_SAMA_DENGAN_NFC_DEVICE_TOKEN_DI_ENV"
#define DEVICE_ID       "ESP32-NFC-01"

// ===== Alamat I2C LCD 16x2 (umumnya 0x27 atau 0x3F) =====
#define LCD_I2C_ADDR    0x27
#define LCD_COLS        16
#define LCD_ROWS        2

// ===== Mapping Pin ESP32 DevKit V1 =====
// MFRC522 (SPI — WAJIB 3.3V!)
#define PIN_RC522_SS    5
#define PIN_RC522_RST   4
// SCK=18, MISO=19, MOSI=23 (hardware SPI default ESP32)

// LCD I2C: SDA=21, SCL=22 (hardware I2C default ESP32, VCC=5V/VIN)

// Output indikator (tanpa tombol fisik)
#define PIN_BUZZER      25   // Ke Basis transistor NPN (BC547/2N2222/S8050) lewat resistor 1k ohm
#define PIN_LED_GREEN   26   // Lewat resistor 220-330 ohm ke GND
#define PIN_LED_RED     27   // Lewat resistor 220-330 ohm ke GND

// ===== Timing =====
#define STATUS_POLL_INTERVAL_MS   3000   // Cek mode daftar kartu dari web tiap 3 detik
#define LOCAL_HOLD_DEBOUNCE_MS    2500   // Cegah spam request jika kartu menempel terus
#define FEEDBACK_DISPLAY_MS       2500   // Lama pesan hasil tampil di LCD
#define WIFI_RETRY_INTERVAL_MS    5000
