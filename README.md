# 🌎 AmeriMapa

Jogo educacional de geografia das **Américas** para crianças. O aluno responde às perguntas **tocando no mapa**:
no **Mapa Digital** (na tela do computador, tablet ou projetor) ou no **Mapa Físico** (mapa tátil de madeira com ESP32 + sensores MPR121 + DFPlayer).

Cobre as **3 partes da América**, os **35 países** e o **Brasil detalhado: 5 regiões e 27 unidades federativas**, com capitais, siglas,
**169 perguntas** (fácil, médio e difícil) e as **curiosidades oficiais** do documento `docs/AMERIMAPA-Frases.docx`.

Equipe: Sofia de Oliveira · Vinícius Gonzaga · Mariana Rigueiro · Matheus Mendonça · Kevin Silva

> 📄 **Documentação técnica completa (Word):** `docs/AmeriMapa_Documentacao_Tecnica.docx` — como o projeto funciona, arquitetura,
> cada pasta e arquivo usado, banco, API, mapa digital, hardware, segurança e testes.

---

## Sumário

1. [O que mudou nesta versão](#1-o-que-mudou-nesta-versão)
2. [Visão geral](#2-visão-geral)
3. [Requisitos](#3-requisitos)
4. [Como rodar (Windows + XAMPP)](#4-como-rodar-windows--xampp)
5. [Contas: demonstração, aluno, professor e administrador](#5-contas)
6. [Mapa Digital](#6-mapa-digital)
7. [Mapa Físico (ESP32) e simulador](#7-mapa-físico-esp32-e-simulador)
8. [Telas](#8-telas)
9. [Regras do jogo → código](#9-regras-do-jogo--código)
10. [Banco de dados](#10-banco-de-dados)
11. [API `/api/v1`](#11-api-apiv1)
12. [Estrutura de pastas](#12-estrutura-de-pastas)
13. [Visual, imagens e áudios](#13-visual-imagens-e-áudios)
14. [Testes](#14-testes)
15. [Segurança](#15-segurança)
16. [Produção](#16-produção)
17. [Documentos do projeto](#17-documentos-do-projeto)

---

## 1. O que mudou nesta versão

| Área | Mudança |
|---|---|
| **Mapa Digital** (novo) | Mapa jogável na web que substitui o mapa físico: clicável, com zoom, camadas, HUD, legenda da pergunta, botão de áudio, LED virtual, sons, equipes e os mesmos modos/regras da API. Central em `/mapa-digital`. |
| **Escolha do mapa** (novo) | Antes de **qualquer** jogo aparece "Em qual mapa você vai jogar?" — Mapa Digital ou Mapa Físico (com status do ESP32). |
| **Áudios** (novo) | Pasta `public/audio/`. Se o MP3 existir, "Ouvir áudio" toca; se não, mostra *"Áudio ainda em processamento, leia a legenda para resolver a pergunta."* Lista de arquivos em `docs/AUDIOS_MAPA_DIGITAL.txt`. |
| **API** | Respostas aceitam `source: "DIGITAL"`; perguntas trazem `category` e `audioUrl`; o feedback traz `audioUrl`; as fichas de região e o resultado trazem o áudio da curiosidade. Nova migração `2026_12_08_000001`. |
| **Navegação** | Indicador do item selecionado refeito: a "bolha" azul fica sempre no item ativo, o hover tem realce próprio (fundo azul-claro tracejado), clique com efeito de afundar, foco por teclado visível. Menu lateral do professor com os mesmos efeitos. |
| **Fundo** | Avião de papel removido do céu animado. |
| **Cadastro** | Conta de **professor** pelo cadastro com **código de professor**; aluno entra na turma pelo **código da turma**. |
| **Perfil** | Todas as opções funcionando: avatar, nome, apelido, e-mail, senha, acessibilidade, Minha turma, excluir conta. |
| **Banco oficial** | Perguntas, respostas, curiosidades e frases dos modos vindas do `AMERIMAPA-Frases.docx`. |
| **Correções** | Código da Região Sudeste (`BRR-SE`) não colide mais com Sergipe (`BR-SE`); limites de tentativas separados para login, cadastro e "esqueci a senha". |
| **Testes** | `php artisan amerimapa:verificar` (63 conferências), PHPUnit (27 testes / 937 verificações), teste de terminal com curl (162 conferências). |

## 2. Visão geral

**Dois perfis com telas diferentes**
- **Aluno** joga: Início · Atividade · Progresso · Conquistas · Perfil (navegação inferior) + Mapa Digital.
- **Professor** acompanha e gerencia: painel, turmas, atividades, Sala de Aula, perguntas, regiões/pinos, desempenho, relatórios, dispositivo IoT e Mapa Digital (menu lateral). O **administrador** também cadastra professores.

**Modos de jogo**

| Modo | Regras |
|---|---|
| **Treino** | sem cronômetro, tentativas livres, não vale pontos, curiosidade a cada acerto |
| **Competição** | 30 s por pergunta, 2 tentativas, 10/20/30 pontos (fácil/médio/difícil) + bônus de velocidade e de sequência, ranking |
| **Curiosidades** | sem perguntas: toque em qualquer país/estado e veja capital, idioma, onde fica e a curiosidade oficial |
| **Sala de Aula** (professor) | competição projetada para a turma: 40 s, 1 tentativa, vale pontos; no mapa digital, com equipes |

**Fases:** 1 Regiões · 2 Países das Américas · 3 Perguntas das Américas (banco oficial) · 4 Estados do Brasil · 5 Perguntas do Brasil (banco oficial) · 6 Grandes desafios.
Cada fase abre quando a anterior tem a pontuação mínima **ou** 60% de acertos (professor abre todas).

```
                       ┌── Mapa Digital (navegador) ── POST /matches/{id}/answers {source: DIGITAL}
ALUNO / PROFESSOR ─────┤
                       └── Mapa Físico: toque → MPR121 → ESP32 ── POST /hardware/touches {pin}
                                                    │
                              API Laravel /api/v1 ──┴── MySQL
                                                    │
                    FEEDBACK: LED (verde/amarelo/vermelho) · áudio (MP3/DFPlayer) · tela · curiosidade
```

## 3. Requisitos

| Ferramenta | Versão |
|---|---|
| PHP | 8.3+ (extensões `pdo_mysql`, `mbstring`, `xml`, `curl`, `zip`, `intl`) |
| Composer | 2.x |
| MySQL | 8.x ou MariaDB 10.6+ (para testes também roda com SQLite) |

**Não precisa de Node/npm**: o front é Blade + CSS + JavaScript puros em `public/`.

## 4. Como rodar (Windows + XAMPP)

O `.env` já vem pronto para o MySQL do XAMPP: banco `amerimapa`, usuário `root`, senha vazia, `127.0.0.1:3306`.

1. No XAMPP ligue **Apache** e **MySQL**.
2. No phpMyAdmin crie o banco **`amerimapa`** (agrupamento `utf8mb4_unicode_ci`).
3. No terminal, dentro da pasta do projeto:
   ```powershell
   composer install
   php artisan migrate --seed          # cria as tabelas e os dados
   php artisan optimize:clear
   php artisan amerimapa:verificar     # deve terminar em "Tudo certo: 63/63"
   php artisan serve
   ```
   Abra **http://127.0.0.1:8000** (na primeira vez, Ctrl+F5).

   *Alternativa:* importar `database/amerimapa_completo.sql` no phpMyAdmin (estrutura + dados) e rodar só `composer install`.

**Atualizando de uma versão anterior:** copie os arquivos por cima, rode `composer install`, `php artisan migrate` (só a migração nova) e `php artisan optimize:clear`.
Para recomeçar do zero: `php artisan migrate:fresh --seed`.

> Ao trocar de máquina: `php artisan key:generate`. Não suba o `.env` para o GitHub.

## 5. Contas

### Contas de demonstração (senha `amerimapa123`)

| Perfil | E-mail |
|---|---|
| Aluna (Sofia, Turma 2) | `sofia@amerimapa.com` |
| Professora (Prof. Mariana, 5 turmas) | `mariana@amerimapa.com` |
| Administrador | `admin@amerimapa.com` (definido em `SEED_ADMIN_EMAIL` / `SEED_ADMIN_PASSWORD`) |
| 47 alunos de exemplo | `aluno1@amerimapa.com` … `aluno47@amerimapa.com` |

Também dá para **jogar como visitante** (o progresso não é salvo).

### Criar conta de aluno
`/cadastro` → **Sou aluno**. O campo **Código da turma** (opcional, 6 letras/números) coloca o aluno direto na turma.
O código aparece no cartão de cada turma em **Professor → Turmas**. Depois, o aluno pode entrar/trocar de turma em **Perfil → Minha turma**.

### Criar conta de professor — de onde vem o código
O **código de professor** não vem de nenhum sistema externo: **é um valor que vocês mesmos definem no arquivo `.env`** do projeto.

```env
TEACHER_SIGNUP_CODE=PROFESSOR-AMERIMAPA
```

- O valor que vem pronto é **`PROFESSOR-AMERIMAPA`** (também é o padrão em `config/amerimapa.php` se a linha não existir).
- Quem cuida do servidor (a "coordenação": a equipe do projeto ou a escola) escolhe o código, troca essa linha e passa o código **só para os professores**.
- Depois de mudar o `.env`, rode `php artisan optimize:clear` (ou `php artisan config:clear`).
- Para criar a conta: tela de login → **"Criar conta de professor"** (ou `/cadastro?perfil=professor`) → **Sou professor** → nome, e-mail, senha e o **Código de professor**. Código errado = a conta não é criada.

**Outro jeito, sem código:** entre como **administrador** (`admin@amerimapa.com`) → menu **Professores** → **Novo professor** (nome, e-mail, senha, papel Professor ou Administrador).

## 6. Mapa Digital

Mapa jogável na web que faz tudo o que o mapa físico faria, usando a **mesma API**. Guia detalhado em **`docs/MAPA_DIGITAL.txt`**.

**Como se chega nele**
- Cartão azul **Mapa Digital** no Início e em Atividade; item **Mapa digital** no menu do professor → central **`/mapa-digital`** (modo, dificuldade, fase ou missão).
- Todo botão que começa um jogo (Treinar, Competir, Jogar de novo, Iniciar aula, Curiosidades) mostra antes **"Em qual mapa você vai jogar?"**. A última escolha fica destacada; no jogo há o botão **Usar mapa físico**. Por URL: `&mapa=digital` ou `&mapa=fisico`.

**O que tem na tela**
- **HUD**: pergunta x de y com bolinhas de acerto/erro, pontos, sequência (pega fogo a partir de 3), tentativas (corações), cronômetro em anel (fica vermelho nos 5 s finais), vez da equipe.
- **Mapa**: 35 países + 27 estados clicáveis; arrastar, zoom (rodinha, dois dedos, duplo clique, botões + −, "ver a missão"); camadas **Américas · Norte · Central · Caribe · Sul · Brasil**; círculos de toque nas ilhas pequenas; legenda de cores; **LED virtual** e indicador de som.
- **Legenda da pergunta**: categoria, dificuldade, texto e **Ouvir áudio** (tecla A).
- **Resposta**: Sua escolha → **Responder** (Enter) / Limpar (Esc). Com "Confirmar antes de responder" desligado, o toque já responde (igual ao mapa físico).
- **Retorno**: LED verde (acertou), amarelo (tente de novo), vermelho (fechou); resposta certa piscando no mapa; pontos com bônus; "Você sabia?" + Ouvir curiosidade; próxima pergunta automática na Competição/Sala de Aula.
- **Ajustes** (salvos no navegador): confirmar antes, nomes no hover e cores das regiões (só Treino, para não entregar a resposta), áudio automático, sons.
- **Equipes**: 2 a 4 na mesma tela, vez de cada uma, placar e pódio.
- **Curiosidades digital**: busca (aceita sigla), "Me surpreenda!", "Próximo não explorado", explorados em dourado, barras por parte da América.
- Abertura com as frases oficiais do modo, contagem 3-2-1, ajuda "Como jogar", atalhos de teclado, lista acessível para leitor de tela.

Na Competição e na Sala de Aula o nome do lugar **não aparece** antes de responder (como no mapa tátil).

## 7. Mapa Físico (ESP32) e simulador

Firmware em `hardware/amerimapa_esp32/` e ligações em `hardware/README.md`: 6 placas MPR121 (5A–5F, dois barramentos I2C) = **62 áreas** (35 países + 27 estados), DFPlayer e LED RGB.

Contrato (headers `X-Device-Key` = `DEVICE_API_KEY` do `.env` e `X-Device-Id: map-01`):

| Chamada | Corpo | Resposta útil |
|---|---|---|
| `POST /api/v1/hardware/heartbeat` (a cada ~5 s) | `{"firmwareVersion":"1.0.0","sensorsOk":true}` | `boundMatchId` |
| `POST /api/v1/hardware/touches` (a cada toque) | `{"pin":"5B:11"}` | `data.device.led`, `data.device.audioTrack` |

Sem o mapa físico, além do Mapa Digital existe o **simulador de terminal**:
```bash
php artisan amerimapa:mapa --auto            # toca sozinho no lugar certo (~75% de acerto)
php artisan amerimapa:mapa                   # interativo: digite um pino (5B:11), ISO (BRA) ou nome
```

## 8. Telas

**Entrada:** login, cadastro (aluno/professor), esqueci a senha, visitante, termos, privacidade, suporte, documentação da API (`/docs/api`).

**Aluno**

| Tela | Rota | O que tem |
|---|---|---|
| Início | `/inicio` | saudação, cartão Mapa Digital, próxima missão, progresso, conquistas, últimas partidas |
| Atividade | `/atividades` | modos, cartão Mapa Digital, missões |
| Treino / Competição | `/atividades/treino`, `/atividades/competicao` | dificuldade, missão ou fase (bloqueio por fase) |
| Mapa Digital | `/mapa-digital` | central do mapa digital |
| Escolha do mapa | `/jogar?...`, `/curiosidades` | "Em qual mapa você vai jogar?" |
| Jogar (digital) | `/jogar?...&mapa=digital` | HUD, mapa clicável, legenda, áudio, LED, equipes |
| Jogar (físico) | `/jogar?...&mapa=fisico` | status do ESP32, respostas pelo mapa tátil (com mapa da tela como reserva) |
| Curiosidades | `/curiosidades?mapa=digital` ou `fisico` | ficha do lugar e curiosidade oficial |
| Resultado | `/partidas/{id}/resultado` | pontos, acertos, sequência, cada resposta (etiqueta "mapa digital"/"mapa físico"), conquistas |
| Progresso | `/progresso` | anel, atividades, evolução por período, "Vamos revisar?", fases |
| Conquistas | `/conquistas` | 7 emblemas + ranking |
| Perfil | `/perfil` | avatar, dados, senha, acessibilidade, Minha turma, tutorial, excluir conta, sair |

**Professor** (`/professor/...`): Visão geral (KPIs, gráficos, notificações, ranking, status do mapa), Turmas e alunos (código da turma, cadastro e senha de alunos), Atividades do mapa + **Modo Sala de Aula**, **Mapa digital**, Perguntas, Regiões e pinos, Desempenho, Relatórios (CSV), Dispositivo IoT, busca. **Administrador:** Professores.

Fluxos completos: `docs/FLUXO_ALUNO.txt` e `docs/FLUXO_PROFESSOR.txt`.

## 9. Regras do jogo → código

| Regra | Onde |
|---|---|
| RN01 visitante × cadastrado | `AuthController::guest`, `Domain/Actor`, partidas com `guest_id` |
| RN02 modo + fase | `MatchService::start` |
| RN03/RN10 uma pergunta ativa | `matches.active_question_id` + erro `QUESTION_STILL_ACTIVE` |
| RN04/RN05/RN19 resposta pelo mapa, pino único | `HardwareService::touch`, `map_regions.hardware_pin` (único) |
| RN06/RN07/RN17 acerto, erro, feedback | `Domain/AnswerFeedback` (mensagem + áudio + LED) |
| RN08 pontuação 10/20/30 + bônus | `Domain/ScoringPolicy` |
| RN09 tentativas | `game_modes.max_attempts` (NULL = livre) |
| RN11 progressão | `Domain/ProgressionPolicy` |
| RN12/RN13 cronômetro e tempo esgotado | `MatchService::resolveExpiredQuestion` |
| RN14 progresso salvo | `match_answers` a cada tentativa |
| RN16 sem repetição imediata | `Domain/QuestionSelector` |
| RN18 acessibilidade | `player_preferences`, voz, alto contraste, fonte, animações reduzidas, lista acessível |
| RN20 falha de comunicação | heartbeat + `devices.last_seen_at`, `DEVICE_OFFLINE`; Mapa Digital como alternativa |
| RN21 ranking só com partidas concluídas | `LeaderboardController`, `StatsService::ranking` |
| RN22 conteúdo expansível | regiões hierárquicas, `region_curiosities`, atividades do professor |
| Mapa Digital | `public/js/mapa-digital.js`, `play/*.blade.php`, `source = DIGITAL`, `Support/Audio` |

## 10. Banco de dados

Migrations em `database/migrations`; para o phpMyAdmin, `database/amerimapa_completo.sql`.

| Tabela | Para quê |
|---|---|
| `players` | alunos, professores e administradores (papel, apelido, avatar, turma) |
| `school_classes` | turmas, com `join_code` (código de 6 caracteres) |
| `map_regions`, `region_curiosities` | América › País › Região do Brasil › Estado; ISO, sigla, capital, idioma, pino; curiosidades |
| `categories`, `phases`, `questions` | conteúdo do jogo (dificuldade, região-resposta, faixa de áudio) |
| `game_modes` | Treino, Competição, Curiosidades, Sala de Aula (tempo, tentativas, pontos) |
| `activities`, `activity_question` | missões do professor |
| `matches`, `match_answers` | partidas e cada tentativa (`source` = `MAP`, `SCREEN` ou `DIGITAL`) |
| `achievements`, `player_achievements`, `explored_regions` | conquistas e lugares explorados |
| `player_preferences` | acessibilidade |
| `devices`, `game_events` | mapas físicos e eventos em tempo real |
| `access_tokens` | tokens da API (só o hash) |
| `sessions`, `cache`, `password_reset_tokens` | infraestrutura do Laravel |

## 11. API `/api/v1`

Lista completa em **`/docs/api`**. Respostas `{ data, meta }`; erros `{ error: { code, message, details } }`.

```
POST /auth/register | /auth/login | /auth/guest           → token Bearer
POST /matches { modeId, phaseId | activityId, difficulty? } → partida
POST /matches/{id}/next-question                           → pergunta (prompt, category, audioUrl, expiresAt)
POST /matches/{id}/answers { regionId, source: "DIGITAL" }  → correct, feedback{led,message,audioUrl}, points, curiosity
POST /matches/{id}/skip | /finish
GET  /regions | /regions/{id}/info  ·  POST /regions/{id}/explore
POST /hardware/heartbeat | /hardware/touches   (ESP32)  ·  POST /hardware/bind-match
GET  /players/{id}/progress | /achievements | /summary  ·  GET /leaderboard
```

## 12. Estrutura de pastas

```
app/
  Domain/                 regras puras: ScoringPolicy, ProgressionPolicy, QuestionSelector, AnswerFeedback, Actor
  Services/               MatchService (motor do jogo), HardwareService, ProgressService, AchievementService, StatsService, TokenService, EventBus
  Support/Audio.php       encontra os MP3 de public/audio (null = "áudio em processamento")
  Http/Controllers/Api/   API /api/v1
  Http/Controllers/Web/   telas: Auth, Page, Play (jogo, escolha do mapa, Mapa Digital), Profile, Student, Teacher/*
  Http/Middleware/        AuthenticateApi, AuthenticateDevice, RequireStaff, EnsureRole, EnsurePlayerOrGuest, SecurityHeaders
  Console/Commands/       VerifySystem (amerimapa:verificar), SimulateMap (amerimapa:mapa)
  Models/                 Eloquent (GameMatch = tabela matches)
config/amerimapa.php      chave do ESP32, timeout, código de professor, frases dos modos
database/
  migrations/  seeders/ (ContentSeeder = conteúdo, DemoSeeder = demonstração, data/banco_perguntas.php = banco oficial)
  amerimapa_completo.sql
resources/views/
  layouts/  base · guest · student · teacher · stage (palco do Mapa Digital)
  play/     choose (escolha do mapa) · digital · explore-digital · hub (central)
  student/  teacher/  auth/  pages/  components/  partials/ (americas-map = mapa SVG, icons)
public/
  css/amerimapa.css   js/amerimapa.js (cliente da API, telas)   js/mapa-digital.js (Mapa Digital)
  images/   audio/ (mp3/, curiosidades/)
routes/web.php  routes/api.php
hardware/amerimapa_esp32/ (firmware)  hardware/README.md
tests/Unit  tests/Feature  tests/terminal/testar_api.sh
docs/
```

## 13. Visual, imagens e áudios

- Mesma paleta (azul, verde, laranja, amarelo) e traço infantil: céu animado (nuvens e estrelas), transição entre páginas, navegação flutuante com bolha no item ativo e hover próprio, cartões tipo adesivo, confete, números que contam, ícones que pulam. Tudo desliga em **Perfil → Animações reduzidas**.
- Imagens em `public/images/`: `Amerimapa.png`, `Amerimapa-icone.png`, `avatars/` (12), `imagem_mapa.png`, `imagem_fundo_cima_footer.png`. Para trocar, substitua mantendo o nome.
- Áudios em `public/audio/`: `mp3/0001–0005.mp3` (retorno), `mp3/0100.mp3…` (perguntas), `curiosidades/<ISO>.mp3`. Basta copiar os arquivos; a lista com o texto de cada um está em `docs/AUDIOS_MAPA_DIGITAL.txt`.
- O desenho do mapa (`partials/americas-map.blade.php`) vem dos contornos do projeto *mledoze/countries* (licença ODbL).

## 14. Testes

```bash
php artisan amerimapa:verificar --detalhes     # 63 conferências no próprio banco (desfeitas no final)
php vendor/bin/phpunit                         # 27 testes / 937 verificações (SQLite em memória)
bash tests/terminal/testar_api.sh http://127.0.0.1:8000   # 162 conferências via curl (Git Bash + jq)
```
Cobrem: conteúdo (35 países, 27 estados, regiões, pinos, banco oficial), todas as rotas por perfil, cadastro de aluno/professor,
perfil, Treino, Competição, Curiosidades, progresso, conquistas, ESP32 (169 perguntas pelo pino certo) e **Mapa Digital**
(62 áreas clicáveis, 169 perguntas respondíveis clicando, respostas DIGITAL, áudios, escolha do mapa). Saída real em `docs/RELATORIO_TESTES.txt`.

## 15. Segurança

- Senhas com bcrypt; tokens da API guardados só como hash SHA-256, com validade (`API_TOKEN_TTL_DAYS`).
- Perfis separados (`role:staff` na web, `api.staff` na API); aluno só vê os próprios dados.
- Cadastro de professor só com `TEACHER_SIGNUP_CODE` (comparação em tempo constante).
- CSRF, sessão regenerada no login, limites de tentativas separados (login, cadastro, esqueci a senha).
- CSP sem scripts inline, X-Frame-Options, nosniff, Referrer-Policy.
- ESP32 autenticado por `X-Device-Key`; pinos desconhecidos e mapas offline nunca viram resposta.
- A resposta das perguntas só aparece para professores; no Mapa Digital o nome do lugar fica oculto na Competição.
- `Support/Audio` só serve arquivos de dentro de `public/audio` (bloqueia `..`).

## 16. Produção

- Troque `DEVICE_API_KEY`, `TEACHER_SIGNUP_CODE` e `SEED_ADMIN_PASSWORD`; use `APP_ENV=production` e `APP_DEBUG=false`.
- Nginx/Apache + PHP-FPM (o polling do mapa precisa de mais de um worker).
- `php artisan migrate --force && php artisan db:seed --class=ContentSeeder --force` (sem dados de demonstração).
- `php artisan config:cache && php artisan route:cache && php artisan view:cache`.

## 17. Documentos do projeto

| Arquivo | Conteúdo |
|---|---|
| `docs/AmeriMapa_Documentacao_Tecnica.docx` | documentação técnica completa (Word) |
| `docs/MAPA_DIGITAL.txt` | instalação e funcionamento do Mapa Digital |
| `docs/AUDIOS_MAPA_DIGITAL.txt` | nome e texto de cada MP3 |
| `docs/FLUXO_ALUNO.txt` / `docs/FLUXO_PROFESSOR.txt` | tudo o que cada perfil acessa e faz |
| `docs/RELATORIO_TESTES.txt` | saída real dos testes |
| `docs/AMERIMAPA-Frases.docx` | banco oficial de perguntas, respostas, curiosidades e frases |
| `hardware/README.md` | ligações, pinos e áudios do mapa físico |
