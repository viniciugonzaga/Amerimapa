<?php

namespace App\Http\Controllers\Api;

use App\Models\Achievement;
use App\Services\StatsService;
use Illuminate\Http\Request;

/** Dados agregados para o painel do professor e catálogo de conquistas. */
class DashboardController extends ApiController
{
    public function teacher(Request $request, StatsService $stats)
    {
        $o = $stats->teacherOverview($this->actor($request)->player);

        return $this->ok([
            'counts' => $o['counts'],
            'chart' => $o['chart'],
            'classes' => $o['classes']->map->toApi(),
            'recentActivities' => $o['recentActivities']->map->toApi(),
            'ranking' => $o['ranking']->map(fn ($r) => [
                'rank' => $r->rank, 'playerId' => $r->id, 'playerName' => $r->name, 'className' => $r->class_name,
                'points' => (int) $r->points, 'accuracy' => $r->accuracy,
            ]),
            'device' => $o['device']?->toApi(),
        ]);
    }

    public function notifications(Request $request, StatsService $stats)
    {
        return $this->ok($stats->notificationsFor($this->actor($request)->player, 20)->map(fn ($n) => [
            'icon' => $n['icon'], 'color' => $n['color'], 'text' => $n['text'], 'url' => $n['url'],
            'at' => $n['at']->toIso8601String(), 'pinned' => $n['pinned'] ?? false,
        ]));
    }

    /** Relatório por aluno de uma turma do professor. */
    public function classReport(Request $request, int $id, StatsService $stats)
    {
        $teacher = $this->actor($request)->player;
        $class = $stats->classesOf($teacher)->firstWhere('id', $id) ?? throw \App\Exceptions\ApiException::notFound('Turma', $id);
        $ids = $class->students()->pluck('id')->all();

        return $this->ok([
            'class' => $class->toApi(),
            'students' => $stats->classReport($ids)->map(fn ($r) => [
                'id' => $r['student']->id, 'name' => $r['student']->name, 'email' => $r['student']->email,
                'matches' => $r['matches'], 'completed' => $r['completed'], 'points' => $r['points'],
                'accuracy' => $r['accuracy'], 'bestStreak' => $r['bestStreak'], 'lastPlayed' => $r['lastPlayed']?->toIso8601String(),
            ])->values(),
            'hardestQuestions' => $stats->hardestQuestions($ids),
            'dailyAccuracy' => $stats->dailyAccuracy(fn ($q) => $q->whereIn('player_id', $ids), StatsService::period($request->query('days'))),
        ]);
    }

    public function avatars()
    {
        return $this->ok(collect(\App\Models\User::IMAGE_AVATARS)->map(fn ($a) => [
            'key' => $a, 'url' => \App\Models\User::avatarUrl($a), 'group' => str_starts_with($a, 'profess') ? 'TEACHER' : 'STUDENT',
        ]));
    }

    public function achievements()
    {
        return $this->ok(Achievement::query()->orderBy('sort_order')->get(['id', 'code', 'name', 'description', 'icon', 'color', 'rule', 'target']));
    }
}
