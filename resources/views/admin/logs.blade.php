@extends('layouts.app')
@section('content')
<div class="card">
  <h2>System Logs</h2>
  <table>
    <tr><th style="width:60px">No.</th><th style="width:90px">User ID</th>
        <th style="width:200px">Name</th><th>Action</th><th style="width:180px">Date and Time</th></tr>
    @foreach ($logs as $i => $log)
      <tr>
        <td>{{ $i + 1 }}</td>
        <td>{{ $log->user_id ?? '—' }}</td>
        <td>{{ $log->name }}</td>
        <td>{{ $log->action }}</td>
        <td class="small muted">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
      </tr>
    @endforeach
  </table>
</div>
@endsection
