<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PlayerPreference;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/** Meu perfil e acessibilidade (aluno e professor). */
class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user()->load('schoolClass');

        return view('student.profile', [
            'user' => $user,
            'layout' => $user->isStaff() ? 'layouts.teacher' : 'layouts.student',
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'nickname' => 'nullable|string|max:60',
            'email' => ['required', 'email', 'max:255', Rule::unique('players', 'email')->ignore($user->id)],
            'avatar' => ['required', Rule::in(User::AVATARS)],
        ], [], ['name' => 'nome', 'nickname' => 'apelido', 'email' => 'e-mail']);
        $data['email'] = mb_strtolower(trim($data['email']));
        $user->update($data);

        return back()->with('status', 'Alterações salvas!');
    }

    public function preferences(Request $request)
    {
        $prefs = PlayerPreference::query()->firstOrNew(['player_id' => $request->user()->id]);
        $prefs->fill([
            'large_font' => $request->boolean('large_font'),
            'high_contrast' => $request->boolean('high_contrast'),
            'audio_instructions' => $request->boolean('audio_instructions'),
            'reduced_motion' => $request->boolean('reduced_motion'),
        ])->save();
        $request->user()->setRelation('preferences', $prefs);

        if ($request->expectsJson()) {
            return response()->json(['data' => $prefs->toApi()]);
        }

        return back()->with('status', 'Preferências de acessibilidade salvas!');
    }

    /** Aluno entra em uma turma com o código que o professor passou. */
    public function joinClass(Request $request)
    {
        $data = $request->validate(['class_code' => 'required|string|max:8'], [], ['class_code' => 'código da turma']);
        $user = $request->user();
        abort_unless($user->isStudent(), 403);
        $class = \App\Models\SchoolClass::findByCode($data['class_code']);
        if (! $class) {
            return back()->withErrors(['class_code' => 'Código de turma não encontrado. Confira com o seu professor.']);
        }
        $user->update(['school_class_id' => $class->id]);

        return back()->with('status', "Pronto! Agora você faz parte da {$class->name}.");
    }

    /** Excluir a própria conta (pede a senha). */
    public function destroy(Request $request)
    {
        $request->validate(['password_confirm' => 'required|string'], [], ['password_confirm' => 'senha']);
        $user = $request->user();
        if (! Hash::check($request->input('password_confirm'), $user->password_hash)) {
            return back()->withErrors(['password_confirm' => 'Senha incorreta. A conta não foi excluída.']);
        }
        if ($user->role === User::ADMIN && User::query()->where('role', User::ADMIN)->count() === 1) {
            return back()->withErrors(['password_confirm' => 'Você é o único administrador; a conta não pode ser excluída.']);
        }
        app(\App\Services\TokenService::class)->revoke($request->session()->get('api_token'));
        \Illuminate\Support\Facades\Auth::logout();
        $user->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Sua conta foi excluída.');
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|max:72|confirmed',
        ], [], ['current_password' => 'senha atual', 'password' => 'nova senha']);
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password_hash)) {
            return back()->withErrors(['current_password' => 'A senha atual não confere.']);
        }
        $user->update(['password_hash' => $data['password']]);

        return back()->with('status', 'Senha alterada!');
    }
}
