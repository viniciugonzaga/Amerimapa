<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PlayerPreference;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\TokenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function __construct(private readonly TokenService $tokens) {}

    /** "/" leva cada perfil para a sua tela inicial. */
    public function home(Request $request)
    {
        $user = $request->user();
        if ($user) {
            return redirect()->route($user->isStaff() ? 'teacher.dashboard' : 'student.home');
        }
        if ($request->session()->has('guest_id')) {
            return redirect()->route('activities');
        }

        return redirect()->route('login');
    }

    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'role' => ['nullable', Rule::in(['student', 'teacher'])],
        ], [], ['email' => 'e-mail', 'password' => 'senha']);

        if (! Auth::attempt(['email' => mb_strtolower(trim($data['email'])), 'password' => $data['password']], $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'E-mail ou senha inválidos.'])->onlyInput('email', 'role');
        }

        $user = $request->user();
        $role = $data['role'] ?? null;
        if (($role === 'teacher' && ! $user->isStaff()) || ($role === 'student' && $user->isStaff())) {
            Auth::logout();

            return back()->withErrors(['email' => $role === 'teacher'
                ? 'Esta conta é de aluno. Selecione "Aluno" para entrar.'
                : 'Esta conta é de professor. Selecione "Professor" para entrar.'])->onlyInput('email', 'role');
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $request->session()->forget('guest_id');
        $request->session()->put('api_token', $this->tokens->issueForPlayer($user));

        return redirect()->intended(route($user->isStaff() ? 'teacher.dashboard' : 'student.home'));
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    /**
     * Cadastro de aluno ou de professor.
     * Professor: precisa do código da escola (TEACHER_SIGNUP_CODE no .env).
     * Aluno: pode informar o código da turma que o professor passou.
     */
    public function register(Request $request)
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['student', 'teacher'])],
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255|unique:players,email',
            'password' => 'required|string|min:8|max:72|confirmed',
            'teacher_code' => 'required_if:role,teacher|nullable|string|max:60',
            'class_code' => 'nullable|string|max:8',
        ], ['teacher_code.required_if' => 'Informe o código de professor fornecido pela escola.'],
            ['name' => 'nome', 'email' => 'e-mail', 'password' => 'senha', 'teacher_code' => 'código de professor', 'class_code' => 'código da turma']);

        $isTeacher = $data['role'] === 'teacher';
        if ($isTeacher && ! hash_equals((string) config('amerimapa.teacher_signup_code'), (string) $data['teacher_code'])) {
            return back()->withErrors(['teacher_code' => 'Código de professor inválido. Peça o código à coordenação da escola.'])->withInput($request->except('password', 'password_confirmation'));
        }
        $class = null;
        if (! $isTeacher && ! empty($data['class_code'])) {
            $class = SchoolClass::findByCode($data['class_code']);
            if (! $class) {
                return back()->withErrors(['class_code' => 'Código de turma não encontrado. Confira com o seu professor.'])->withInput($request->except('password', 'password_confirmation'));
            }
        }

        $name = trim($data['name']);
        $user = User::query()->create([
            'name' => $name,
            'nickname' => $isTeacher ? 'Prof. '.Str::before($name, ' ') : Str::before($name, ' '),
            'email' => mb_strtolower(trim($data['email'])),
            'password_hash' => $data['password'],
            'role' => $isTeacher ? User::TEACHER : User::STUDENT,
            'avatar' => User::randomAvatar($isTeacher),
            'school_class_id' => $class?->id,
        ]);
        PlayerPreference::query()->create(['player_id' => $user->id] + PlayerPreference::DEFAULTS);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('guest_id');
        $request->session()->put('api_token', $this->tokens->issueForPlayer($user));

        return redirect()->route($isTeacher ? 'teacher.dashboard' : 'student.home')->with('status', $isTeacher
            ? 'Conta de professor criada! Comece criando a sua primeira turma.'
            : 'Conta criada! Bem-vindo(a) ao AmeriMapa.'.($class ? " Você entrou na {$class->name}." : ''));
    }

    /** RN01: jogar sem cadastro (progresso não é salvo). */
    public function guest(Request $request)
    {
        if ($request->user()) {
            return redirect()->route('home');
        }
        [$token, $guestId] = $this->tokens->issueForGuest();
        $request->session()->put('guest_id', $guestId);
        $request->session()->put('api_token', $token);

        return redirect()->route('activities');
    }

    public function forgot()
    {
        return view('auth.forgot');
    }

    /**
     * Sem e-mail configurado na escola: o pedido aparece nas notificações
     * do professor da turma, que define a nova senha em Turmas e alunos.
     */
    public function requestReset(Request $request)
    {
        $data = $request->validate(['email' => 'required|email'], [], ['email' => 'e-mail']);
        $email = mb_strtolower(trim($data['email']));
        if (User::query()->where('email', $email)->exists()) {
            \Illuminate\Support\Facades\DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                ['token' => hash('sha256', Str::random(40)), 'created_at' => now()],
            );
        }

        // Mesma resposta exista ou não o e-mail (não revela contas).
        return back()->with('status', 'Pedido enviado! Seu professor ou professora vai criar uma nova senha para você.');
    }

    public function logout(Request $request)
    {
        $this->tokens->revoke($request->session()->get('api_token'));
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
