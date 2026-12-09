@extends('layouts.app')
@section('content')
<div class="card">
  <h2>{{ $ownOnly ? 'My Deposits' : 'All Publications' }}</h2>
  <div class="body" style="padding-bottom:0">
    <a class="btn" href="{{ route('deposit') }}" style="float:right;margin-top:-6px">Submit a paper</a>
    <p class="small muted">
      Pending submissions are checked against existing holdings; a flagged title is
      shown with its closest match before approval.
    </p>
  </div>
  <table>
    <tr>
      <th>Title</th><th style="width:210px">Origin</th><th style="width:110px">Access</th>
      <th style="width:120px">Remarks</th><th style="width:170px">Action</th>
    </tr>
    @foreach ($papers as $paper)
      <tr>
        <td>
          <a href="{{ route('record', $paper) }}"><strong>{{ $paper->title }}</strong></a>
          <div class="small muted"><strong>Authors:</strong> {{ $paper->authors }}
            &middot; <strong>Adviser:</strong> {{ $paper->adviser }}</div>
          @if ($hit = $duplicates[$paper->id] ?? null)
            <div class="flash warn small" style="margin:7px 0 0;padding:6px 10px">
              Possible duplicate of <a href="{{ route('record', $hit->id) }}">{{ $hit->title }}</a>
              ({{ $hit->similarity }}% similar, {{ $hit->campus }} Campus, {{ $hit->year_published }})
            </div>
          @endif
        </td>
        <td class="small">{{ $paper->campus }} Campus<br><span class="muted">{{ $paper->subject_area }}</span></td>
        <td><span class="tag tag-{{ $paper->access_level }}">{{ $paper->access_level }}</span></td>
        <td><span class="tag tag-{{ $paper->status }}">{{ $paper->status === 'approved' ? 'approved' : 'for approval' }}</span></td>
        <td>
          @if ($paper->status === 'pending' && auth()->user()->isStaff())
            {{-- Read before approving: the reviewer should not have to go
                 looking for the file they are being asked to pass. --}}
            <a class="btn btn-sm btn-outline" href="{{ route('record', $paper) }}#document">Read</a>
            <form method="post" action="{{ route('papers.approve', $paper) }}" style="display:inline">@csrf
              <button class="btn btn-sm">Approve</button>
            </form>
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
