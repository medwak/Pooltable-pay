#pragma once

// 0 = Wi-Fi, 1 = SIM card (A7670 / SIM7600 modem)
#define USE_GSM 0

#define WIFI_SSID   "your-wifi"
#define WIFI_PASS   "your-password"
#define APN         "safaricom"

#define SERVER_HOST "pool.example.co.ke"
#define SERVER_PORT 443
#define API_PATH    "/api/device.php"
#define TABLE_CODE  "T1"
#define DEVICE_KEY  "paste-key-from-dashboard"

#define PIN_SOLENOID 26   // drives MOSFET / relay, HIGH = release
#define PIN_BUTTON   27   // to GND
#define PIN_TAMPER   33   // switch to GND, closed while cabinet is shut
#define PIN_BUZZER   25   // active buzzer
#define PIN_MODEM_RX 16   // ESP32 RX <- modem TX
#define PIN_MODEM_TX 17   // ESP32 TX -> modem RX

#define RELEASE_MS   800
#define POLL_MS      4000

// PEM root certificate of your server (ISRG Root X1 for Let's Encrypt)
static const char ROOT_CA[] = R"PEM(
-----BEGIN CERTIFICATE-----
PASTE_CERTIFICATE_HERE
-----END CERTIFICATE-----
)PEM";
