@extends('layouts.app')
@section('content')
@php($u = auth()->user())
<div class="card" style="max-width:620px;margin:0 auto">
  <h2>My Profile</h2>
  <div class="body">
    <div style="display:flex;gap:16px;align-items:center;margin-bottom:18px">
      <span class="avatar" style="width:60px;height:60px;font-size:24px">{{ strtoupper(substr($u->name, 0, 1)) }}</span>
      <div>
        <div style="font-size:17px;font-weight:600">{{ $u->name }}</div>
        <div class="muted small">{{ $u->email }} &middot; {{ $u->role }}
          &middot; {{ $deposits }} deposit{{ $deposits === 1 ? '' : 's' }}</div>
      </div>
    </div>
    <form method="post" action="{{ route('profile') }}">@csrf @method('PATCH')
      <div class="field"><label>Name</label>
        <input type="text" name="name" value="{{ old('name', $u->name) }}" required></div>
      <div class="field"><label>Campus</label>
        <select name="campus">
          @foreach ($campuses as $c)<option @selected($u->campus === $c)>{{ $c }}</option>@endforeach
        </select></div>
      <div class="field"><label>College</label>
        <select name="college">
          @foreach ($colleges as $c)<option @selected($u->college === $c)>{{ $c }}</option>@endforeach
        </select></div>
      <button class="btn">Save changes</button>
    </form>
  </div>
</div>
@endsection
