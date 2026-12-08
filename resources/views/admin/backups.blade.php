@extends('layouts.app')
@section('content')
<h1 style="font-size:22px;margin:0 0 4px">Backup and Verified Restoration</h1>
<p class="muted small" style="margin-top:0">
  The departmental filing cabinets had no backup, so the preservation risk that justified the repository persisted
  in digital form. Each dump below is fingerprinted with SHA-256 when written; restoration is
  refused unless that fingerprint still matches.
</p>

<div class="stats cols-3" style="margin-bottom:18px">
  <div class="stat"><div class="label">Backups held</div><div class="value">{{ $backups->count() }}</div></div>
  <div class="stat"><div class="label">Verified</div><div class="value">{{ $verified }}</div>
    <div class="small muted">Outcome 2 target: 100% monthly</div></div>
  <div class="stat"><div class="label">Most recent</div>
    <div class="value" style="font-size:17px">{{ $last ? $last->created_at->format('d M Y H:i') : 'none' }}</div>
    <div class="small muted">{{ $last?->status ?? 'no backup taken yet' }}</div></div>
</div>

<div class="card">
  <h2>Backup Log</h2>
  <div class="body" style="padding-bottom:6px">
    <form method="post" action="{{ route('backups.run') }}" style="display:inline">@csrf
      <button class="btn">Run backup now</button>
    </form>
    <span class="small muted" style="margin-left:10px">
      In deployment this runs on a schedule; the button stands in for the scheduler.
    </span>
  </div>
  <table>
    <tr><th>File</th><th style="width:90px">Rows</th><th style="width:95px">Size</th>
        <th style="width:200px">SHA-256</th><th style="width:150px">Status</th><th style="width:220px">Action</th></tr>
    @forelse ($backups as $backup)
      <tr>
        <td><code class="small">{{ $backup->filename }}</code>
            <div class="muted small">{{ $backup->created_at->format('d M Y H:i:s') }}</div></td>
        <td>{{ $backup->rows_captured }}</td>
        <td class="small">{{ number_format($backup->size_bytes / 1024, 1) }} KB</td>
        <td><code class="small">{{ substr($backup->sha256, 0, 24) }}&hellip;</code></td>
        <td>
          <span class="tag tag-{{ $backup->status === 'verified' ? 'approved' : ($backup->status === 'failed' ? 'withheld' : 'pending') }}">
            {{ $backup->status }}</span>
          @if ($backup->verified_at)
            <div class="muted small">{{ $backup->verified_at->format('d M H:i') }}</div>
          @endif
        </td>
        <td>
          <form method="post" action="{{ route('backups.verify', $backup) }}" style="display:inline">@csrf
            <button class="btn btn-sm btn-outline">Verify</button></form>
          <form method="post" action="{{ route('backups.restore', $backup) }}" style="display:inline"
                onsubmit="return confirm('This replaces the live archive with the contents of this dump. Continue?')">@csrf
            <button class="btn btn-sm">Restore</button></form>
          <form method="post" action="{{ route('backups.destroy', $backup) }}" style="display:inline"
                onsubmit="return confirm('Delete this backup?')">@csrf @method('DELETE')
            <button class="btn btn-sm btn-outline">Delete</button></form>
        </td>
      </tr>
    @empty
      <tr><td colspan="6" class="muted">No backups taken yet.</td></tr>
    @endforelse
  </table>
</div>

<p class="small muted">
  <strong>Demonstration sequence:</strong> run a backup, verify it, then delete a holding from the
  archive and restore from that dump &mdash; the holding returns. A dump whose SHA-256 no longer
  matches fails verification and restoration from it is refused.
</p>
@endsection
