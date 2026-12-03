// Copie este arquivo para config.h e preencha com os dados da sua escola.
#pragma once

#define WIFI_SSID        "NOME_DA_REDE"
#define WIFI_PASSWORD    "SENHA_DA_REDE"

// Endereço do computador que roda "php artisan serve --host=0.0.0.0" (mesma rede do ESP32)
#define API_BASE_URL     "http://192.168.0.10:8000/api/v1"

// Igual a DEVICE_API_KEY do .env do Laravel
#define DEVICE_KEY       "troque-esta-chave-do-esp32"
// Igual a DEFAULT_DEVICE_ID do .env (ou outro nome, se houver mais de um mapa)
#define DEVICE_ID        "map-01"

#define FIRMWARE_VERSION "2.0.0"

// Quantas placas MPR121 estão ligadas (cada uma tem 12 eletrodos).
// 35 países + 27 estados = 62 áreas -> 6 placas (5A..5F).
#define NUM_BOARDS       6
