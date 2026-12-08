<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title ?? 'Research Repository' }} &middot; CHMSU Talisay</title>
<link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
@stack('head')
</head>
<body>
@php($u = auth()->user())

{{-- The utility strip the public site carries above its masthead. --}}
<div class="topbar">
  <span class="where">Carlos Hilado Memorial State University &middot; Talisay Campus</span>
  <a href="{{ route('search') }}">Browse Holdings</a>
  <a href="{{ route('sitemap') }}">Open Metadata</a>
  @guest
    <a href="{{ route('login') }}">Sign in</a>
  @endguest
</div>

<header class="masthead">
  <a href="{{ route('home') }}" class="seal" aria-hidden="true">CHMSU</a>
  <a href="{{ route('home') }}" class="wordmark" style="text-decoration:none">
    <span class="name">Carlos Hilado Memorial State University</span>
    <span class="tagline">Empowering GREAT leaders for a just and sustainable world</span>
    <span class="system">Institutional Research Repository &middot; Talisay Campus</span>
  </a>
  <form action="{{ route('search') }}" method="get" role="search">
    <input type="text" name="q" value="{{ request('q') }}" placeholder="Search titles, authors, abstracts"
           aria-label="Search the holdings">
    <button class="btn">Search</button>
  </form>
</header>

<div class="band" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>

@php($at = fn (string $name) => request()->routeIs($name) ? ' on' : '')
<nav class="nav">
  <a class="navlink{{ $at('home') }}" href="{{ route('home') }}">Home</a>
  <a class="navlink{{ $at('search') }}" href="{{ route('search') }}">Holdings</a>
  @auth
    {{-- Screening is the first thing a student does, a semester or two before
         anything is deposited, so it sits ahead of Deposit in the order. --}}
    <a class="navlink{{ $at('proposals.*') }}" href="{{ route('proposals.create') }}">Screen a Topic</a>
    @if ($u->isAdviser() || $u->hasRole('admin', 'librarian'))
      <a class="navlink{{ $at('adviser.queue') }}" href="{{ route('adviser.queue') }}">Adviser Queue</a>
    @endif
    <a class="navlink{{ $at('deposit') }}" href="{{ route('deposit') }}">Deposit</a>
    @if ($u->hasRole('admin', 'librarian'))
      <a class="navlink{{ $at('analytics') }}{{ $at('reports') }}" href="{{ route('analytics') }}">Analytics</a>
    @endif
    @if ($u->isStaff())
      <a class="navlink{{ $at('dashboard') }}" href="{{ route('dashboard') }}">Dashboard</a>
    @endif
  @endauth

  <div class="right">
    @guest
      <a href="{{ route('login') }}">Login</a>
      <a class="btn btn-sm" href="{{ route('register') }}">Register</a>
    @else
      <details class="menu">
        <summary>
          <span class="avatar">{{ strtoupper(substr($u->name, 0, 1)) }}</span>
          <span class="small">{{ Str::limit($u->name, 22) }} &#9662;</span>
        </summary>
        <div class="drop">
          <div class="head">{{ ucfirst($u->role) }} &middot; {{ $u->campus }}</div>
          <a href="{{ route('profile') }}">My Profile</a>
          <a href="{{ route('publications') }}">My Submissions</a>
          <a href="{{ route('proposals.create') }}">My Proposals</a>
          @if ($u->hasRole('admin', 'librarian'))
            <hr>
            <div class="head">Research office</div>
            <a href="{{ route('analytics') }}">Research Output Analytics</a>
          @endif
          @if ($u->isAdmin())
            <a href="{{ route('backups') }}">Backup &amp; Restoration</a>
            <a href="{{ route('logs') }}">System Logs</a>
          @endif
          <hr>
          <form method="post" action="{{ route('logout') }}">@csrf
            <button type="submit" style="all:unset;display:block;padding:8px 16px;width:100%;cursor:pointer">Logout</button>
          </form>
        </div>
      </details>
    @endguest
  </div>
</nav>

<main class="wrap{{ !empty($wide) ? ' wrap-wide' : '' }}">
@foreach (['success' => 'success', 'error' => 'error', 'warn' => 'warn'] as $key => $class)
  @if (session($key))
    <div class="flash {{ $class }}">{!! session($key) !!}</div>
  @endif
@endforeach
@if ($errors->any())
  <div class="flash error">{{ $errors->first() }}</div>
@endif

{{ $slot ?? '' }}
@yield('content')
</main>

<footer>
  <span>&copy; {{ date('Y') }} Carlos Hilado Memorial State University &ndash; Talisay Campus.</span>
  <span>Institutional Research Repository &middot; descriptions open, documents tiered</span>
</footer>
</body>
</html>
