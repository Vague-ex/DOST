@extends('layouts.app')
@section('content')

<div class="card">
  <h2>Screening Result</h2>
  <div class="body">
    <div style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap">
      <div style="flex:1;min-width:280px">
        <h3 style="margin:0 0 4px;font-size:17px">{{ $proposal->title }}</h3>
        <p class="small muted" style="margin:0 0 10px">
          {{ $proposal->student->name }} &middot; {{ $proposal->college }} &middot;
          adviser {{ $proposal->adviser?->name ?? 'unassigned' }} &middot;
          screened {{ $proposal->created_at->format('d M Y, H:i') }}
        </p>
        <p style="margin:0">{{ $proposal->abstract }}</p>
      </div>
      <div style="text-align:right">
        <span class="tag tag-{{ $proposal->status }}" style="font-size:13px">{{ ucfirst($proposal->status) }}</span>
        @if ($proposal->decided_at)
          <div class="small muted" style="margin-top:5px">{{ $proposal->decided_at->format('d M Y') }}</div>
        @endif
      </div>
    </div>
  </div>
</div>

{{-- The headline: whether this topic is clear, and how clear. --}}
@if ($flagged->isEmpty())
  <div class="flash success">
    <strong>No close match in the holdings.</strong>
    Nothing in the archive scored above {{ number_format($threshold * 100, 0) }}% against this topic.
    @if ($matches->isNotEmpty())
      The {{ $matches->count() }} nearest studies are listed below for context.
    @endif
  </div>
@else
  <div class="flash warn">
    <strong>{{ $flagged->count() }} completed
      {{ Str::plural('study', $flagged->count()) }} may already cover this topic.</strong>
    The closest scored {{ $flagged->first()->percent() }}. This is not a rejection &mdash; the
    adviser reads the matches and decides whether the proposal is a duplicate, a
    worthwhile replication, or a topic that needs narrowing.
  </div>
@endif

@if ($suggested)
  <div class="card">
    <h3>Advisers Who Have Supervised Work in This Area</h3>
    <div class="body small">
      @foreach ($suggested as $name => $count)
        <span class="tag" style="margin-right:6px">{{ $name }} &middot;
          {{ $count }} {{ Str::plural('study', $count) }}</span>
      @endforeach
      <p class="muted" style="margin:10px 0 0">
        Taken from the matches above, not from a separate record. If one person
        supervised several of the closest studies, they know what has already been tried.
      </p>
    </div>
  </div>
@endif

<div class="card">
  <h3>Ranked Matches
    <span class="muted" style="text-transform:none;font-weight:400">
      &mdash; TF-IDF cosine over title and abstract, flag threshold
      {{ number_format($threshold * 100, 0) }}%</span>
  </h3>
  @if ($matches->isEmpty())
    <div class="body muted">
      Nothing in the archive shares enough vocabulary with this topic to score at all.
    </div>
  @else
    <table>
      <tr>
        <th>Completed study</th>
        <th style="width:80px">Year</th>
        <th style="width:150px">Adviser</th>
        <th style="width:170px">Similarity</th>
      </tr>
      @foreach ($matches as $match)
        <tr @class(['', 'flagged' => $match->flagged])
            @style(['background:#fffaf0' => $match->flagged])>
          <td>
            <a href="{{ route('record', $match->record) }}" target="_blank">{{ $match->record->title }}</a>
            <div class="small muted">{{ $match->record->college }}</div>
          </td>
          <td>{{ $match->record->year_published }}</td>
          <td class="small">{{ $match->record->adviser }}</td>
          <td>
            {{-- The fill is a class, not a branch inside the style attribute:
                 a conditional there loses its separating semicolon and voids
                 the whole declaration, width included. --}}
            <span class="bar" style="width:92px;display:inline-block;vertical-align:middle">
              <span @class(['flag' => $match->flagged])
                    style="width:{{ round(min(100, $match->score * 100), 1) }}%"></span>
            </span>
            <strong style="margin-left:7px">{{ $match->percent() }}</strong>
            @if ($match->flagged)<span class="tag tag-pending" style="margin-left:5px">flagged</span>@endif
          </td>
        </tr>
      @endforeach
    </table>
  @endif
</div>

{{-- The adviser's decision. Written once, and the proposal then leaves the queue. --}}
@if ($canDecide)
  <div class="card">
    <h3>Adviser Decision</h3>
    <div class="body">
      <form method="post" action="{{ route('proposals.decision', $proposal) }}">@csrf
        <div class="field">
          <label>Decision</label>
          <select name="decision" required>
            <option value="approved">Approve &mdash; the student may proceed with this topic</option>
            <option value="returned">Return &mdash; narrow or revise and screen again</option>
            <option value="rejected">Reject &mdash; the ground is already covered</option>
          </select>
        </div>
        <div class="field">
          <label>Note to the student</label>
          <textarea name="note" required style="min-height:90px"
                    placeholder="What to change, or why the topic stands. This is recorded with the decision and the student sees it."></textarea>
        </div>
        <button class="btn">Record decision</button>
      </form>
    </div>
  </div>
@elseif ($proposal->isDecided())
  <div class="card">
    <h3>Decision &mdash; {{ ucfirst($proposal->status) }}</h3>
    <div class="body">
      <p style="margin:0">{{ $proposal->decision_note }}</p>
      <p class="small muted" style="margin:9px 0 0">
        {{ $proposal->adviser?->name }} &middot; {{ $proposal->decided_at?->format('d M Y, H:i') }}
      </p>
      @if ($proposal->status === 'approved' && $proposal->student_id === auth()->id())
        <a class="btn" style="margin-top:12px" href="{{ route('deposit') }}">Deposit against this proposal</a>
        <span class="small muted" style="display:block;margin-top:6px">
          At graduation, once the paper is finished and bound.
        </span>
      @endif
    </div>
  </div>
@else
  <div class="card">
    <div class="body muted">
      Awaiting the decision of {{ $proposal->adviser?->name ?? 'the adviser' }}.
    </div>
  </div>
@endif
@endsection
