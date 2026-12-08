<?php

namespace App\Http\Controllers\Web;

use App\Domain\Actor;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Device;
use App\Models\GameMatch;
use App\Models\GameMode;
use App\Models\MapRegion;
use App\Models\Phase;
use App\Services\AchievementService;
use App\Services\ProgressService;
use App\Services\StatsService;
use Illuminate\Http\Request;

/** Telas de jogo: lista de atividades, partida, exploração e resultado. */
class PlayController extends Controller
{
    public function __construct(
        private readonly StatsService $stats,
        private readonly ProgressService $progress,
    ) {}

    private function actor(Request $request): Actor
    {
        return $request->user() ? Actor::player($request->user()) : Actor::guest($request->session()->get('guest_id'));
    }

    public const MODE_SLUGS = ['treino' => GameMode::TRAINING, 'competicao' => GameMode::CHALLENGE];

    /** Tela "Atividade": escolha do modo (Treino, Competição, Curiosidades) e missões. */
    public function activities(Request $request)
    {
        $actor = $this->actor($request);

        return view('student.activities', [
            'activities' => $this->stats->activitiesFor($request->user(), $actor),
            'modes' => GameMode::query()->get()->keyBy('code'),
            'explored' => $request->user()?->exploredRegions()->count() ?? 0,
        ]);
    }

    /** Escolha do conteúdo e da dificuldade para o Treino ou a Competição. */
    public function mode(Request $request, string $modo)
    {
        $actor = $this->actor($request);
        $mode = GameMode::byCode(self::MODE_SLUGS[$modo]);

        return view('student.mode', [
            'slug' => $modo,
            'mode' => $mode,
            'activities' => $this->stats->activitiesFor($request->user(), $actor),
            'phases' => $this->progress->availablePhases($actor),
            'counts' => \App\Models\Question::query()->where('is_active', true)->groupBy('phase_id', 'difficulty')
                ->selectRaw('phase_id, difficulty, COUNT(*) as c')->get()->groupBy('phase_id'),
        ]);
    }

    /**
     * /jogar?atividade=3  ·  /jogar?modo=4&fase=2  ·  /jogar?partida=12 (retomar)
     * A partida é criada/conduzida pelo JavaScript via API (/api/v1/matches).
     */
    public function play(Request $request)
    {
        $activity = $request->integer('atividade') ? Activity::query()->visibleTo($request->user())->with(['mode', 'phase'])->find($request->integer('atividade')) : null;
        $match = $request->integer('partida') ? GameMatch::query()->with(['mode', 'phase', 'activity'])->find($request->integer('partida')) : null;
        if ($match && ! $this->actor($request)->canAccessMatch($match)) {
            abort(403);
        }
        if ($match && $match->status !== GameMatch::IN_PROGRESS) {
            return redirect()->route('match.result', $match->id);
        }

        $mode = $request->integer('modo') ? GameMode::query()->find($request->integer('modo')) : null;
        $phase = $request->integer('fase') ? Phase::query()->find($request->integer('fase')) : null;
        if (! $match && ! $activity && (! $mode || ! $phase)) {
            return redirect()->route('activities')->with('status', 'Escolha uma atividade ou um modo e uma fase para jogar.');
        }
        $phase ??= $activity?->phase;
        if ($mode?->code === GameMode::EXPLORATION) {
            return redirect()->route('explore');
        }

        $focusId = $match?->activity?->focus_region_id ?? $activity?->focus_region_id;
        $currentPhase = $match?->phase ?? $phase;
        if (! $focusId && $currentPhase && in_array($currentPhase->number, [4, 5], true)) {
            $focusId = MapRegion::query()->where('iso_code', 'BRA')->value('id'); // fases do Brasil: mapa aproximado
        }
        $focusIsos = $focusId ? MapRegion::query()->whereIn('id', MapRegion::query()->find($focusId)?->subtreeIds() ?? [])->whereNotNull('iso_code')->pluck('iso_code')->all() : [];
        $difficulty = in_array($request->query('dificuldade'), ['EASY', 'MEDIUM', 'HARD'], true) ? $request->query('dificuldade') : null;

        $data = [
            'activity' => $activity ?? $match?->activity,
            'match' => $match,
            'mode' => $match?->mode ?? $mode ?? $activity?->mode,
            'phase' => $match?->phase ?? $phase ?? $activity?->phase,
            'focusIsos' => $focusIsos,
            'difficulty' => $match?->difficulty ?? $difficulty,
            'defaultDevice' => config('amerimapa.default_device_id'),
        ];

        // Antes de começar: mapa digital (na tela) ou mapa físico (ESP32)?
        $map = $this->mapChoice($request);
        if (! $map) {
            return $this->chooseMap($request, $data['mode']?->name ? 'Modo '.$data['mode']->name : 'Jogo', $data['activity']?->title ?? ($data['phase'] ? 'Fase '.$data['phase']->number.' — '.$data['phase']->title : null), $data['mode']?->code);
        }

        return view($map === 'digital' ? 'play.digital' : 'student.play', $data);
    }

    /** mapa=digital|fisico na URL; guarda a última escolha para destacá-la na próxima vez. */
    private function mapChoice(Request $request): ?string
    {
        $map = $request->query('mapa');
        if (! in_array($map, ['digital', 'fisico'], true)) {
            return null;
        }
        $request->session()->put('map_choice', $map);

        return $map;
    }

    private function chooseMap(Request $request, string $title, ?string $subtitle, ?string $modeCode)
    {
        $devices = Device::query()->get();
        $online = $devices->first(fn (Device $d) => $d->isOnline());

        return view('play.choose', [
            'title' => $title,
            'subtitle' => $subtitle,
            'modeCode' => $modeCode,
            'digitalUrl' => $request->fullUrlWithQuery(['mapa' => 'digital']),
            'physicalUrl' => $request->fullUrlWithQuery(['mapa' => 'fisico']),
            'device' => $online ?? $devices->first(),
            'deviceOnline' => (bool) $online,
            'last' => $request->session()->get('map_choice', 'digital'),
            'backUrl' => url()->previous() !== $request->fullUrl() ? url()->previous() : route('activities'),
        ]);
    }

    /** Central do Mapa Digital: escolhe modo, fase e dificuldade e já entra no mapa da tela. */
    public function digitalHub(Request $request)
    {
        $actor = $this->actor($request);
        $modes = GameMode::query()->get()->keyBy('code');

        return view('play.hub', [
            'modes' => $modes,
            'phases' => $this->progress->availablePhases($actor),
            'activities' => $this->stats->activitiesFor($request->user(), $actor),
            'counts' => \App\Models\Question::query()->where('is_active', true)->groupBy('phase_id', 'difficulty')
                ->selectRaw('phase_id, difficulty, COUNT(*) as c')->get()->groupBy('phase_id'),
            'totals' => [
                'countries' => MapRegion::query()->where('type', 'COUNTRY')->count(),
                'states' => MapRegion::query()->where('type', 'STATE')->count(),
                'questions' => \App\Models\Question::query()->where('is_active', true)->count(),
            ],
        ]);
    }

    public function explore(Request $request, AchievementService $achievements)
    {
        $map = $this->mapChoice($request);
        if (! $map) {
            return $this->chooseMap($request, 'Modo Curiosidades', 'Toque nos países e estados para descobrir curiosidades', GameMode::EXPLORATION);
        }

        $explored = $request->user()
            ? MapRegion::query()->whereIn('id', $request->user()->exploredRegions()->pluck('map_regions.id'))->whereNotNull('iso_code')->pluck('iso_code')->all()
            : [];

        return view($map === 'digital' ? 'play.explore-digital' : 'student.explore', [
            'explored' => $explored,
            'countriesTotal' => MapRegion::query()->where('type', 'COUNTRY')->count(),
            'statesTotal' => MapRegion::query()->where('type', 'STATE')->count(),
            'mode' => GameMode::byCode(GameMode::EXPLORATION),
            'defaultDevice' => config('amerimapa.default_device_id'),
        ]);
    }

    public function result(Request $request, GameMatch $match, AchievementService $achievements)
    {
        if (! $this->actor($request)->canAccessMatch($match)) {
            abort(403);
        }
        $match->load(['mode', 'phase', 'activity', 'answers' => fn ($q) => $q->orderBy('id'), 'answers.question.answerRegion', 'answers.touchedRegion']);
        $finalAnswers = $match->answers->groupBy('question_id')->map(fn ($g) => $g->last());

        $recent = $request->user()
            ? $request->user()->achievements()->wherePivot('unlocked_at', '>=', $match->started_at)->get()
            : collect();

        return view('student.result', [
            'match' => $match,
            'answers' => $finalAnswers->values(),
            'newAchievements' => $recent,
            'training' => GameMode::byCode(GameMode::TRAINING),
        ]);
    }
}
