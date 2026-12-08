@extends('layouts.app')
@section('content')
{{-- Set as the Student Information System sets its own sign-in: the seal and
     wordmark above a single centred card, headline inside rather than in a bar. --}}
<div class="auth">
  <div class="card">
    <div class="body" style="padding:28px">
      <h1 style="text-align:center;font-size:25px;margin:0 0 3px">Welcome back</h1>
      <p class="small muted" style="text-align:center;margin:0 0 20px">
        Institutional Research Repository &middot; Talisay Campus
      </p>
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
      <p class="small muted" style="margin:18px 0 0;padding-top:16px;border-top:1px solid var(--line)">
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
