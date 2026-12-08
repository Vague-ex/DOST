@extends('layouts.app')
@section('content')
<div class="card" style="max-width:520px;margin:40px auto"><div class="body">
  <h1 style="font-size:19px;margin:0 0 8px">That page is not open to your account</h1>
  <p class="muted small">
    You are signed in as {{ auth()->user()->name }}, a {{ auth()->user()->role }}.
    This page is for {{ implode(' and ', $roles) }} accounts.
  </p>
  <a class="btn" href="{{ auth()->user()->isStaff() ? route('dashboard') : route('home') }}">
    {{ auth()->user()->isStaff() ? 'Go to the dashboard' : 'Go to the archive home' }}</a>
  <a class="btn btn-outline" href="{{ route('search') }}">Search the archive</a>
</div></div>
@endsection
