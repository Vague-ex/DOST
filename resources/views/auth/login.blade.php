@extends('layouts.app')
@section('content')
<div style="max-width:380px;margin:40px auto">
  <div class="card">
    <h2>Sign in</h2>
    <div class="body">
      <form method="post" action="{{ route('login') }}">@csrf
        <div class="field"><label>Email</label>
          <input type="email" name="email" value="{{ old('email') }}" required autofocus></div>
        <div class="field"><label>Password</label>
          <input type="password" name="password" required></div>
        <label class="small" style="font-weight:400;display:block;margin-bottom:12px">
          <input type="checkbox" name="remember" style="width:auto"> Keep me signed in
        </label>
        <button class="btn" style="width:100%">Login</button>
      </form>
      <p class="small muted" style="margin-bottom:0">
        Demonstration accounts, password <code>password</code>:<br>
        <strong>student@chmsu.edu.ph</strong> &mdash; propose and screen a topic, deposit<br>
        <strong>adviser@chmsu.edu.ph</strong> &mdash; adviser, decides on proposals<br>
        <strong>librarian@chmsu.edu.ph</strong> &mdash; research output analytics<br>
        <strong>admin@chmsu.edu.ph</strong> &mdash; everything, plus backup and logs
      </p>
    </div>
  </div>
  <p class="small muted" style="text-align:center">No account? <a href="{{ route('register') }}">Register</a></p>
</div>
@endsection
