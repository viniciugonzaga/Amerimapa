#!/usr/bin/env bash
# =====================================================================
#  AmeriMapa — teste de ponta a ponta da API pelo terminal (curl + jq)
#
#  Uso:   php artisan migrate:fresh --seed     (banco limpo com os dados de exemplo)
#         php artisan serve                     (em outro terminal)
#         bash tests/terminal/testar_api.sh [URL] [CHAVE_DO_ESP32]
#
#  Padrões: URL=http://127.0.0.1:8000  CHAVE=valor de DEVICE_API_KEY no .env
#  No Windows rode no Git Bash (já vem com curl; instale o jq com
#  "winget install jqlang.jq" se ainda não tiver).
#
#  Cada linha mostra:  ✔/✘  MÉTODO ROTA → status HTTP  (o que foi conferido)
# =====================================================================
set -u
BASE="${1:-http://127.0.0.1:8000}/api/v1"
KEY="${2:-$(grep -E '^DEVICE_API_KEY=' .env 2>/dev/null | cut -d= -f2-)}"
DEV="map-01"
PASS=0; FAIL=0; BODY=""

green() { printf '\033[32m%s\033[0m' "$1"; }
red()   { printf '\033[31m%s\033[0m' "$1"; }
title() { printf '\n\033[1;34m== %s ==\033[0m\n' "$1"; }

# req ESPERADO MÉTODO ROTA [JSON] [TOKEN|device] [descrição]
req() {
  local want="$1" method="$2" path="$3" data="${4:-}" auth="${5:-}" desc="${6:-}"
  local args=(-s -o /tmp/am_body -w '%{http_code}' -X "$method" "$BASE$path" -H 'Accept: application/json')
  [ -n "$data" ] && args+=(-H 'Content-Type: application/json' -d "$data")
  if [ "$auth" = "device" ]; then args+=(-H "X-Device-Key: $KEY" -H "X-Device-Id: $DEV")
  elif [ -n "$auth" ]; then args+=(-H "Authorization: Bearer $auth"); fi
  local code; code=$(curl "${args[@]}")
  BODY=$(cat /tmp/am_body)
  if [ "$code" = "$want" ]; then PASS=$((PASS+1)); printf '%s %-6s %-48s → %s  %s\n' "$(green ✔)" "$method" "$path" "$code" "$desc"
  else FAIL=$((FAIL+1)); printf '%s %-6s %-48s → %s (esperado %s)  %s\n      %s\n' "$(red ✘)" "$method" "$path" "$code" "$want" "$desc" "$(echo "$BODY" | head -c 300)"; fi
}
j() { echo "$BODY" | jq -r "$1"; }
check() { # check "descrição" "valor" "esperado"
  if [ "$2" = "$3" ]; then PASS=$((PASS+1)); printf '%s   %s = %s\n' "$(green ✔)" "$1" "$2"
  else FAIL=$((FAIL+1)); printf '%s   %s = %s (esperado %s)\n' "$(red ✘)" "$1" "$2" "$3"; fi
}

command -v jq >/dev/null || { echo "Instale o jq para rodar este teste."; exit 1; }

title "1. Saúde e conteúdo público"
req 200 GET /health;                               check "banco" "$(j .data.database)" "up"
req 200 GET /regions;                              check "total de regiões no mapa" "$(j '.data|length')" "70"
req 200 GET "/regions?type=COUNTRY";               check "países da América" "$(j '.data|length')" "35"
req 200 GET "/regions?type=STATE";                 check "estados do Brasil" "$(j '.data|length')" "27"
req 200 GET "/regions?type=REGION";                check "partes da América" "$(j '[.data[]|select(.parentId==null)]|length')" "3"
check "regiões do Brasil" "$(j '[.data[]|select(.isoCode!=null and (.isoCode|startswith("BRR-")))]|length')" "5"
BAHIA=$(curl -s "$BASE/regions?type=STATE" | jq -r '.data[]|select(.name=="Bahia")|.id')
req 200 GET "/regions/$BAHIA/info" "" "" "ficha da Bahia"; check "capital da Bahia" "$(j .data.capital)" "Salvador"
check "fica em" "$(j '.data.path|reverse|join(" › ")')" "América do Sul › Brasil › Região Nordeste"
PIN=$(curl -s "$BASE/regions/$BAHIA" | jq -r .data.hardwarePin)
req 200 GET "/regions/pin/$PIN" "" "" "pino $PIN";   check "pino aponta para" "$(j .data.name)" "Bahia"
req 404 GET "/regions/pin/9Z:99" "" "" "pino inexistente"
req 200 GET /game-modes;                           check "modos" "$(j '[.data[].code]|join(",")')" "TRAINING,CHALLENGE,EXPLORATION,CLASSROOM"
check "frase oficial do Treino" "$(j '.data[0].texts["Título"]')" "Modo de Treino"
req 200 GET /phases;  req 200 GET /categories;  req 200 GET /achievements;  req 200 GET /avatars;  req 200 GET /leaderboard
req 200 GET /activities

title "2. Cadastro e login (aluno e professor)"
EMAIL="aluno.teste.$RANDOM@amerimapa.com"
req 201 POST /auth/register "{\"name\":\"Aluno Terminal\",\"email\":\"$EMAIL\",\"password\":\"segredo123\"}" "" "cadastro de aluno"
check "papel" "$(j .data.player.role)" "STUDENT"; NEW=$(j .data.token); NEWID=$(j .data.player.id)
req 403 POST /auth/register "{\"name\":\"Prof\",\"email\":\"p.$RANDOM@x.com\",\"password\":\"segredo123\",\"role\":\"TEACHER\",\"teacherCode\":\"errado\"}" "" "professor com código errado"
TCODE=$(grep -E '^TEACHER_SIGNUP_CODE=' .env 2>/dev/null | cut -d= -f2-); TCODE="${TCODE:-PROFESSOR-AMERIMAPA}"
req 201 POST /auth/register "{\"name\":\"Prof Terminal\",\"email\":\"prof.$RANDOM@x.com\",\"password\":\"segredo123\",\"role\":\"TEACHER\",\"teacherCode\":\"$TCODE\"}" "" "cadastro de professor"
check "papel" "$(j .data.player.role)" "TEACHER"; check "vai para" "$(j .data.home)" "/professor"
req 401 POST /auth/login '{"email":"sofia@amerimapa.com","password":"errada"}' "" "senha errada"
req 200 POST /auth/login '{"email":"sofia@amerimapa.com","password":"amerimapa123"}' "" "login da aluna"; S=$(j .data.token)
req 200 POST /auth/login '{"email":"mariana@amerimapa.com","password":"amerimapa123"}' "" "login da professora"; T=$(j .data.token)
req 201 POST /auth/guest "" "" "visitante"
req 202 POST /auth/forgot-password '{"email":"sofia@amerimapa.com"}' "" "esqueci a senha"
req 200 GET /auth/me "" "$S"; SID=$(j .data.player.id)

title "3. Perfil do aluno (todas as opções)"
req 200 GET "/players/$SID" "" "$S"
req 200 PATCH "/players/$SID" '{"nickname":"Sofi","avatar":"menina-2"}' "$S" "apelido + avatar"; check "avatar" "$(j .data.avatar)" "menina-2"
req 200 PUT "/players/$SID/preferences" '{"largeFont":true,"highContrast":false,"audioInstructions":true,"reducedMotion":false}' "$S" "acessibilidade"
check "fonte grande" "$(j .data.largeFont)" "true"
req 200 GET "/players/$SID/preferences" "" "$S"
req 200 GET /classes "" "$T"; CODE=$(j '.data[0].joinCode'); CNAME=$(j '.data[0].name')
req 200 POST "/players/$NEWID/join-class" "{\"classCode\":\"$CODE\"}" "$NEW" "entrar na turma pelo código"
check "turma" "$(j .data.schoolClass.name)" "$CNAME"
req 422 POST "/players/$NEWID/join-class" '{"classCode":"ZZZZZZ"}' "$NEW" "código inválido"
req 403 GET /players "" "$S" "aluno não lista alunos"
req 403 GET /dashboard/teacher "" "$S" "aluno não vê painel do professor"

title "4. Treino (sem tempo, tentativas livres, sem pontos)"
req 201 POST /matches '{"modeId":1,"phaseId":1}' "$S" "iniciar treino fase 1"; M=$(j .data.id)
req 200 POST "/matches/$M/next-question" "" "$S"; Q=$(j .data.question.id); check "sem cronômetro" "$(j .data.question.timeLimitSeconds)" "null"
curl -s "$BASE/questions/$Q" -H "Authorization: Bearer $T" > /tmp/am_q; ANS=$(jq -r .data.answerRegionId /tmp/am_q)
WRONG=$(curl -s "$BASE/regions?type=COUNTRY" | jq -r ".data[]|select(.id!=$ANS and .parentId!=$ANS)|.id" | head -1)
req 200 POST "/matches/$M/answers" "{\"regionId\":$WRONG}" "$S" "resposta errada"; check "acertou?" "$(j .data.correct)" "false"
check "LED" "$(j .data.feedback.led)" "YELLOW"
req 200 POST "/matches/$M/answers" "{\"regionId\":$ANS}" "$S" "resposta certa"; check "acertou?" "$(j .data.correct)" "true"
check "pontos no treino" "$(j .data.points.total)" "0"
req 200 POST "/matches/$M/next-question" "" "$S" "próxima pergunta"
req 200 POST "/matches/$M/skip" "" "$S" "pular pergunta"
req 200 POST "/matches/$M/finish" '{"status":"COMPLETED"}' "$S" "encerrar treino"; check "status" "$(j .data.status)" "COMPLETED"
req 200 GET "/matches/$M/answers" "" "$S"

title "5. Competição (30 s, 2 tentativas, pontos e bônus)"
req 201 POST /matches '{"modeId":2,"phaseId":1}' "$S" "iniciar competição fase 1"; M=$(j .data.id)
N=0; PTS=0
while :; do
  req 200 POST "/matches/$M/next-question" "" "$S" >/dev/null
  [ "$(j .data.finished)" = "true" ] && break
  [ "$N" = "0" ] && check "cronômetro" "$(j .data.question.timeLimitSeconds)" "30"
  Q=$(j .data.question.id); ANS=$(curl -s "$BASE/questions/$Q" -H "Authorization: Bearer $T" | jq -r .data.answerRegionId)
  req 200 POST "/matches/$M/answers" "{\"regionId\":$ANS,\"source\":\"DIGITAL\"}" "$S" >/dev/null
  N=$((N+1))
  [ "$(j .data.match.status)" != "IN_PROGRESS" ] && break
done
req 200 GET "/matches/$M" "" "$S" "resultado"; check "partida concluída" "$(j .data.status)" "COMPLETED"
check "acertos" "$(j .data.correctCount)" "$N"; echo "      pontos: $(j .data.totalScore) · melhor sequência: $(j .data.bestStreak)"
req 422 POST /matches '{"modeId":2,"phaseId":6}' "$NEW" "fase bloqueada para aluno novo"
req 422 POST /matches '{"modeId":3,"phaseId":1}' "$S" "Curiosidades não abre partida"

title "5b. Mapa digital (web)"
req 201 POST "/matches" '{"modeId":1,"phaseId":1}' "$S" "treino no mapa digital"; M=$(j .data.id)
req 200 POST "/matches/$M/next-question" "" "$S" "pergunta com legenda e áudio"; check "tem audioUrl" "$(j '.data.question|has("audioUrl")')" "true"
check "categoria na legenda" "$( [ -n "$(j .data.question.category)" ] && echo sim)" "sim"
Q=$(j .data.question.id); ANS=$(curl -s "$BASE/questions/$Q" -H "Authorization: Bearer $T" | jq -r .data.answerRegionId)
req 200 POST "/matches/$M/answers" "{\"regionId\":$ANS,\"source\":\"DIGITAL\"}" "$S" "clique certo no mapa digital"; check "LED virtual" "$(j .data.feedback.led)" "GREEN"
check "feedback com audioUrl" "$(j '.data.feedback|has("audioUrl")')" "true"
req 400 POST "/matches/$M/answers" "{\"regionId\":$ANS,\"source\":\"QUALQUER\"}" "$S" "origem inválida recusada"
req 200 POST "/matches/$M/finish" '{"status":"COMPLETED"}' "$S"

title "6. Curiosidades"
req 200 POST "/regions/$BAHIA/explore" "" "$S" "explorar a Bahia"; check "ficha com audioUrl" "$(j '.data.region|has("audioUrl")')" "true"; check "curiosidade oficial" "$( [ -n "$(j '.data.region.curiosities[0]')" ] && echo sim)" "sim"

title "7. Progresso e conquistas do aluno"
req 200 GET "/players/$SID/progress" "" "$S"
req 200 GET "/players/$SID/summary" "" "$S"
req 200 GET "/players/$SID/matches" "" "$S"
req 200 GET "/players/$SID/achievements" "" "$S"; echo "      conquistas da Sofia: $(j '[.data[]|select(.status=="UNLOCKED")]|length') desbloqueadas"
req 200 GET /phases/available "" "$S"
req 200 GET /matches "" "$S"

title "8. Mapa físico (ESP32)"
req 401 POST /hardware/heartbeat '{}' "" "sem chave do dispositivo"
req 200 POST /hardware/heartbeat '{"firmwareVersion":"1.0.0","battery":88}' device "batimento"
req 200 GET /hardware/status "" "$T"; check "mapa online" "$(j ".data[]|select(.deviceId==\"$DEV\")|.online")" "true"
req 200 POST /hardware/touches "{\"pin\":\"$PIN\"}" device "toque solto na Bahia"; check "ação" "$(j .data.action)" "NO_MATCH_BOUND"
check "região" "$(j .data.region.name)" "Bahia"
req 422 POST /hardware/touches '{"pin":"9Z:99"}' device "pino desconhecido"
req 201 POST /matches '{"modeId":2,"phaseId":5}' "$T" "competição Perguntas do Brasil"; M=$(j .data.id)
req 200 POST /hardware/bind-match "{\"deviceId\":\"$DEV\",\"matchId\":$M}" "$T" "ligar mapa à partida"
OK=0
while :; do
  req 200 POST "/matches/$M/next-question" "" "$T" >/dev/null; [ "$(j .data.finished)" = "true" ] && break
  Q=$(j .data.question.id); PRM=$(j .data.question.prompt)
  ANS=$(curl -s "$BASE/questions/$Q" -H "Authorization: Bearer $T" | jq -r .data.answerRegionId)
  P=$(curl -s "$BASE/regions/$ANS" | jq -r .data.hardwarePin)
  req 200 POST /hardware/touches "{\"pin\":\"$P\"}" device "toque $P" >/dev/null
  [ "$(j .data.outcome.correct)" = "true" ] && [ "$(j .data.device.led)" = "GREEN" ] && OK=$((OK+1))
  printf '      %s → pino %s → LED %s\n' "$PRM" "$P" "$(j .data.device.led)"
  [ "$(j .data.outcome.match.status)" != "IN_PROGRESS" ] && break
done
check "perguntas respondidas pelo mapa" "$OK" "10"
req 200 GET "/hardware/events/poll?matchId=$M&after=0" "" "$T"; check "evento de fim" "$(j '[.data[]?.type // .data.events[]?.type]|index("match.finished")|type')" "number"
req 200 POST /hardware/unbind "{\"deviceId\":\"$DEV\"}" "$T" "desligar mapa"

title "9. Área do professor"
for p in /players /questions /classes /dashboard/teacher /notifications; do req 200 GET "$p" "" "$T"; done
CID=$(curl -s "$BASE/classes" -H "Authorization: Bearer $T" | jq -r '.data[0].id')
req 200 GET "/classes/$CID" "" "$T"; req 200 GET "/reports/classes/$CID" "" "$T" "relatório da turma"
req 201 POST /classes '{"name":"Turma Terminal","grade":"5º ano","color":"teal"}' "$T" "criar turma"; NC=$(j .data.id); echo "      código da turma: $(j .data.joinCode)"
req 200 PATCH "/classes/$NC" '{"grade":"6º ano"}' "$T"
req 201 POST /players "{\"name\":\"Aluno da Prof\",\"email\":\"ap.$RANDOM@x.com\",\"password\":\"segredo123\",\"schoolClassId\":$NC}" "$T" "cadastrar aluno"; NP=$(j .data.id)
req 201 POST /questions "{\"prompt\":\"Encontre o estado do Pantanal\",\"difficulty\":\"MEDIUM\",\"answerRegionId\":$BAHIA,\"phaseId\":1,\"categoryId\":1}" "$T" "criar pergunta"; NQ=$(j .data.id)
req 200 PATCH "/questions/$NQ" '{"difficulty":"HARD"}' "$T"
req 201 POST /activities "{\"title\":\"Atividade Terminal\",\"phaseId\":1,\"modeId\":2,\"schoolClassId\":$NC,\"questionIds\":[$NQ]}" "$T" "criar atividade"; NA=$(j .data.id)
req 200 GET "/activities/$NA" "" "$T"; req 200 PATCH "/activities/$NA" '{"title":"Atividade Terminal 2"}' "$T"
req 204 DELETE "/activities/$NA" "" "$T"; req 204 DELETE "/questions/$NQ" "" "$T"
req 204 DELETE "/players/$NP" "" "$T"; req 204 DELETE "/classes/$NC" "" "$T"
req 403 DELETE "/matches/$M" "" "$T" "só admin apaga partidas"

title "10. Sair"
req 204 POST /auth/logout "" "$S"; req 401 GET /auth/me "" "$S" "token revogado"

printf '\n\033[1m Resultado: %s ok, %s falhas\033[0m\n' "$PASS" "$FAIL"
[ "$FAIL" = "0" ]
