@extends('layouts.guest')
@section('title', 'Criar conta')

@php($role = old('role', request('perfil') === 'professor' ? 'teacher' : 'student'))
@section('content')
<div class="container landing" style="max-width:620px">
  <div class="card taped" style="padding:30px">
    <h1>Criar <span class="scribble">conta</span></h1>
    <p class="muted bold">Escolha o seu perfil. Cada um tem telas e acessos diferentes.</p>
    @if ($errors->any())<div class="alert error"><x-icon name="x" /> {{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('register') }}" class="stack" data-register>
      @csrf
      <div class="role-tabs">
        <label><input type="radio" name="role" value="student" @checked($role === 'student')><div><b><x-icon name="user" /> Sou aluno</b><small>Jogo, acumulo pontos e ganho conquistas.</small></div></label>
        <label><input type="radio" name="role" value="teacher" @checked($role === 'teacher')><div><b><x-icon name="book" /> Sou professor</b><small>Crio turmas e atividades e acompanho os resultados.</small></div></label>
      </div>

      <label class="field"><span>Nome completo</span><input class="input" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></label>
      <label class="field"><span>E-mail</span><input class="input" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></label>
      <div class="form-grid">
        <label class="field"><span>Senha (mín. 8 caracteres)</span><input class="input" type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <label class="field"><span>Confirme a senha</span><input class="input" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
      </div>

      <label class="field" data-only="student"><span>Código da turma <small class="muted">(opcional — o professor passa para você)</small></span>
        <input class="input" name="class_code" value="{{ old('class_code') }}" maxlength="8" placeholder="Ex.: K7PX2Q" style="text-transform:uppercase;letter-spacing:.15em"></label>
      <label class="field" data-only="teacher"><span>Código de professor <small class="muted">(fornecido pela coordenação da escola)</small></span>
        <input class="input" name="teacher_code" value="{{ old('teacher_code') }}" maxlength="60" autocomplete="off"></label>

      <button class="btn btn-green btn-block btn-lg" type="submit">Criar conta <x-icon name="arrow-right" /></button>
    </form>
    <p class="center small" style="margin-top:14px">Já tem conta? <a href="{{ route('login') }}" class="bold">Entrar</a></p>
  </div>
</div>
@endsection
