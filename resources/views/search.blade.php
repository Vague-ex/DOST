@extends('layouts.app')
@section('content')
<div class="search-layout">

  <form class="card" method="get" action="{{ route('search') }}" style="position:sticky;top:18px">
    <h2>Refine Results</h2>
    <div class="body">
      <input type="hidden" name="q" value="{{ request('q') }}">
      @foreach ($facets as $name => [$label, $values])
        <div class="field">
          <label>{{ $label }}</label>
          <select name="{{ $name }}">
            <option value="">All</option>
            @foreach ($values as $value)
              <option value="{{ $value }}" @selected(request($name) == $value)>{{ $value }}</option>
            @endforeach
          </select>
        </div>
      @endforeach
      <button class="btn" style="width:100%">Apply filters</button>
      @if ($filters)
        <a class="btn btn-outline" style="width:100%;text-align:center;margin-top:7px"
           href="{{ route('search') }}">Clear all</a>
      @endif
    </div>
  </form>

  <div>
    <div class="card">
      <h2>Results</h2>
      <div class="body">
        <p class="small muted" style="margin:0">
          <strong>{{ $results->count() }}</strong> holding{{ $results->count() === 1 ? '' : 's' }}
          @if (request('q')) matching &ldquo;{{ request('q') }}&rdquo; @endif
          retrieved in {{ number_format($elapsed, 1) }} ms
          @if ($filters)
            &middot; filters:
            @foreach ($filters as $value) <span class="tag">{{ $value }}</span> @endforeach
          @endif
        </p>
      </div>
    </div>

    @forelse ($results as $paper)
      <div class="card"><div class="body" style="display:flex;gap:14px">
        <div class="doc-icon">PDF</div>
        <div style="flex:1">
          <a href="{{ route('record', $paper) }}" style="font-weight:600;font-size:15px">{{ $paper->title }}</a>
          <div class="small"><strong>Authors:</strong>
            {{ $paper->authors }}{{ $paper->co_authors ? ', ' . $paper->co_authors : '' }}</div>
          <div class="small"><strong>Adviser:</strong> {{ $paper->adviser }}</div>
          <div class="small muted" style="margin-top:5px">
            {{ $paper->year_published }} &middot; {{ $paper->subject_area }}
            &middot; {{ $paper->college }} &middot; {{ $paper->campus }} Campus
          </div>
        </div>
        <div style="text-align:right">
          <span class="tag tag-{{ $paper->access_level }}">{{ $paper->access_level }}</span>
          <div class="muted small" style="margin-top:6px">{{ $paper->views }} views</div>
        </div>
      </div></div>
    @empty
      <div class="card"><div class="body muted">No holdings match those criteria.</div></div>
    @endforelse
  </div>
</div>
@endsection
