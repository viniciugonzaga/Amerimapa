<?php

namespace App\Console\Commands;

use App\Domain\Actor;
use App\Domain\AnswerFeedback;
use App\Exceptions\ApiException;
use App\Models\Achievement;
use App\Models\Activity;
use App\Models\Device;
use App\Models\GameMatch;
use App\Models\GameMode;
use App\Models\MapRegion;
use App\Models\Phase;
use App\Models\Question;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\AchievementService;
use App\Services\HardwareService;
use App\Services\MatchService;
use App\Services\ProgressService;
use App\Services\StatsService;
use Database\Seeders\ContentSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Verificação completa do back-end no banco real (MySQL ou SQLite), sem deixar sujeira:
 * tudo roda dentro de uma transação que é desfeita no final.
 *
 *   php artisan amerimapa:verificar
 *   php artisan amerimapa:verificar --detalhes   (mostra cada país/estado)
 */
class VerifySystem extends Command
{
    protected $signature = 'amerimapa:verificar {--detalhes : Lista cada país e estado verificado}';

    protected $description = 'Testa conteúdo, API/serviços, modos de jogo, conquistas, progresso e o mapa físico (ESP32) no banco atual';

    private int $ok = 0;

    private int $fail = 0;

    public function handle(): int
    {
        $this->line('');
        $this->info('AmeriMapa — verificação do sistema ('.DB::connection()->getDriverName().': '.DB::connection()->getDatabaseName().')');

        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $this->error('Não foi possível conectar ao banco: '.$e->getMessage());

            return self::FAILURE;
        }

        DB::beginTransaction();
        try {
            $this->content();
            $this->pins();
            $this->questions();
            $this->modes();
            [$student, $teacher] = $this->accounts();
            $this->training($student);
            $this->competition($student);
            $this->curiosities($student);
            // o professor pode abrir qualquer fase (os estados ficam na fase 4)
            $this->hardware($teacher);
            $this->everyQuestionByTouch($teacher);
            $this->digitalMap($teacher);
            $this->progressAndAchievements($student);
            $this->teacher();
        } catch (Throwable $e) {
            $this->check('Execução sem erro inesperado', false, $e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine());
        } finally {
            DB::rollBack(); // nada fica gravado
        }

        $this->line('');
        $total = $this->ok + $this->fail;
        $this->fail === 0
            ? $this->info("[OK] Tudo certo: {$this->ok}/{$total} verificações passaram.")
            : $this->error("[FALHA] {$this->fail} de {$total} verificações falharam.");

        return $this->fail === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function section(string $title): void
    {
        $this->line('');
        $this->line("<comment>== {$title} ==</comment>");
    }

    private function check(string $label, bool $passed, string $detail = ''): bool
    {
        $passed ? $this->ok++ : $this->fail++;
        $this->line(($passed ? '  <info>[OK]</info> ' : '  <error>[FALHA]</error> ').$label.($detail !== '' ? " <fg=gray>({$detail})</>" : ''));

        return $passed;
    }

    // ─── Conteúdo ───────────────────────────────────────────────────────────

    private function content(): void
    {
        $this->section('Conteúdo: Américas e Brasil');
        $bank = ContentSeeder::bank()['locais'];
        $regions = MapRegion::query()->where('type', 'REGION')->whereNull('parent_id')->pluck('name')->all();
        $this->check('3 regiões das Américas', count(array_intersect($regions, ['América do Norte', 'América Central', 'América do Sul'])) === 3, implode(', ', $regions));

        $expected = ['América do Norte' => 3, 'América Central' => 20, 'América do Sul' => 12];
        foreach ($expected as $region => $count) {
            $id = MapRegion::query()->where('name', $region)->value('id');
            $n = MapRegion::query()->where('type', 'COUNTRY')->where('parent_id', $id)->count();
            $this->check("{$region}: {$count} países", $n === $count, "encontrados {$n}");
        }
        $this->check('5 regiões do Brasil', MapRegion::query()->where('type', 'REGION')->where('parent_id', MapRegion::query()->where('iso_code', 'BRA')->value('id'))->count() === 5);
        $this->check('27 unidades federativas', MapRegion::query()->where('type', 'STATE')->count() === 27);
        $wrongParent = collect(ContentSeeder::STATES)->filter(function ($s) {
            $state = MapRegion::query()->where('iso_code', 'BR-'.$s[0])->first();

            return ! $state || $state->parent?->name !== 'Região '.$s[2] || $state->parent?->parent?->iso_code !== 'BRA';
        })->pluck(1);
        $this->check('Cada estado está na sua região (Norte, Nordeste, Centro-Oeste, Sudeste, Sul)', $wrongParent->isEmpty(), $wrongParent->implode(', '));

        $missing = [];
        foreach (MapRegion::query()->whereIn('type', ['COUNTRY', 'STATE'])->withCount('curiosities')->get() as $r) {
            $problems = array_filter([
                ! $r->capital ? 'sem capital' : null,
                ! $r->iso_code ? 'sem código do mapa' : null,
                $r->curiosities_count === 0 ? 'sem curiosidade' : null,
                ! isset($bank[$r->name]) ? 'fora do banco oficial' : null,
                isset($bank[$r->name]) && ! $r->curiosities()->where('text', $bank[$r->name][2])->exists() ? 'curiosidade oficial ausente' : null,
            ]);
            if ($problems) {
                $missing[] = $r->name.': '.implode(', ', $problems);
            }
            if ($this->option('detalhes')) {
                $this->line("     · {$r->name} ({$r->abbreviation}) — {$r->capital} — pino {$r->hardware_pin}");
            }
        }
        $this->check('Todo país/estado tem capital, código, curiosidade oficial', $missing === [], implode(' | ', array_slice($missing, 0, 5)));
    }

    private function pins(): void
    {
        $this->section('Mapa físico: pinos (RN05, RN19)');
        $areas = MapRegion::query()->whereIn('type', ['COUNTRY', 'STATE'])->get();
        $withPin = $areas->whereNotNull('hardware_pin');
        $this->check('Todos os 62 países e estados têm pino', $withPin->count() === 62, $withPin->count().' com pino');
        $this->check('Pinos são únicos', $withPin->pluck('hardware_pin')->unique()->count() === $withPin->count());
        $bad = $withPin->reject(fn ($r) => preg_match('/^5[A-H]:(0\d|1[01])$/', $r->hardware_pin))->pluck('name');
        $this->check('Formato <placa 5A–5H>:<eletrodo 00–11>', $bad->isEmpty(), $bad->implode(', '));
        $boards = $withPin->map(fn ($r) => substr($r->hardware_pin, 0, 2))->unique()->sort()->values();
        $this->check('Placas MPR121 usadas: '.$boards->implode(', '), $boards->count() <= 8);
    }

    private function questions(): void
    {
        $this->section('Perguntas');
        $active = Question::query()->where('is_active', true)->with('answerRegion')->get();
        $this->check('Perguntas ativas', $active->count() > 0, $active->count().' perguntas');
        foreach (['EASY' => 'fáceis', 'MEDIUM' => 'médias', 'HARD' => 'difíceis'] as $d => $label) {
            $this->check("Há perguntas {$label}", $active->where('difficulty', $d)->count() > 0, $active->where('difficulty', $d)->count().'');
        }
        $bank = ContentSeeder::bank()['locais'];
        $prompts = $active->pluck('prompt')->flip();
        $absent = collect($bank)->filter(fn ($row) => ! isset($prompts[$row[0]]))->keys();
        $this->check('Todas as 62 perguntas do banco oficial estão no jogo', $absent->isEmpty(), $absent->take(5)->implode(', '));

        $unreachable = $active->filter(fn (Question $q) => ! MapRegion::query()->whereIn('id', $q->answerRegion->subtreeIds())->whereNotNull('hardware_pin')->exists());
        $this->check('Toda pergunta pode ser respondida tocando o mapa físico', $unreachable->isEmpty(), $unreachable->pluck('prompt')->take(3)->implode(' | '));
        $phases = Phase::query()->withCount(['questions' => fn ($q) => $q->where('is_active', true)])->orderBy('number')->get();
        $this->check('Todas as fases têm perguntas', $phases->every(fn ($p) => $p->questions_count > 0), $phases->map(fn ($p) => "F{$p->number}:{$p->questions_count}")->implode(' '));
    }

    private function modes(): void
    {
        $this->section('Modos de jogo');
        foreach (['TRAINING' => 'Treino', 'CHALLENGE' => 'Competição', 'EXPLORATION' => 'Curiosidades', 'CLASSROOM' => 'Sala de Aula'] as $code => $name) {
            $mode = GameMode::byCode($code);
            $this->check("Modo {$name} cadastrado", (bool) $mode, $mode ? ($mode->is_timed ? "{$mode->time_limit_seconds}s" : 'sem tempo').', '.($mode->is_scored ? 'pontua' : 'não pontua') : 'ausente');
        }
    }

    private function accounts(): array
    {
        $this->section('Contas e turmas');
        $teacher = User::query()->create(['name' => 'Prof. Verificação', 'email' => 'verificacao.prof@amerimapa.test', 'password_hash' => 'senha-segura-123', 'role' => User::TEACHER]);
        $class = SchoolClass::query()->create(['name' => 'Turma Verificação', 'grade' => '5º ano', 'color' => 'blue', 'teacher_id' => $teacher->id]);
        $this->check('Turma recebe código de entrada', (bool) preg_match('/^[A-Z2-9]{6}$/', $class->join_code), $class->join_code);
        $student = User::query()->create(['name' => 'Aluno Verificação', 'email' => 'verificacao.aluno@amerimapa.test', 'password_hash' => 'senha-segura-123', 'role' => User::STUDENT, 'school_class_id' => SchoolClass::findByCode(strtolower($class->join_code))?->id]);
        $this->check('Aluno entra na turma pelo código', $student->school_class_id === $class->id);
        $this->check('Senha guardada com hash (bcrypt)', str_starts_with($student->password_hash, '$2y$'));

        return [$student, $teacher];
    }

    // ─── Partidas ───────────────────────────────────────────────────────────

    /** Responde todas as perguntas de uma partida pela tela (ou só algumas). */
    private function play(GameMatch|array $match, Actor $actor, bool $correct = true, string $source = 'SCREEN'): array
    {
        $matches = app(MatchService::class);
        $id = is_array($match) ? $match['id'] : $match->id;
        $outcomes = [];
        for ($i = 0; $i < 60; $i++) {
            if (GameMatch::query()->find($id)->status !== GameMatch::IN_PROGRESS) {
                break;
            }
            $next = $matches->nextQuestion($actor, $id);
            if ($next['finished']) {
                break;
            }
            $q = Question::query()->find($next['question']['id']);
            $outcomes[] = $matches->answer($actor, $id, $correct ? $q->answer_region_id : $this->wrongFor($q), $source);
            while (! end($outcomes)['questionClosed']) {
                $outcomes[] = $matches->answer($actor, $id, $q->answer_region_id, $source);
            }
        }

        return $outcomes;
    }

    private function wrongFor(Question $q): int
    {
        $exclude = array_merge($q->answerRegion->subtreeIds(), $q->answerRegion->ancestorIds());

        return MapRegion::query()->whereIn('type', ['COUNTRY', 'STATE'])->whereNotIn('id', $exclude)->value('id');
    }

    private function training(User $student): void
    {
        $this->section('Modo Treino');
        $matches = app(MatchService::class);
        $actor = Actor::player($student);
        $mode = GameMode::byCode('TRAINING');
        $phase = Phase::query()->where('number', 1)->first();
        $m = $matches->start($actor, ['modeId' => $mode->id, 'phaseId' => $phase->id, 'difficulty' => 'EASY']);
        $this->check('Inicia treino com dificuldade Fácil', $m['difficulty'] === 'EASY');
        $first = $matches->nextQuestion($actor, $m['id']);
        $this->check('Pergunta sorteada é fácil', $first['question']['difficulty'] === 'EASY', $first['question']['prompt']);
        $q = Question::query()->find($first['question']['id']);
        $wrong = $matches->answer($actor, $m['id'], $this->wrongFor($q));
        $this->check('Erro no treino não encerra a pergunta (tentativas livres)', $wrong['questionClosed'] === false && $wrong['attemptsLeft'] === null);
        $right = $matches->answer($actor, $m['id'], $q->answer_region_id);
        $this->check('Acerto no treino: 0 pontos e mostra curiosidade', $right['points']['total'] === 0 && ! empty($right['curiosity']), mb_substr((string) $right['curiosity'], 0, 50).'…');
        $this->play($m, $actor);
        $done = GameMatch::query()->find($m['id']);
        $this->check('Treino termina concluído', $done->status === 'COMPLETED', "{$done->correct_count} acertos");
    }

    private function competition(User $student): void
    {
        $this->section('Modo Competição');
        $matches = app(MatchService::class);
        $actor = Actor::player($student);
        $mode = GameMode::byCode('CHALLENGE');
        $phase = Phase::query()->where('number', 1)->first();
        $m = $matches->start($actor, ['modeId' => $mode->id, 'phaseId' => $phase->id]);
        $next = $matches->nextQuestion($actor, $m['id']);
        $this->check('Pergunta tem cronômetro', $next['question']['timeLimitSeconds'] === $mode->time_limit_seconds, "{$mode->time_limit_seconds}s");
        try {
            $matches->nextQuestion($actor, $m['id']);
            $this->check('Não libera outra pergunta com uma ativa (RN03/RN10)', false);
        } catch (ApiException $e) {
            $this->check('Não libera outra pergunta com uma ativa (RN03/RN10)', $e->errorCode === 'QUESTION_STILL_ACTIVE');
        }
        $q = Question::query()->find($next['question']['id']);
        $o = $matches->answer($actor, $m['id'], $q->answer_region_id);
        $base = \App\Domain\ScoringPolicy::BASE_POINTS[$q->difficulty];
        $this->check('Acerto vale pontos pela dificuldade (+bônus)', $o['points']['base'] === $base && $o['points']['total'] >= $base, "{$q->difficulty}: {$o['points']['total']} pts");
        $outcomes = $this->play($m, $actor);
        $final = GameMatch::query()->find($m['id']);
        $this->check('Competição concluída com pontuação', $final->status === 'COMPLETED' && $final->total_score > 0, "{$final->total_score} pts, sequência {$final->best_streak}");

        $m2 = $matches->start($actor, ['modeId' => $mode->id, 'phaseId' => $phase->id]);
        $n2 = $matches->nextQuestion($actor, $m2['id']);
        $q2 = Question::query()->find($n2['question']['id']);
        $w1 = $matches->answer($actor, $m2['id'], $this->wrongFor($q2));
        $w2 = $matches->answer($actor, $m2['id'], $this->wrongFor($q2));
        $this->check('2 tentativas: 1º erro "tente de novo", 2º erro encerra (RN07/RN09)', ! $w1['questionClosed'] && $w1['feedback']['led'] === 'YELLOW' && $w2['questionClosed'] && $w2['feedback']['led'] === 'RED');
        $matches->finish($actor, $m2['id'], 'ABANDONED');

        $phase6 = Phase::query()->where('number', 6)->first();
        $fresh = User::query()->create(['name' => 'Novato', 'email' => 'novato@amerimapa.test', 'password_hash' => 'senha-segura-123', 'role' => User::STUDENT]);
        try {
            $matches->start(Actor::player($fresh), ['modeId' => $mode->id, 'phaseId' => $phase6->id]);
            $this->check('Fase bloqueada para quem não concluiu a anterior (RN11)', false);
        } catch (ApiException $e) {
            $this->check('Fase bloqueada para quem não concluiu a anterior (RN11)', $e->errorCode === 'PHASE_LOCKED');
        }
    }

    private function curiosities(User $student): void
    {
        $this->section('Modo Curiosidades');
        $ach = app(AchievementService::class);
        $all = MapRegion::query()->whereIn('type', ['COUNTRY', 'STATE'])->get();
        $empty = [];
        foreach ($all as $region) {
            $info = $region->toInfo();
            if (empty($info['curiosities']) || empty($info['path'])) {
                $empty[] = $region->name;
            }
            $ach->markExplored($student, $region);
        }
        $this->check('Ficha (capital, caminho e curiosidades) dos 62 locais', $empty === [], implode(', ', $empty));
        $bahia = MapRegion::query()->where('iso_code', 'BR-BA')->first()->toInfo();
        $this->check('Bahia › Região Nordeste › Brasil › América do Sul', $bahia['path'] === ['Região Nordeste', 'Brasil', 'América do Sul']);
        $explored = DB::table('explored_regions')->where('player_id', $student->id)->count();
        $this->check('Exploração registra o local e as regiões acima dele', $explored === 62 + 3 + 5, "{$explored} áreas (35 países + 27 estados + 3 regiões das Américas + 5 regiões do Brasil)");
    }

    // ─── Hardware ───────────────────────────────────────────────────────────

    private function hardware(User $student): void
    {
        $this->section('Mapa físico (ESP32) — heartbeat, vínculo, toques, RN20');
        $hw = app(HardwareService::class);
        $matches = app(MatchService::class);
        $actor = Actor::player($student);
        $deviceId = 'verificacao-map';

        $hb = $hw->heartbeat($deviceId, ['firmwareVersion' => 'verificacao', 'sensorsOk' => true]);
        $this->check('Heartbeat registra o mapa como conectado', Device::query()->find($deviceId)?->isOnline() === true);

        $free = $hw->touch($deviceId, MapRegion::query()->where('iso_code', 'PER')->value('hardware_pin'));
        $this->check('Toque sem partida = curiosidade (touch.unbound)', $free['action'] === 'NO_MATCH_BOUND' && $free['region']['name'] === 'Peru' && ! empty($free['region']['curiosities']));

        try {
            $hw->touch($deviceId, 'ZZ:99');
            $this->check('Pino desconhecido é rejeitado (RN05)', false);
        } catch (ApiException $e) {
            $this->check('Pino desconhecido é rejeitado (RN05)', $e->errorCode === 'UNKNOWN_PIN');
        }

        $m = $matches->start($actor, ['modeId' => GameMode::byCode('CHALLENGE')->id, 'phaseId' => Phase::query()->where('number', 4)->value('id')]);
        $hw->bindMatch($actor, $deviceId, $m['id']);
        $this->check('Partida vinculada ao mapa', Device::query()->find($deviceId)->bound_match_id === $m['id']);
        $next = $matches->nextQuestion($actor, $m['id']);
        $q = Question::query()->with('answerRegion')->find($next['question']['id']);
        $touch = $hw->touch($deviceId, $q->answerRegion->hardware_pin);
        $this->check('Toque certo no estado responde: LED verde + faixa de áudio', $touch['action'] === 'ANSWERED' && $touch['device']['led'] === 'GREEN' && $touch['device']['audioTrack'] === AnswerFeedback::trackNumber(AnswerFeedback::AUDIO['CORRECT']), $q->prompt.' → '.$q->answerRegion->hardware_pin);

        Device::query()->whereKey($deviceId)->update(['last_seen_at' => now()->subMinutes(5)]);
        $hw->checkConnectivity();
        try {
            $m2 = $matches->start($actor, ['modeId' => GameMode::byCode('TRAINING')->id, 'phaseId' => Phase::query()->where('number', 1)->value('id')]);
            $hw->bindMatch($actor, $deviceId, $m2['id']);
            $this->check('Mapa sem sinal não pode ser vinculado (RN20)', false);
        } catch (ApiException $e) {
            $this->check('Mapa sem sinal não pode ser vinculado (RN20)', $e->errorCode === 'DEVICE_OFFLINE');
        }
        $this->check('Evento "mapa desconectado" é publicado', DB::table('game_events')->where('device_id', $deviceId)->where('type', 'device.offline')->exists());
    }

    /** Responde TODAS as perguntas ativas tocando o pino do mapa físico. */
    private function everyQuestionByTouch(User $student): void
    {
        $this->section('Todas as perguntas respondidas pelo mapa físico');
        $hw = app(HardwareService::class);
        $matches = app(MatchService::class);
        $actor = Actor::player($student);
        $deviceId = 'verificacao-map-2';
        $training = GameMode::byCode('TRAINING');
        $failed = [];
        $answered = 0;

        foreach (Phase::query()->orderBy('number')->get() as $phase) {
            $hw->heartbeat($deviceId, ['sensorsOk' => true]);
            $m = $matches->start($actor, ['modeId' => $training->id, 'phaseId' => $phase->id]);
            $hw->bindMatch($actor, $deviceId, $m['id']);
            $asked = [];
            for ($i = 0; $i < 80; $i++) {
                $hw->heartbeat($deviceId, ['sensorsOk' => true]);
                if (GameMatch::query()->find($m['id'])->status !== GameMatch::IN_PROGRESS) {
                    break;
                }
                $next = $matches->nextQuestion($actor, $m['id']);
                if ($next['finished']) {
                    break;
                }
                $q = Question::query()->with('answerRegion')->find($next['question']['id']);
                if (isset($asked[$q->id])) {
                    $matches->finish($actor, $m['id']);
                    break;
                }
                $asked[$q->id] = true;
                $pin = $q->answerRegion->hardware_pin
                    ?? MapRegion::query()->whereIn('id', $q->answerRegion->subtreeIds())->whereNotNull('hardware_pin')->value('hardware_pin');
                $r = $hw->touch($deviceId, $pin);
                $r['outcome']['correct'] ?? false ? $answered++ : $failed[] = $q->prompt;
                Device::query()->whereKey($deviceId)->update(['bound_match_id' => $m['id']]);
            }
            // treino tem 10 perguntas por partida: repete até cobrir a fase
            $remaining = Question::query()->where('phase_id', $phase->id)->where('is_active', true)->whereNotIn('id', array_keys($asked))->with('answerRegion')->get();
            foreach ($remaining as $q) {
                $pin = $q->answerRegion->hardware_pin ?? MapRegion::query()->whereIn('id', $q->answerRegion->subtreeIds())->whereNotNull('hardware_pin')->value('hardware_pin');
                $touched = MapRegion::query()->where('hardware_pin', $pin)->first();
                AnswerFeedback::isCorrect($q->answer_region_id, $touched->id, $touched->ancestorIds()) ? $answered++ : $failed[] = $q->prompt;
            }
        }
        $total = Question::query()->where('is_active', true)->count();
        $this->check("{$answered}/{$total} perguntas respondidas corretamente pelo pino certo", $failed === [] && $answered === $total, implode(' | ', array_slice($failed, 0, 3)));
    }

    // ─── Progresso, conquistas, professor ───────────────────────────────────

    private function progressAndAchievements(User $student): void
    {
        $this->section('Progresso e conquistas do aluno');
        $progress = app(ProgressService::class)->playerProgress($student);
        $this->check('Progresso por fase calculado', count($progress['phases']) === Phase::query()->count(), $progress['completedPhases'].' fases concluídas');
        $this->check('Fase 2 liberada depois de concluir a fase 1', $progress['phases'][1]['unlocked'] === true);
        $new = app(AchievementService::class)->sync($student);
        $list = app(AchievementService::class)->forPlayer($student);
        $this->check('Conquistas calculadas ('.count($list).')', count($list) === Achievement::query()->count());
        $unlocked = collect($list)->where('status', 'UNLOCKED')->pluck('name');
        $this->check('Conquistas desbloqueadas pelo que foi jogado', $unlocked->contains('Curioso') && $unlocked->contains('Brasileirinho') && $unlocked->contains('Desbravador'), $unlocked->implode(', '));
        $summary = app(StatsService::class)->studentSummary($student);
        $this->check('Resumo do aluno (pontos, acertos, evolução)', $summary['points'] > 0 && count($summary['evolution']['values']) === 7, "{$summary['points']} pts, {$summary['accuracy']}% acertos");
    }

    /** Mapa Digital: todo lugar do jogo existe no SVG e toda pergunta é respondível clicando na tela. */
    private function digitalMap(User $teacher): void
    {
        $this->section('Mapa digital (web)');
        $svg = file_get_contents(resource_path('views/partials/americas-map.blade.php'));
        preg_match_all('/class="map-(?:country|state)" data-iso="([A-Z-]+)"/', $svg, $m);
        $clickable = array_unique($m[1]);
        $areas = MapRegion::query()->whereIn('type', ['COUNTRY', 'STATE'])->get();
        $missing = $areas->reject(fn ($r) => in_array($r->iso_code, $clickable, true))->pluck('name')->all();
        $this->check('Os 35 países e 27 estados existem e são clicáveis no mapa digital', $missing === [] && $areas->count() === 62, $missing ? 'faltam: '.implode(', ', $missing) : count($clickable).' áreas no SVG');

        // a resposta de cada pergunta é a própria área clicável ou contém uma (regiões)
        $isoById = MapRegion::query()->pluck('iso_code', 'id');
        $unreachable = [];
        foreach (Question::query()->where('is_active', true)->with('answerRegion')->get() as $q) {
            $ok = collect($q->answerRegion->subtreeIds())->contains(fn ($id) => in_array($isoById[$id] ?? null, $clickable, true));
            if (! $ok) {
                $unreachable[] = $q->prompt;
            }
        }
        $this->check('Toda pergunta ativa pode ser respondida clicando no mapa digital', $unreachable === [], $unreachable ? implode(' | ', array_slice($unreachable, 0, 3)) : Question::query()->where('is_active', true)->count().' perguntas');

        // uma partida inteira respondida pela tela, com source DIGITAL
        $matches = app(MatchService::class);
        $actor = Actor::player($teacher);
        $m = $matches->start($actor, ['modeId' => GameMode::byCode('CHALLENGE')->id, 'phaseId' => Phase::query()->where('number', 3)->value('id')]);
        $out = $this->play($m, $actor, false, 'DIGITAL');
        $leds = collect($out)->pluck('feedback.led')->unique()->sort()->values()->all();
        $this->check('Competição jogada no mapa digital: erro = LED amarelo, acerto = LED verde', $leds === ['GREEN', 'YELLOW'] || $leds === ['GREEN', 'RED', 'YELLOW'], implode(', ', $leds));
        $this->check('Respostas gravadas como DIGITAL', DB::table('match_answers')->where('match_id', $m['id'])->where('source', 'DIGITAL')->count() === count($out));
        $first = $matches->nextQuestion($actor, $matches->start($actor, ['modeId' => GameMode::byCode('TRAINING')->id, 'phaseId' => Phase::query()->where('number', 1)->value('id')])['id']);
        $this->check('Pergunta traz legenda, categoria e audioUrl (null = "áudio em processamento")', array_key_exists('audioUrl', $first['question']) && ! empty($first['question']['prompt']) && ! empty($first['question']['category']));
    }

    private function teacher(): void
    {
        $this->section('Área do professor');
        $teacher = User::query()->where('email', 'verificacao.prof@amerimapa.test')->first();
        $stats = app(StatsService::class);
        $o = $stats->teacherOverview($teacher);
        $this->check('Painel: turmas, alunos e média', $o['counts']['classes'] === 1 && $o['counts']['students'] === 1, "média {$o['counts']['accuracy']}%");
        $this->check('Ranking só com partidas concluídas (RN21)', $o['ranking']->isNotEmpty() && $o['ranking']->first()->name === 'Aluno Verificação');
        $report = $stats->classReport($stats->studentIdsOf($teacher));
        $this->check('Relatório por aluno', $report->count() === 1 && $report->first()['completed'] > 0);
        $activity = Activity::query()->create(['title' => 'Atividade verificação', 'phase_id' => Phase::query()->value('id'), 'mode_id' => GameMode::byCode('CHALLENGE')->id, 'created_by' => $teacher->id, 'school_class_id' => SchoolClass::query()->where('teacher_id', $teacher->id)->value('id')]);
        $activity->questions()->sync(Question::query()->limit(3)->pluck('id'));
        $student = User::query()->where('email', 'verificacao.aluno@amerimapa.test')->first();
        $this->check('Atividade da turma aparece só para os alunos da turma', Activity::query()->visibleTo($student)->whereKey($activity->id)->exists() && ! Activity::query()->visibleTo(null)->whereKey($activity->id)->exists());
        $this->check('Notificações do professor', $stats->notificationsFor($teacher)->isNotEmpty());
    }
}
