/*
 * Smart NFC Attendance System — Firmware ESP32 + MFRC522 (PlatformIO)
 *
 * Komponen:
 *   - ESP32 DevKit V1
 *   - NFC/RFID Reader MFRC522 (SPI, WAJIB 3.3V!)
 *   - LCD 16x2 I2C (PCF8574)
 *   - Buzzer 5V (dikendalikan transistor NPN via GPIO 25)
 *   - LED Hijau & LED Merah (+ resistor 220-330 ohm)
 *
 * Cara pakai di PlatformIO (VS Code):
 *   1. Buka folder "firmware/smart_nfc_esp32" sebagai project PlatformIO
 *   2. Salin include/config.example.h menjadi include/config.h
 *   3. Isi Wi-Fi, IP Laragon (API_BASE_URL), dan DEVICE_TOKEN
 *   4. Klik Upload (ikon panah kanan) lalu buka Serial Monitor (115200 baud)
 */

#include <Arduino.h>
#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <SPI.h>
#include <MFRC522.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include "config.h"

MFRC522 rfid(PIN_RC522_SS, PIN_RC522_RST);
LiquidCrystal_I2C lcd(LCD_I2C_ADDR, LCD_COLS, LCD_ROWS);

bool enrollModeActive = false;
String enrollNim = "";
String lastUid = "";
unsigned long lastReadAt = 0;
unsigned long lastPollAt = 0;
unsigned long lastWifiAttempt = 0;
unsigned long feedbackUntil = 0;

void lcdShow(const String& line1, const String& line2) {
  String l1 = line1.substring(0, LCD_COLS);
  String l2 = line2.substring(0, LCD_COLS);
  while (l1.length() < LCD_COLS) l1 += ' ';
  while (l2.length() < LCD_COLS) l2 += ' ';

  lcd.setCursor(0, 0);
  lcd.print(l1);
  lcd.setCursor(0, 1);
  lcd.print(l2);
}

void setLeds(bool greenOn, bool redOn) {
  digitalWrite(PIN_LED_GREEN, greenOn ? HIGH : LOW);
  digitalWrite(PIN_LED_RED, redOn ? HIGH : LOW);
}

void beep(int count, int onMs, int offMs = 80) {
  for (int i = 0; i < count; i++) {
    digitalWrite(PIN_BUZZER, HIGH);
    delay(onMs);
    digitalWrite(PIN_BUZZER, LOW);
    if (i < count - 1) delay(offMs);
  }
}

void showIdleScreen() {
  setLeds(false, false);
  if (WiFi.status() != WL_CONNECTED) {
    lcdShow("WiFi Terputus", "Menyambung...");
    setLeds(false, true);
    return;
  }

  if (enrollModeActive) {
    lcdShow("MODE DAFTAR NFC", "NIM:" + enrollNim);
    setLeds(true, true);
    return;
  }

  lcdShow("SMART NFC READY", "Tempelkan Kartu");
}

void signalSuccess(const String& line1, const String& line2, bool doubleBeep = false) {
  lcdShow(line1, line2);
  setLeds(true, false);
  beep(doubleBeep ? 2 : 1, 110, 70);
  feedbackUntil = millis() + FEEDBACK_DISPLAY_MS;
}

void signalLate(const String& line1, const String& line2) {
  lcdShow(line1, line2);
  for (int i = 0; i < 2; i++) {
    setLeds(true, true);
    digitalWrite(PIN_BUZZER, HIGH);
    delay(160);
    digitalWrite(PIN_BUZZER, LOW);
    setLeds(false, false);
    delay(90);
  }
  setLeds(true, true);
  feedbackUntil = millis() + FEEDBACK_DISPLAY_MS;
}

void signalWarning(const String& line1, const String& line2) {
  lcdShow(line1, line2);
  for (int i = 0; i < 2; i++) {
    setLeds(false, true);
    digitalWrite(PIN_BUZZER, HIGH);
    delay(90);
    digitalWrite(PIN_BUZZER, LOW);
    setLeds(false, false);
    delay(80);
  }
  setLeds(false, true);
  feedbackUntil = millis() + FEEDBACK_DISPLAY_MS;
}

void signalError(const String& line1, const String& line2) {
  lcdShow(line1, line2);
  setLeds(false, true);
  beep(1, 550);
  feedbackUntil = millis() + FEEDBACK_DISPLAY_MS;
}

void connectWiFi() {
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  lcdShow("Menghubungkan", WIFI_SSID);

  int tries = 0;
  while (WiFi.status() != WL_CONNECTED && tries < 20) {
    delay(400);
    Serial.print(".");
    tries++;
  }
  Serial.println();

  if (WiFi.status() == WL_CONNECTED) {
    Serial.printf("WiFi OK! IP ESP32: %s\n", WiFi.localIP().toString().c_str());
    lcdShow("WiFi Terhubung!", WiFi.localIP().toString());
    beep(1, 80);
    delay(1000);
  } else {
    Serial.println("WiFi gagal terhubung.");
    lcdShow("WiFi Gagal!", "Cek config.h");
    setLeds(false, true);
    delay(1500);
  }
}

void pollServerStatus() {
  if (WiFi.status() != WL_CONNECTED) return;

  HTTPClient http;
  String url = String(API_BASE_URL) + "/api/device/nfc/status";
  http.setTimeout(3500);
  if (!http.begin(url)) return;

  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);
  http.addHeader("Accept", "application/json");

  int code = http.GET();
  if (code == 200) {
    String body = http.getString();
    JsonDocument doc;
    if (deserializeJson(doc, body) == DeserializationError::Ok) {
      JsonVariant pending = doc["pending_enrollment"];
      bool wasEnroll = enrollModeActive;
      String oldNim = enrollNim;

      if (!pending.isNull()) {
        enrollModeActive = true;
        enrollNim = String(pending["student_number"] | "");
      } else {
        enrollModeActive = false;
        enrollNim = "";
      }

      if (feedbackUntil == 0 && (wasEnroll != enrollModeActive || oldNim != enrollNim)) {
        showIdleScreen();
      }
    }
  } else if (code > 0) {
    Serial.printf("[STATUS] HTTP %d\n", code);
  }

  http.end();
}

String readCardUidHex() {
  String uid = "";
  for (byte i = 0; i < rfid.uid.size; i++) {
    if (rfid.uid.uidByte[i] < 0x10) uid += "0";
    uid += String(rfid.uid.uidByte[i], HEX);
  }
  uid.toUpperCase();
  return uid;
}

void sendCardScan(const String& uid) {
  if (WiFi.status() != WL_CONNECTED) {
    signalError("OFFLINE", "WiFi terputus");
    return;
  }

  lcdShow("Memproses...", uid);

  HTTPClient http;
  String url = String(API_BASE_URL) + "/api/device/nfc/scan";
  http.setTimeout(5000);
  if (!http.begin(url)) {
    signalError("URL ERROR", "Cek API_BASE_URL");
    return;
  }

  JsonDocument payload;
  payload["nfc_uid"] = uid;
  payload["device_id"] = DEVICE_ID;
  String requestBody;
  serializeJson(payload, requestBody);

  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");

  int code = http.POST(requestBody);
  String responseBody = http.getString();
  http.end();

  Serial.printf("[SCAN] UID=%s HTTP=%d RESP=%s\n", uid.c_str(), code, responseBody.c_str());

  if (code <= 0) {
    signalError("SERVER OFFLINE", "Cek Laragon/IP");
    return;
  }

  JsonDocument doc;
  DeserializationError err = deserializeJson(doc, responseBody);
  if (err != DeserializationError::Ok) {
    signalError("RESPON INVALID", "HTTP " + String(code));
    return;
  }

  String event = String(doc["event"] | "");
  String status = String(doc["status"] | "");
  String line1 = String(doc["line1"] | ("HTTP " + String(code)));
  String line2 = String(doc["line2"] | uid.c_str());

  if (code == 200) {
    if (event == "nfc_enrolled") {
      enrollModeActive = false;
      enrollNim = "";
      signalSuccess(line1, line2, true);
    } else if (status == "late" && event == "attendance_check_in") {
      signalLate(line1, line2);
    } else if (event == "attendance_check_out") {
      signalSuccess(line1, line2, true);
    } else {
      signalSuccess(line1, line2, false);
    }
  } else if (code == 429 || (code == 409 && event == "already_completed")) {
    signalWarning(line1, line2);
  } else {
    signalError(line1, line2);
  }
}

void setup() {
  Serial.begin(115200);
  delay(200);

  pinMode(PIN_BUZZER, OUTPUT);
  pinMode(PIN_LED_GREEN, OUTPUT);
  pinMode(PIN_LED_RED, OUTPUT);
  digitalWrite(PIN_BUZZER, LOW);
  setLeds(false, false);

  Wire.begin();
  lcd.init();
  lcd.backlight();
  lcdShow("SMART NFC SYSTEM", "Memulai alat...");

  SPI.begin();
  rfid.PCD_Init();
  delay(50);
  byte version = rfid.PCD_ReadRegister(rfid.VersionReg);
  Serial.printf("MFRC522 Firmware Version: 0x%02X\n", version);
  if (version == 0x00 || version == 0xFF) {
    lcdShow("RC522 ERROR!", "Cek Kabel SPI");
    setLeds(false, true);
    beep(3, 180, 100);
    delay(2000);
  }

  connectWiFi();
  pollServerStatus();
  showIdleScreen();
}

void loop() {
  unsigned long now = millis();

  // Kembalikan layar ke standby setelah pesan hasil selesai tampil
  if (feedbackUntil > 0 && now >= feedbackUntil) {
    feedbackUntil = 0;
    showIdleScreen();
  }

  // Reconnect Wi-Fi otomatis jika terputus
  if (WiFi.status() != WL_CONNECTED && now - lastWifiAttempt >= WIFI_RETRY_INTERVAL_MS) {
    lastWifiAttempt = now;
    WiFi.reconnect();
  }

  // Cek berkala apakah admin mengaktifkan "Mode Daftar Kartu" di web
  if (feedbackUntil == 0 && now - lastPollAt >= STATUS_POLL_INTERVAL_MS) {
    lastPollAt = now;
    pollServerStatus();
  }

  // Baca kartu NFC/RFID baru
  if (!rfid.PICC_IsNewCardPresent() || !rfid.PICC_ReadCardSerial()) {
    return;
  }

  String uid = readCardUidHex();
  rfid.PICC_HaltA();
  rfid.PCD_StopCrypto1();

  // Cegah request berulang saat kartu yang sama masih menempel
  if (uid == lastUid && now - lastReadAt < LOCAL_HOLD_DEBOUNCE_MS) {
    return;
  }
  lastUid = uid;
  lastReadAt = now;

  sendCardScan(uid);
}
