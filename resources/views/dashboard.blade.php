@extends('layouts.app')
@section('content')
@php($u = auth()->user())
<h1 style="font-size:23px;margin:0 0 4px">Welcome, {{ $u->name }}</h1>
<p class="muted small" style="margin-top:0">
  {{ ucfirst($u->role) }} &middot; {{ $u->college }} &middot; {{ $u->campus }} Campus
</p>

@if ($pending)
  <div class="flash warn">
    <strong>{{ $pending }}</strong> submission{{ $pending === 1 ? '' : 's' }} awaiting approval.
    <a href="{{ route('publications') }}">Open the publications queue</a>.
  </div>
@endif

<div class="card">
  <h2>Most Viewed Categories</h2>
  <div class="body">
    @php($maxCat = max(1, (int) $byCategory->max('v')))
    @foreach ($byCategory as $row)
      <div style="display:flex;align-items:center;gap:12px;margin-bottom:9px">
        <span class="small" style="width:120px;text-align:right">{{ $row->category }}</span>
        <span class="bar" style="flex:1"><span style="width:{{ round($row->v / $maxCat * 100) }}%"></span></span>
        <span class="small muted" style="width:50px">{{ $row->v }}</span>
      </div>
    @endforeach
  </div>
</div>

<div class="grid cols-5" style="margin-bottom:18px">
  @foreach ([['Papers', $papers], ['Users', $users], ['Downloads', $downloads], ['Views', $views], ['Likes', $likes]] as [$label, $value])
    <div class="stat"><div class="label">{{ $label }}</div><div class="value">{{ $value }}</div></div>
  @endforeach
</div>

<div class="card">
  <h2>v2 Enhancement Indicators</h2>
  <div class="body grid cols-3">
    <div class="stat">
      <div class="label">Publicly discoverable records</div>
      <div class="value">{{ $approved }}</div>
      <div class="small muted">every approved description, {{ $withheld }} of them with the
        document withheld. Baseline under v1: 0 &mdash; an account was required to view anything</div>
    </div>
    <div class="stat">
      <div class="label">Campuses represented</div>
      <div class="value">{{ $campuses }}</div>
      <div class="small muted">v1 recorded no campus or college of origin</div>
    </div>
    <div class="stat">
      <div class="label">Last verified backup</div>
      <div class="value" style="font-size:17px">
        {{ $lastBackup ? $lastBackup->created_at->format('d M Y H:i') : 'none yet' }}</div>
      <div class="small muted">
        @if ($lastBackup) {{ $lastBackup->status }} &middot; <a href="{{ route('backups') }}">backup log</a>
        @else <a href="{{ route('backups') }}">run the first backup</a> @endif
      </div>
    </div>
  </div>
</div>

<div class="grid cols-4">
  @foreach ([['Most Downloaded', $downloaded, 'downloads'], ['Most Viewed', $viewed, 'views'], ['Most Liked', $liked, 'likes']] as [$label, $rows, $col])
    <div class="card"><h3>{{ $label }}</h3><div class="body">
      @foreach ($rows as $row)
        <div class="small" style="margin-bottom:7px">
          <a href="{{ route('record', $row) }}">{{ \Str::limit($row->title, 40) }}</a>
          <span class="muted">({{ $row->{$col} }})</span>
        </div>
      @endforeach
    </div></div>
  @endforeach
  <div class="card"><h3>Most Searched</h3><div class="body">
    @foreach ($searched as $row)
      <div class="small" style="margin-bottom:7px">
        <a href="{{ route('search', ['q' => $row->term]) }}">{{ $row->term }}</a>
        <span class="muted">({{ $row->n }})</span>
      </div>
    @endforeach
  </div></div>
</div>
@endsection
