<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\GameMode;
use App\Models\MapRegion;
use App\Models\Phase;
use App\Models\Question;
use App\Models\SchoolClass;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Cobertura ampla: todas as rotas da API e das telas, os 62 locais do mapa físico,
 * o banco oficial de perguntas, cadastro de aluno/professor e todas as opções do perfil.
 */
class FullCoverageTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = ['X-Device-Key' => 'chave-de-teste', 'X-Device-Id' => 'map-01'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['amerimapa.device_key' => 'chave-de-teste', 'amerimapa.teacher_signup_code' => 'CODIGO-PROF']);
        $this->seed(ContentSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    private function token(string $email): array
    {
        $t = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'amerimapa123'])->assertOk()->json('data.token');

        return ['Authorization' => 'Bearer '.$t];
    }

    public function test_every_public_and_student_api_route(): void
    {
        $h = $this->token('sofia@amerimapa.com');
        $sofia = User::where('email', 'sofia@amerimapa.com')->first();
        $region = MapRegion::where('iso_code', 'BRA')->first();

        foreach ([
            '/api/v1/health', '/api/v1/regions', '/api/v1/regions?type=STATE', "/api/v1/regions/{$region->id}", "/api/v1/regions/{$region->id}/info",
            "/api/v1/regions/pin/{$region->hardware_pin}", '/api/v1/categories', '/api/v1/phases', '/api/v1/phases/available', '/api/v1/game-modes',
            '/api/v1/leaderboard', '/api/v1/achievements', '/api/v1/activities', '/api/v1/avatars',
        ] as $url) {
            $this->getJson($url)->assertOk();
        }
        $this->assertCount(27, $this->getJson('/api/v1/regions?type=STATE')->json('data'));
        $this->assertNotEmpty($this->getJson('/api/v1/game-modes')->json('data.0.texts'));

        foreach ([
            '/api/v1/auth/me', "/api/v1/players/{$sofia->id}", "/api/v1/players/{$sofia->id}/progress", "/api/v1/players/{$sofia->id}/matches",
            "/api/v1/players/{$sofia->id}/achievements", "/api/v1/players/{$sofia->id}/summary", "/api/v1/players/{$sofia->id}/preferences",
            '/api/v1/matches', '/api/v1/hardware/status', '/api/v1/hardware/events/poll?deviceId=map-01',
        ] as $url) {
            $this->getJson($url, $h)->assertOk();
        }
        $this->putJson("/api/v1/players/{$sofia->id}/preferences", ['largeFont' => true, 'highContrast' => true], $h)->assertOk()->assertJsonPath('data.largeFont', true);
        $this->patchJson("/api/v1/players/{$sofia->id}", ['nickname' => 'Sofi', 'avatar' => 'menina-2'], $h)->assertOk()->assertJsonPath('data.avatar', 'menina-2');
        $code = SchoolClass::where('name', 'Turma 3')->value('join_code');
        $this->postJson("/api/v1/players/{$sofia->id}/join-class", ['classCode' => strtolower($code)], $h)->assertOk()->assertJsonPath('data.schoolClass.name', 'Turma 3');

        // aluno não acessa nada de professor nem dados de outros
        $other = User::where('role', 'STUDENT')->where('id', '!=', $sofia->id)->first();
        $this->getJson("/api/v1/players/{$other->id}", $h)->assertForbidden();
        foreach (['/api/v1/players', '/api/v1/questions', '/api/v1/classes', '/api/v1/dashboard/teacher', '/api/v1/notifications'] as $url) {
            $this->getJson($url, $h)->assertForbidden();
        }
        $this->postJson('/api/v1/auth/logout', [], $h)->assertNoContent();
        $this->getJson('/api/v1/auth/me', $h)->assertUnauthorized();
    }

    public function test_every_teacher_api_route(): void
    {
        $h = $this->token('mariana@amerimapa.com');
        $class = SchoolClass::where('name', 'Turma 1')->first();
        foreach (['/api/v1/players', '/api/v1/questions', '/api/v1/classes', "/api/v1/classes/{$class->id}", '/api/v1/dashboard/teacher',
            '/api/v1/notifications', "/api/v1/reports/classes/{$class->id}"] as $url) {
            $this->getJson($url, $h)->assertOk();
        }
        // CRUD de turma, aluno, pergunta, atividade e região
        $newClass = $this->postJson('/api/v1/classes', ['name' => 'Turma API', 'grade' => '6º ano', 'color' => 'teal'], $h)->assertCreated()->json('data');
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $newClass['joinCode']);
        $this->patchJson("/api/v1/classes/{$newClass['id']}", ['grade' => '7º ano'], $h)->assertOk();
        $student = $this->postJson('/api/v1/players', ['name' => 'Aluno API', 'email' => 'aluno.api@x.com', 'password' => 'segredo123', 'schoolClassId' => $newClass['id']], $h)->assertCreated()->json('data');
        $q = $this->postJson('/api/v1/questions', ['prompt' => 'Encontre a terra do frevo', 'difficulty' => 'MEDIUM', 'answerRegionId' => MapRegion::where('iso_code', 'BR-PE')->value('id'), 'phaseId' => Phase::where('number', 6)->value('id'), 'categoryId' => 1], $h)->assertCreated()->json('data');
        $this->patchJson("/api/v1/questions/{$q['id']}", ['difficulty' => 'HARD'], $h)->assertOk();
        $act = $this->postJson('/api/v1/activities', ['title' => 'Atividade API', 'phaseId' => Phase::value('id'), 'modeId' => GameMode::byCode('CHALLENGE')->id, 'schoolClassId' => $newClass['id'], 'questionIds' => [$q['id']]], $h)->assertCreated()->json('data');
        $this->patchJson("/api/v1/activities/{$act['id']}", ['title' => 'Atividade API 2'], $h)->assertOk();
        $this->postJson('/api/v1/regions', ['name' => 'Fernando de Noronha', 'type' => 'STATE', 'parentId' => MapRegion::where('iso_code', 'BR-PE')->value('id'), 'hardwarePin' => '5F:05', 'isoCode' => 'BR-FN'], $h)->assertCreated();
        $this->postJson('/api/v1/regions', ['name' => 'Repetido', 'type' => 'STATE', 'hardwarePin' => '5F:05'], $h)->assertStatus(400);
        $this->deleteJson("/api/v1/activities/{$act['id']}", [], $h)->assertNoContent();
        $this->deleteJson("/api/v1/questions/{$q['id']}", [], $h)->assertNoContent();
        $this->deleteJson("/api/v1/players/{$student['id']}", [], $h)->assertNoContent();
        $this->deleteJson("/api/v1/classes/{$newClass['id']}", [], $h)->assertNoContent();
        // professor não apaga partidas (só admin)
        $this->deleteJson('/api/v1/matches/1', [], $h)->assertForbidden();
    }

    public function test_registration_of_student_and_teacher_api_and_web(): void
    {
        $code = SchoolClass::where('name', 'Turma 2')->value('join_code');
        $this->postJson('/api/v1/auth/register', ['name' => 'Ana Nova', 'email' => 'ana.nova@x.com', 'password' => 'segredo123', 'classCode' => $code])
            ->assertCreated()->assertJsonPath('data.player.role', 'STUDENT')->assertJsonPath('data.home', '/inicio');
        $this->assertSame('Turma 2', User::where('email', 'ana.nova@x.com')->first()->schoolClass->name);
        $this->postJson('/api/v1/auth/register', ['name' => 'Prof X', 'email' => 'prof.x@x.com', 'password' => 'segredo123', 'role' => 'TEACHER', 'teacherCode' => 'errado'])->assertForbidden();
        $this->postJson('/api/v1/auth/register', ['name' => 'Prof X', 'email' => 'prof.x@x.com', 'password' => 'segredo123', 'role' => 'TEACHER', 'teacherCode' => 'CODIGO-PROF'])
            ->assertCreated()->assertJsonPath('data.player.role', 'TEACHER')->assertJsonPath('data.home', '/professor');
        $this->postJson('/api/v1/auth/register', ['name' => 'X', 'email' => 'x@x.com', 'password' => 'segredo123', 'classCode' => 'ZZZZZZ'])->assertStatus(422);

        // telas
        $this->get('/cadastro?perfil=professor')->assertOk()->assertSee('Sou professor');
        $this->post('/cadastro', ['role' => 'teacher', 'name' => 'Prof Web', 'email' => 'prof.web@x.com', 'password' => 'segredo123', 'password_confirmation' => 'segredo123', 'teacher_code' => 'errado'])->assertSessionHasErrors('teacher_code');
        $this->post('/cadastro', ['role' => 'teacher', 'name' => 'Prof Web', 'email' => 'prof.web@x.com', 'password' => 'segredo123', 'password_confirmation' => 'segredo123', 'teacher_code' => 'CODIGO-PROF'])->assertRedirect(route('teacher.dashboard'));
        $this->get('/professor')->assertOk();
        $this->post('/sair');
        $this->post('/cadastro', ['role' => 'student', 'name' => 'Aluno Web', 'email' => 'aluno.web@x.com', 'password' => 'segredo123', 'password_confirmation' => 'segredo123', 'class_code' => $code])->assertRedirect(route('student.home'));
        $this->assertSame('Turma 2', User::where('email', 'aluno.web@x.com')->first()->schoolClass->name);
    }

    public function test_every_profile_option(): void
    {
        $sofia = User::where('email', 'sofia@amerimapa.com')->first();
        $this->actingAs($sofia);
        $this->get('/perfil')->assertOk()->assertSee('Minha turma')->assertSee('Excluir minha conta');
        $this->put('/perfil', ['name' => 'Sofia A.', 'nickname' => 'Sofi', 'email' => 'sofia@amerimapa.com', 'avatar' => 'menina-3'])->assertSessionHasNoErrors();
        $this->assertSame('menina-3', $sofia->refresh()->avatar);
        $this->putJson('/perfil/acessibilidade', ['large_font' => '1', 'high_contrast' => '1', 'reduced_motion' => '1'])->assertOk()->assertJsonPath('data.audioInstructions', false);
        $this->get('/perfil')->assertSee('a11y-large-font a11y-high-contrast a11y-reduced-motion', false);
        $this->put('/perfil/senha', ['current_password' => 'errada', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1'])->assertSessionHasErrors('current_password');
        $this->put('/perfil/senha', ['current_password' => 'amerimapa123', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1'])->assertSessionHasNoErrors();
        $this->put('/perfil/turma', ['class_code' => 'XXXXXX'])->assertSessionHasErrors('class_code');
        $this->put('/perfil/turma', ['class_code' => SchoolClass::where('name', 'Turma 4')->value('join_code')])->assertSessionHasNoErrors();
        $this->assertSame('Turma 4', $sofia->refresh()->schoolClass->name);
        $this->delete('/perfil', ['password_confirm' => 'errada'])->assertSessionHasErrors('password_confirm');
        $this->delete('/perfil', ['password_confirm' => 'novasenha1'])->assertRedirect(route('login'));
        $this->assertNull(User::find($sofia->id));
    }

    public function test_all_62_areas_of_the_physical_map(): void
    {
        $this->postJson('/api/v1/hardware/heartbeat', ['firmwareVersion' => 'teste'], self::DEVICE)->assertOk();
        $areas = MapRegion::whereIn('type', ['COUNTRY', 'STATE'])->get();
        $this->assertCount(62, $areas);
        foreach ($areas as $area) {
            $r = $this->postJson('/api/v1/hardware/touches', ['pin' => $area->hardware_pin], self::DEVICE)->assertOk();
            $this->assertSame('NO_MATCH_BOUND', $r->json('data.action'), $area->name);
            $this->assertSame($area->name, $r->json('data.region.name'));
            $this->assertNotEmpty($r->json('data.region.curiosities'), "{$area->name} sem curiosidade");
            $this->assertNotEmpty($r->json('data.region.capital'));
        }
        // o banco oficial (docx) está no jogo: pergunta e curiosidade de cada local
        foreach (ContentSeeder::bank()['locais'] as $name => [$prompt, , $curiosity]) {
            $q = Question::where('prompt', $prompt)->where('is_active', true)->first();
            $this->assertNotNull($q, "Pergunta oficial ausente: {$prompt}");
            $this->assertSame($name, $q->answerRegion->name);
            $this->assertTrue(MapRegion::where('name', $name)->first()->curiosities()->where('text', $curiosity)->exists(), "Curiosidade oficial ausente: {$name}");
        }
    }

    public function test_competition_answered_entirely_by_the_esp32(): void
    {
        $h = $this->token('mariana@amerimapa.com'); // professor abre qualquer fase
        $this->postJson('/api/v1/hardware/heartbeat', [], self::DEVICE)->assertOk();
        $phase = Phase::where('number', 5)->first(); // perguntas oficiais dos estados
        $id = $this->postJson('/api/v1/matches', ['modeId' => GameMode::byCode('CHALLENGE')->id, 'phaseId' => $phase->id], $h)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/hardware/bind-match', ['deviceId' => 'map-01', 'matchId' => $id], $h)->assertOk();
        $answered = 0;
        while (true) {
            $next = $this->postJson("/api/v1/matches/{$id}/next-question", [], $h)->assertOk()->json('data');
            if ($next['finished']) {
                break;
            }
            $pin = Question::find($next['question']['id'])->answerRegion->hardware_pin;
            $touch = $this->postJson('/api/v1/hardware/touches', ['pin' => $pin], self::DEVICE)->assertOk();
            $this->assertTrue($touch->json('data.outcome.correct'));
            $this->assertSame('GREEN', $touch->json('data.device.led'));
            $answered++;
            if ($touch->json('data.outcome.match.status') !== 'IN_PROGRESS') {
                break;
            }
            $this->postJson('/api/v1/hardware/heartbeat', [], self::DEVICE);
        }
        $this->assertSame(10, $answered);
        $this->getJson("/api/v1/matches/{$id}", $h)->assertJsonPath('data.status', 'COMPLETED')->assertJsonPath('data.correctCount', 10);
        $this->getJson("/api/v1/hardware/events/poll?matchId={$id}&after=0", $h)->assertJsonFragment(['type' => 'match.finished']);
    }

    public function test_every_web_screen_for_each_profile(): void
    {
        $student = User::where('email', 'sofia@amerimapa.com')->first();
        $activity = Activity::whereNull('school_class_id')->first();
        foreach (['/inicio', '/atividades', '/atividades/treino', '/atividades/competicao', '/curiosidades', '/progresso', '/progresso?periodo=30',
            '/conquistas', '/perfil', "/jogar?atividade={$activity->id}", '/jogar?modo='.GameMode::byCode('TRAINING')->id.'&fase=1&dificuldade=EASY',
            '/partidas/'.$student->matches()->value('id').'/resultado'] as $url) {
            $this->actingAs($student)->get($url)->assertOk();
        }
        $this->actingAs($student)->get('/professor')->assertRedirect(); // aluno não entra na área do professor

        $teacher = User::where('email', 'mariana@amerimapa.com')->first();
        $class = SchoolClass::where('teacher_id', $teacher->id)->first();
        foreach (['/professor', '/professor?periodo=15', '/professor/turmas', "/professor/turmas/{$class->id}", '/professor/atividades', '/professor/atividades/nova',
            "/professor/atividades/{$activity->id}/editar", '/professor/perguntas', '/professor/perguntas/nova', '/professor/regioes', '/professor/desempenho',
            '/professor/relatorios', '/professor/dispositivo', '/professor/buscar?q=Turma', '/perfil'] as $url) {
            $this->actingAs($teacher)->get($url)->assertOk();
        }
        $this->actingAs($teacher)->get('/professor/relatorios/exportar')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->actingAs($teacher)->get('/inicio')->assertRedirect(); // professor não usa a tela inicial do aluno
        $this->actingAs($teacher)->get('/professor/professores')->assertForbidden();
    }

    public function test_verification_command_passes(): void
    {
        $this->assertSame(0, Artisan::call('amerimapa:verificar'), Artisan::output());
    }
}
