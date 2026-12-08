@extends('layouts.app')
@section('content')

<div class="card">
  <h2>Proposals Awaiting Decision</h2>
  @if ($pending->isEmpty())
    <div class="body muted">Nothing is waiting on you.</div>
  @else
    <table>
      <tr>
        <th>Proposed title</th>
        <th style="width:160px">Student</th>
        <th style="width:150px">Screening</th>
        <th style="width:110px">Waiting</th>
        <th style="width:90px"></th>
      </tr>
      @foreach ($pending as $proposal)
        <tr>
          <td>
            <a href="{{ route('proposals.show', $proposal) }}">{{ $proposal->title }}</a>
            <div class="small muted">{{ $proposal->college }}</div>
          </td>
          <td class="small">{{ $proposal->student->name }}</td>
          <td>
            @if ($proposal->flagged_count)
              <span class="tag tag-pending">{{ $proposal->flagged_count }}
                flagged {{ Str::plural('match', $proposal->flagged_count) }}</span>
            @else
              <span class="tag tag-approved">clear</span>
            @endif
          </td>
          <td class="small muted">{{ $proposal->created_at->diffForHumans(null, true) }}</td>
          <td><a class="btn btn-sm" href="{{ route('proposals.show', $proposal) }}">Review</a></td>
        </tr>
      @endforeach
    </table>
  @endif
</div>

@if ($decided->isNotEmpty())
  <div class="card">
    <h3>Recently Decided</h3>
    <table>
      <tr><th>Proposed title</th><th style="width:160px">Student</th>
          <th style="width:110px">Decision</th><th style="width:120px">Decided</th></tr>
      @foreach ($decided as $proposal)
        <tr>
          <td><a href="{{ route('proposals.show', $proposal) }}">{{ $proposal->title }}</a></td>
          <td class="small">{{ $proposal->student->name }}</td>
          <td><span class="tag tag-{{ $proposal->status }}">{{ ucfirst($proposal->status) }}</span></td>
          <td class="small muted">{{ $proposal->decided_at?->format('d M Y') }}</td>
        </tr>
      @endforeach
    </table>
  </div>
@endif
@endsection
