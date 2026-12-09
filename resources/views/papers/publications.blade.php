@extends('layouts.app')
@section('content')
<div class="card">
  <h2>{{ $ownOnly ? 'My Deposits' : 'All Publications' }}</h2>
  <div class="body" style="padding-bottom:0">
    <a class="btn" href="{{ route('deposit') }}" style="float:right;margin-top:-6px">Submit a paper</a>
    <p class="small muted">
      Pending submissions are checked against existing holdings; a flagged title is
      shown with its closest match before approval. A reviewer approves a paper,
      returns it to be corrected, or rejects it, with a reason the depositor reads.
    </p>
  </div>
  <table>
    <tr>
      <th>Title</th><th style="width:170px">Origin</th><th style="width:100px">Access</th>
      <th style="width:110px">Remarks</th><th style="width:270px">Action</th>
    </tr>
    @foreach ($papers as $paper)
      <tr>
        <td>
          <a href="{{ route('record', $paper) }}"><strong>{{ $paper->title }}</strong></a>
          <div class="small muted"><strong>Authors:</strong> {{ $paper->authors }}
            &middot; <strong>Adviser:</strong> {{ $paper->adviser }}</div>
          @if ($paper->decision_note)
            <div class="flash {{ $paper->status === 'rejected' ? 'error' : 'warn' }} small"
                 style="margin:7px 0 0;padding:6px 10px">
              <strong>{{ ucfirst($paper->status) }}:</strong> {{ $paper->decision_note }}
              @if ($paper->status === 'returned' && $ownOnly)
                <a href="{{ route('deposit') }}">Correct it and deposit again.</a>
              @endif
            </div>
          @endif
          @if ($hit = $duplicates[$paper->id] ?? null)
            <div class="flash warn small" style="margin:7px 0 0;padding:6px 10px">
              Possible duplicate of <a href="{{ route('record', $hit->id) }}">{{ $hit->title }}</a>
              ({{ $hit->similarity }}% similar, {{ $hit->campus }} Campus, {{ $hit->year_published }})
            </div>
          @endif
        </td>
        <td class="small">{{ $paper->campus }} Campus<br><span class="muted">{{ $paper->subject_area }}</span></td>
        <td><span class="tag tag-{{ $paper->access_level }}">{{ $paper->access_level }}</span></td>
        <td>
          <span class="tag tag-{{ $paper->status }}">{{ $paper->status === 'pending' ? 'for approval' : $paper->status }}</span>
          @if ($paper->decided_at)
            <div class="muted small" style="margin-top:4px">{{ $paper->decided_at->format('d M Y') }}</div>
          @endif
        </td>
        <td>
          @if ($paper->status === 'pending' && auth()->user()->isStaff())
            {{-- Read before deciding: the reviewer should not have to go
                 looking for the file they are being asked to pass. --}}
            <a class="btn btn-sm btn-outline" href="{{ route('record', $paper) }}#document">Read</a>
            {{-- Approve, return to be corrected, or reject. A verdict other
                 than approval carries a reason the depositor reads. --}}
            <details class="reveal" style="margin-top:6px">
              <summary class="btn btn-sm">
                <span class="when-closed">Decide</span><span class="when-open">Cancel</span>
              </summary>
              <form method="post" action="{{ route('papers.decide', $paper) }}">@csrf
                <select name="decision" required style="margin-bottom:6px;width:100%">
                  <option value="approved">Approve &mdash; publish it to the archive</option>
                  <option value="returned">Return &mdash; the student corrects it and deposits again</option>
                  <option value="rejected">Reject &mdash; it does not enter the archive</option>
                </select>
                <textarea name="note" rows="3" maxlength="500"
                          placeholder="Why, in the student's words. Required unless you are approving."
                          style="margin-bottom:6px;width:100%;min-height:70px"></textarea>
                <button class="btn btn-sm">Record the decision</button>
              </form>
            </details>
          @endif
          @if (auth()->user()->isAdmin())
            <form method="post" action="{{ route('papers.destroy', $paper) }}" style="display:inline"
                  onsubmit="return confirm('Remove this holding permanently?')">@csrf @method('DELETE')
              <button class="btn btn-sm btn-danger">Remove</button>
            </form>
          @endif
        </td>
      </tr>
    @endforeach
  </table>
</div>
@endsection
