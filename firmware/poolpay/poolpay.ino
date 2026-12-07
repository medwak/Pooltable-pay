#include "config.h"
#include <Wire.h>
#include <Adafruit_GFX.h>
#include <Adafruit_SSD1306.h>
#include <ArduinoHttpClient.h>
#include <ArduinoJson.h>
#include <Preferences.h>

#if USE_GSM
  #define TINY_GSM_MODEM_SIM7600
  #include <TinyGsmClient.h>
  #include <SSLClient.h>
  TinyGsm modem(Serial2);
  TinyGsmClient gsmClient(modem);
  SSLClient secure(&gsmClient);
#else
  #include <WiFi.h>
  #include <WiFiClientSecure.h>
  WiFiClientSecure secure;
#endif

Adafruit_SSD1306 oled(128, 64, &Wire, -1);
Preferences store;
// One long-lived connection: a TLS handshake on every poll would burn mobile data
HttpClient http(secure, SERVER_HOST, SERVER_PORT);

int credits = 0, price = 0;
bool locked = false, online = false;
String pending;              // release request awaiting a server answer
unsigned long lastPoll = 0;

void show(const String& big, const String& small) {
  oled.clearDisplay();
  oled.setTextColor(SSD1306_WHITE);
  oled.setTextSize(1);
  oled.setCursor(0, 0);
  oled.print(F("Table " TABLE_CODE));
  oled.setCursor(90, 0);
  oled.print(online ? F("ONLINE") : F("OFF"));
  oled.setTextSize(2);
  oled.setCursor(0, 20);
  oled.print(big);
  oled.setTextSize(1);
  oled.setCursor(0, 48);
  oled.print(small);
  oled.display();
}

void idleScreen() {
  if (locked)           show("CLOSED", "See the attendant");
  else if (credits > 0) show("GAMES: " + String(credits), "Press for balls");
  else                  show("KSh " + String(price), "Pay, acc: " TABLE_CODE);
}

void beep(int ms) {
  digitalWrite(PIN_BUZZER, HIGH);
  delay(ms);
  digitalWrite(PIN_BUZZER, LOW);
}

bool connectNetwork() {
#if USE_GSM
  if (modem.isGprsConnected()) return true;
  if (!modem.waitForNetwork(30000L)) return false;
  return modem.gprsConnect(APN);
#else
  if (WiFi.status() == WL_CONNECTED) return true;
  WiFi.begin(WIFI_SSID, WIFI_PASS);
  for (int i = 0; i < 20 && WiFi.status() != WL_CONNECTED; i++) delay(500);
  return WiFi.status() == WL_CONNECTED;
#endif
}

// Sends status (and any pending release) to the server
bool sync() {
  if (!connectNetwork()) return false;

  JsonDocument out;
  out["tamper"] = digitalRead(PIN_TAMPER) == HIGH;
  if (pending.length()) out["request_id"] = pending;
  String body;
  serializeJson(out, body);

  http.beginRequest();
  http.post(API_PATH);
  http.sendHeader("Content-Type", "application/json");
  http.sendHeader("Content-Length", body.length());
  http.sendHeader("X-Table", TABLE_CODE);
  http.sendHeader("X-Key", DEVICE_KEY);
  http.beginBody();
  http.print(body);
  http.endRequest();

  int status = http.responseStatusCode();
  String reply = status == 200 ? http.responseBody() : String();

  JsonDocument in;
  if (status != 200 || deserializeJson(in, reply)) {
    http.stop();
    return false;
  }

  credits = in["credits"] | 0;
  price   = in["price"]   | 0;
  locked  = in["locked"]  | false;

  if (pending.length()) {
    bool released = in["released"] | false;
    // Forget the request before firing, so a reboot cannot release twice
    pending = "";
    store.remove("pending");
    if (released) releaseBalls();
  }
  return true;
}

void releaseBalls() {
  show("PLAY!", "Balls released");
  beep(150);
  digitalWrite(PIN_SOLENOID, HIGH);
  delay(RELEASE_MS);
  digitalWrite(PIN_SOLENOID, LOW);
  delay(1500);
}

void setup() {
  pinMode(PIN_SOLENOID, OUTPUT);
  digitalWrite(PIN_SOLENOID, LOW);
  pinMode(PIN_BUZZER, OUTPUT);
  pinMode(PIN_BUTTON, INPUT_PULLUP);
  pinMode(PIN_TAMPER, INPUT_PULLUP);
  Serial.begin(115200);

  Wire.begin();   // SDA 21, SCL 22
  oled.begin(SSD1306_SWITCHCAPVCC, 0x3C);
  show("Starting", "Connecting...");

  store.begin("poolpay", false);
  pending = store.getString("pending", "");

#if USE_GSM
  Serial2.begin(115200, SERIAL_8N1, PIN_MODEM_RX, PIN_MODEM_TX);
  delay(3000);
  modem.restart();
#endif
  secure.setCACert(ROOT_CA);
  http.connectionKeepAlive();
  http.setHttpResponseTimeout(10000);
}

void loop() {
  static bool wasDown = false;
  bool down = digitalRead(PIN_BUTTON) == LOW;

  if (down && !wasDown) {
    delay(30);   // debounce
    if (digitalRead(PIN_BUTTON) == LOW && !pending.length()) {
      if (credits > 0 && !locked) {
        pending = String(esp_random(), HEX) + String(esp_random(), HEX);
        store.putString("pending", pending);
        show("Wait...", "Checking");
        lastPoll = 0;
      } else {
        beep(400);
      }
    }
  }
  wasDown = down;

  if (lastPoll == 0 || millis() - lastPoll >= POLL_MS) {
    online = sync();
    lastPoll = millis();
    if (!online && pending.length()) show("No network", "Game is safe");
    else idleScreen();
  }
  delay(10);
}
