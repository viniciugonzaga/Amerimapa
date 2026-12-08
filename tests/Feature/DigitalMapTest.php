<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\GameMode;
use App\Models\MapRegion;
use App\Models\Phase;
use App\Models\Question;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Mapa Digital: escolha digital/físico, telas do mapa na web, respostas DIGITAL e áudios. */
class DigitalMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    private function student(): User
    {
        return User::where('email', 'sofia@amerimapa.com')->first();
    }

    private function token(string $email): array
    {
        return ['Authorization' => 'Bearer '.$this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'amerimapa123'])->json('data.token')];
    }

    public function test_every_start_asks_digital_or_physical_map(): void
    {
        $training = GameMode::byCode('TRAINING')->id;
        $activity = Activity::whereNull('school_class_id')->first();
        $this->actingAs($this->student());
        foreach (["/jogar?modo={$training}&fase=1", "/jogar?atividade={$activity->id}", '/curiosidades'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Em qual mapa você vai jogar?')
                ->assertSee('Mapa Digital')->assertSee('Mapa Físico')
                ->assertSee('mapa=digital', false)->assertSee('mapa=fisico', false)
                ->assertDontSee('data-digital-game', false);
        }
        // professor no Modo Sala de Aula também escolhe
        $teacher = User::where('email', 'mariana@amerimapa.com')->first();
        $this->actingAs($teacher)->get('/jogar?modo='.GameMode::byCode('CLASSROOM')->id."&atividade={$activity->id}")->assertOk()->assertSee('Em qual mapa você vai jogar?');
    }

    public function test_digital_and_physical_screens(): void
    {
        $training = GameMode::byCode('TRAINING')->id;
        $this->actingAs($this->student());
        $this->get("/jogar?modo={$training}&fase=1&mapa=digital")->assertOk()
            ->assertSee('data-digital-game', false)->assertSee('Legenda da pergunta')->assertSee('Ouvir áudio')
            ->assertSee('Áudio ainda em processamento, leia a legenda para resolver a pergunta.')
            ->assertSee('class="americas-map"', false)->assertSee('js/mapa-digital.js', false)
            ->assertSee('Usar mapa físico');
        $this->assertSame('digital', session('map_choice'));
        $this->get("/jogar?modo={$training}&fase=1&mapa=fisico")->assertOk()->assertSee('data-game=', false)->assertDontSee('data-digital-game', false);
        $this->get('/curiosidades?mapa=digital')->assertOk()->assertSee('data-digital-explore', false)->assertSee('Encontrar no mapa');
        $this->get('/curiosidades?mapa=fisico')->assertOk()->assertSee('data-explore=', false);
        $this->get('/jogar?modo='.$training.'&fase=1')->assertSee('Sua última escolha');
    }

    public function test_digital_hub_for_student_teacher_and_guest(): void
    {
        $this->actingAs($this->student())->get('/mapa-digital')->assertOk()->assertSee('Mapa')->assertSee('Monte a sua partida no mapa digital')
            ->assertSee('name="mapa" value="digital"', false)->assertDontSee('Sala de Aula</span>', false);
        $this->get('/inicio')->assertSee(route('digital'));
        $this->get('/atividades')->assertSee(route('digital'));
        $teacher = User::where('email', 'mariana@amerimapa.com')->first();
        $this->actingAs($teacher)->get('/mapa-digital')->assertOk()->assertSee('Sala de Aula')->assertSee('Mapa digital');
        $this->post('/sair');
        $this->post('/visitante');
        $this->get('/mapa-digital')->assertOk();
    }

    public function test_answers_from_the_digital_map_follow_the_same_rules(): void
    {
        $h = $this->token('sofia@amerimapa.com');
        $id = $this->postJson('/api/v1/matches', ['modeId' => GameMode::byCode('CHALLENGE')->id, 'phaseId' => Phase::where('number', 1)->value('id')], $h)->assertCreated()->json('data.id');
        $q = $this->postJson("/api/v1/matches/{$id}/next-question", [], $h)->assertOk()->json('data.question');
        $this->assertArrayHasKey('audioUrl', $q);
        $this->assertNull($q['audioUrl']); // ainda não há MP3 em public/audio
        $this->assertNotEmpty($q['category']);
        $question = Question::find($q['id']);
        $wrong = MapRegion::where('type', 'COUNTRY')->get()->first(fn ($r) => ! \App\Domain\AnswerFeedback::isCorrect($question->answer_region_id, $r->id, $r->ancestorIds()));

        $first = $this->postJson("/api/v1/matches/{$id}/answers", ['regionId' => $wrong->id, 'source' => 'DIGITAL'], $h)->assertOk()->json('data');
        $this->assertFalse($first['correct']);
        $this->assertSame('YELLOW', $first['feedback']['led']);
        $this->assertArrayHasKey('audioUrl', $first['feedback']);
        $right = $this->postJson("/api/v1/matches/{$id}/answers", ['regionId' => $question->answer_region_id, 'source' => 'DIGITAL'], $h)->assertOk()->json('data');
        $this->assertTrue($right['correct']);
        $this->assertSame('GREEN', $right['feedback']['led']);
        $this->assertArrayHasKey('curiosityAudioUrl', $right);
        $this->assertSame(2, DB::table('match_answers')->where('match_id', $id)->where('source', 'DIGITAL')->count());
        $this->postJson("/api/v1/matches/{$id}/answers", ['regionId' => 1, 'source' => 'OUTRO'], $h)->assertStatus(400);
    }

    public function test_audio_urls_appear_when_the_mp3_exists(): void
    {
        $question = Question::where('is_active', true)->whereNotNull('audio_path')->first();
        $bahia = MapRegion::where('iso_code', 'BR-BA')->first();
        $files = [public_path('audio/'.$question->audio_path), public_path('audio/curiosidades/BR-BA.mp3'), public_path('audio/mp3/0001.mp3')];
        foreach ($files as $f) {
            @mkdir(dirname($f), 0777, true);
            file_put_contents($f, 'ID3');
        }
        try {
            $this->getJson("/api/v1/regions/{$bahia->id}/info")->assertOk()->assertJsonPath('data.audioUrl', asset('audio/curiosidades/BR-BA.mp3'));
            $this->assertSame(asset('audio/'.$question->audio_path), \App\Support\Audio::url($question->audio_path));
            $this->assertSame(asset('audio/mp3/0001.mp3'), \App\Domain\AnswerFeedback::build('CORRECT', true, 'X')['audioUrl']);
            $this->assertNull(\App\Support\Audio::url('../../.env'));
        } finally {
            foreach ($files as $f) {
                @unlink($f);
            }
        }
        $this->getJson("/api/v1/regions/{$bahia->id}/info")->assertJsonPath('data.audioUrl', null);
    }
}
