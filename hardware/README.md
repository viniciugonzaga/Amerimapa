# Mapa tátil AmeriMapa (ESP32)

## Peças
- ESP32 DevKit
- 6 sensores capacitivos **MPR121** (12 áreas cada → 72 áreas; usamos 62: 35 países + 27 estados)
- DFPlayer Mini + cartão microSD + alto-falante 8 Ω
- 1 LED RGB endereçável (WS2812/NeoPixel)
- Fonte 5 V

## Ligações
| Componente | ESP32 |
|---|---|
| MPR121 5A, 5B, 5C, 5D (barramento I2C 0) | SDA 21, SCL 22 — endereços 0x5A, 0x5B, 0x5C, 0x5D (pino ADDR em GND, VCC, SDA, SCL) |
| MPR121 5E, 5F (barramento I2C 1) | SDA 33, SCL 32 — endereços 0x5A, 0x5B |
| DFPlayer TX → | GPIO 16 (RX2) |
| DFPlayer RX ← | GPIO 17 (TX2) com resistor de 1 kΩ |
| LED (DIN) | GPIO 4 |

## Pinos de cada área
`<placa>:<eletrodo>` — a placa é o rótulo acima e o eletrodo vai de 00 a 11.

| Pinos | Áreas |
|---|---|
| 5A:00–5A:02 | Canadá, Estados Unidos, México |
| 5A:03–5C:10 | América Central (Belize … São Cristóvão e Neves) e América do Sul (Brasil … Suriname) |
| 5C:11–5F:01 | 27 estados do Brasil: AC, AP, AM, PA, RO, RR, TO, AL, BA, CE, MA, PB, PE, PI, RN, SE, DF, GO, MT, MS, ES, MG, RJ, SP, PR, RS, SC |

A lista exata (e editável) está no sistema em **Professor → Regiões e pinos**. Se um fio for ligado em outro eletrodo, basta trocar o pino lá — não precisa mudar o firmware.

## Áudios do cartão microSD (pasta `mp3/`)
- `0001.mp3` acerto · `0002.mp3` erro · `0003.mp3` tempo esgotado · `0004.mp3` tente de novo · `0005.mp3` pergunta pulada
- `0100.mp3` em diante: narração de cada pergunta (o número aparece em **Perguntas → Áudio**)

## Gravando
1. Instale na Arduino IDE o pacote **esp32** e as bibliotecas *Adafruit MPR121*, *DFRobotDFPlayerMini*, *Adafruit NeoPixel* e *ArduinoJson*.
2. Copie `config.example.h` para `config.h` e preencha Wi-Fi, `API_BASE_URL` (IP do computador com o Laravel) e `DEVICE_KEY` (igual ao `.env`).
3. No computador, rode o servidor aceitando conexões da rede: `php artisan serve --host=0.0.0.0 --port=8000`.
4. Grave na placa "ESP32 Dev Module" e abra o Monitor Serial (115200).

## Cores do LED
verde = acerto · amarelo = tente de novo / toque livre · vermelho = errou · roxo = toque não aceito · azul = sem conexão (RN20)

Sem hardware? `php artisan amerimapa:mapa --auto` simula o mapa.
