/*
 * AmeriMapa — firmware do mapa tátil (ESP32)
 * -----------------------------------------------------------------------------
 * MAPA (ilhas de cobre) -> MPR121 (I2C) -> ESP32 -> Wi-Fi -> API Laravel /api/v1
 *                                           ESP32 -> DFPlayer Mini (UART) -> alto-falante
 *                                           ESP32 -> LED RGB (NeoPixel) -> verde / amarelo / vermelho
 *
 * Pinos das áreas (RN19): "<placa>:<eletrodo>", ex.: "5D:07" = Bahia.
 *   Barramento I2C 0 (Wire,  SDA 21 / SCL 22): placas 0x5A, 0x5B, 0x5C, 0x5D -> "5A", "5B", "5C", "5D"
 *   Barramento I2C 1 (Wire1, SDA 33 / SCL 32): placas 0x5A, 0x5B, 0x5C, 0x5D -> "5E", "5F", "5G", "5H"
 *   (o MPR121 só tem 4 endereços possíveis; por isso o segundo barramento)
 *   A lista completa de pinos está em "Professor > Regiões e pinos" e no README.
 *
 * Bibliotecas (Gerenciador de Bibliotecas da Arduino IDE):
 *   - Adafruit MPR121
 *   - DFRobotDFPlayerMini
 *   - Adafruit NeoPixel
 *   - ArduinoJson (v7)
 * Placa: "ESP32 Dev Module" (pacote esp32 da Espressif).
 */
#include <WiFi.h>
#include <HTTPClient.h>
#include <Wire.h>
#include <ArduinoJson.h>
#include <Adafruit_MPR121.h>
#include <DFRobotDFPlayerMini.h>
#include <Adafruit_NeoPixel.h>
#include "config.h"

// ─── Ligações ────────────────────────────────────────────────────────────────
#define I2C0_SDA 21
#define I2C0_SCL 22
#define I2C1_SDA 33
#define I2C1_SCL 32
#define DFPLAYER_RX 16   // RX do ESP32 <- TX do DFPlayer
#define DFPLAYER_TX 17   // TX do ESP32 -> RX do DFPlayer (com resistor de 1 kΩ)
#define LED_PIN 4
#define LED_COUNT 1

#define HEARTBEAT_MS 5000UL
#define TOUCH_COOLDOWN_MS 700UL   // evita registrar o mesmo toque duas vezes
#define HTTP_TIMEOUT_MS 4000

const char *BOARD_LABELS[8] = {"5A", "5B", "5C", "5D", "5E", "5F", "5G", "5H"};
const uint8_t BOARD_ADDR[4] = {0x5A, 0x5B, 0x5C, 0x5D};

TwoWire I2C_1(1);
Adafruit_MPR121 boards[NUM_BOARDS];
bool boardOk[NUM_BOARDS];
uint16_t lastTouched[NUM_BOARDS];
unsigned long lastTouchAt[NUM_BOARDS];

HardwareSerial dfSerial(2);
DFRobotDFPlayerMini dfplayer;
bool dfOk = false;

Adafruit_NeoPixel led(LED_COUNT, LED_PIN, NEO_GRB + NEO_KHZ800);
unsigned long lastHeartbeat = 0;
unsigned long ledOffAt = 0;
bool serverOnline = false;

// ─── LED ─────────────────────────────────────────────────────────────────────
void setLed(uint8_t r, uint8_t g, uint8_t b, unsigned long ms = 1500) {
  led.setPixelColor(0, led.Color(r, g, b));
  led.show();
  ledOffAt = ms ? millis() + ms : 0;
}

void ledFromName(const char *name) {
  if (!name) return;
  if (strcmp(name, "GREEN") == 0) setLed(0, 180, 60);
  else if (strcmp(name, "RED") == 0) setLed(200, 0, 0);
  else if (strcmp(name, "YELLOW") == 0) setLed(200, 140, 0);
  else setLed(0, 60, 200);
}

void playTrack(int track) {
  if (dfOk && track > 0) dfplayer.play(track);
}

// ─── HTTP ────────────────────────────────────────────────────────────────────
// Retorna o código HTTP (ou valor negativo em erro de rede). RN20: em falha nada é registrado.
int postJson(const char *path, const String &body, JsonDocument &response) {
  if (WiFi.status() != WL_CONNECTED) return -1;
  HTTPClient http;
  http.setTimeout(HTTP_TIMEOUT_MS);
  http.begin(String(API_BASE_URL) + path);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.addHeader("X-Device-Key", DEVICE_KEY);
  http.addHeader("X-Device-Id", DEVICE_ID);
  int code = http.POST(body);
  if (code > 0) {
    deserializeJson(response, http.getString());
  }
  http.end();
  return code;
}

void sendHeartbeat() {
  bool sensorsOk = true;
  for (int i = 0; i < NUM_BOARDS; i++) sensorsOk = sensorsOk && boardOk[i];

  JsonDocument req;
  req["firmwareVersion"] = FIRMWARE_VERSION;
  req["sensorsOk"] = sensorsOk;
  String body;
  serializeJson(req, body);

  JsonDocument res;
  int code = postJson("/hardware/heartbeat", body, res);
  bool ok = code == 200;
  if (ok != serverOnline) {
    Serial.println(ok ? "[api] conectado ao AmeriMapa" : "[api] sem conexão com o servidor");
    if (!ok) setLed(0, 0, 120, 0);           // azul fixo = sem servidor
    else setLed(0, 120, 0, 600);
  }
  serverOnline = ok;
}

void sendTouch(const char *pin) {
  JsonDocument req;
  req["pin"] = pin;
  String body;
  serializeJson(req, body);

  JsonDocument res;
  int code = postJson("/hardware/touches", body, res);
  Serial.printf("[toque] %s -> HTTP %d\n", pin, code);

  if (code == 200) {
    const char *action = res["data"]["action"] | "";
    const char *ledName = res["data"]["device"]["led"] | "YELLOW";
    int track = res["data"]["device"]["audioTrack"] | 0;
    const char *message = res["data"]["device"]["message"] | "";
    Serial.printf("        %s · %s · %s\n", action, ledName, message);
    ledFromName(ledName);
    playTrack(track);
  } else if (code == 422) {
    // pino não cadastrado ou partida sem pergunta ativa
    const char *msg = res["error"]["message"] | "toque ignorado";
    Serial.printf("        %s\n", msg);
    setLed(120, 0, 120, 800);  // roxo = toque não aceito
  } else {
    serverOnline = false;
    setLed(0, 0, 120, 0);      // azul = falha de comunicação (RN20)
  }
}

// ─── Sensores ────────────────────────────────────────────────────────────────
void setupBoards() {
  Wire.begin(I2C0_SDA, I2C0_SCL);
  I2C_1.begin(I2C1_SDA, I2C1_SCL);
  for (int i = 0; i < NUM_BOARDS; i++) {
    TwoWire *bus = i < 4 ? &Wire : &I2C_1;
    boardOk[i] = boards[i].begin(BOARD_ADDR[i % 4], bus);
    lastTouched[i] = 0;
    lastTouchAt[i] = 0;
    Serial.printf("[mpr121] placa %s (0x%02X, barramento %d): %s\n", BOARD_LABELS[i], BOARD_ADDR[i % 4], i < 4 ? 0 : 1, boardOk[i] ? "ok" : "NÃO ENCONTRADA");
  }
}

void readBoards() {
  for (int b = 0; b < NUM_BOARDS; b++) {
    if (!boardOk[b]) continue;
    uint16_t touched = boards[b].touched();
    uint16_t pressed = touched & ~lastTouched[b];   // só o "começo" do toque
    lastTouched[b] = touched;
    if (!pressed || millis() - lastTouchAt[b] < TOUCH_COOLDOWN_MS) continue;

    for (uint8_t e = 0; e < 12; e++) {
      if (pressed & (1 << e)) {
        char pin[8];
        snprintf(pin, sizeof(pin), "%s:%02d", BOARD_LABELS[b], e);
        lastTouchAt[b] = millis();
        if (!serverOnline) {
          // RN20: sem servidor não registramos respostas
          Serial.printf("[toque] %s ignorado: sem conexão\n", pin);
          setLed(0, 0, 120, 0);
        } else {
          sendTouch(pin);
        }
        break;  // um toque por vez
      }
    }
  }
}

// ─── Wi-Fi ───────────────────────────────────────────────────────────────────
void ensureWifi() {
  if (WiFi.status() == WL_CONNECTED) return;
  Serial.printf("[wifi] conectando em %s", WIFI_SSID);
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  unsigned long start = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - start < 15000) {
    delay(400);
    Serial.print(".");
    setLed(0, 0, (millis() / 400) % 2 ? 120 : 0, 0);
  }
  Serial.println(WiFi.status() == WL_CONNECTED ? " ok: " + WiFi.localIP().toString() : " falhou");
}

void setup() {
  Serial.begin(115200);
  led.begin();
  led.setBrightness(80);
  setLed(0, 0, 120, 0);

  dfSerial.begin(9600, SERIAL_8N1, DFPLAYER_RX, DFPLAYER_TX);
  dfOk = dfplayer.begin(dfSerial);
  if (dfOk) dfplayer.volume(22);
  Serial.printf("[dfplayer] %s\n", dfOk ? "ok" : "NÃO ENCONTRADO (verifique o cartão microSD)");

  setupBoards();
  ensureWifi();
  sendHeartbeat();
  lastHeartbeat = millis();
}

void loop() {
  ensureWifi();
  if (millis() - lastHeartbeat >= HEARTBEAT_MS) {
    sendHeartbeat();
    lastHeartbeat = millis();
  }
  readBoards();
  if (ledOffAt && millis() > ledOffAt) {
    setLed(0, 0, 0, 0);
  }
  delay(20);
}
