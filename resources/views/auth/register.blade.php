@extends('layouts.app')
@section('content')
<div style="max-width:430px;margin:30px auto">
  <div class="card">
    <h2>Create an account</h2>
    <div class="body">
      <form method="post" action="{{ route('register') }}">@csrf
        <div class="field"><label>Full name</label>
          <input type="text" name="name" value="{{ old('name') }}" required></div>
        <div class="field"><label>Institutional email</label>
          <input type="email" name="email" value="{{ old('email') }}" required></div>
        <div class="field"><label>Password</label>
          <input type="password" name="password" required></div>
        <div class="field"><label>Confirm password</label>
          <input type="password" name="password_confirmation" required></div>
        <div class="field"><label>Campus</label>
          <select name="campus">
            @foreach ($campuses as $c)<option @selected(old('campus') === $c)>{{ $c }}</option>@endforeach
          </select></div>
        <div class="field"><label>College</label>
          <select name="college">
            @foreach ($colleges as $c)<option @selected(old('college') === $c)>{{ $c }}</option>@endforeach
          </select></div>
        <button class="btn" style="width:100%">Register</button>
      </form>
    </div>
  </div>
</div>
@endsection
