@extends('layouts.app')
@section('content')
<h1 style="font-size:22px;margin:0 0 4px">Research Output Analytics</h1>
<p class="muted small" style="margin-top:0">
  {{ $total }} approved holdings as of {{ date('d F Y') }}.
</p>

{{-- Screening activity first: the holdings counts below describe what the
     university has produced, these describe what the repository has prevented. --}}
<div class="stats cols-4" style="margin-bottom:18px">
  <div class="stat">
    <div class="label">Topics screened</div>
    <div class="value">{{ $screening['screened'] }}</div>
    <div class="small muted">before the work began</div>
  </div>
  <div class="stat">
    <div class="label">Came back flagged</div>
    <div class="value">{{ $screening['with_flag'] }}</div>
    <div class="small muted">{{ $screening['flag_rate'] }}% of all screenings</div>
  </div>
  <div class="stat">
    <div class="label">Returned or rejected</div>
    <div class="value">{{ $screening['diverted'] }}</div>
    <div class="small muted">topics changed before a year was spent</div>
  </div>
  <div class="stat">
    <div class="label">Awaiting an adviser</div>
    <div class="value">{{ $screening['awaiting'] }}</div>
    <div class="small muted">{{ $screening['linked'] }} holdings linked to a proposal</div>
  </div>
</div>

@if ($screening['by_status']->isNotEmpty())
  <div class="card">
    <h2>Proposals by Decision</h2>
    <table>
      <tr><th>Status</th><th style="width:300px">Share</th><th style="width:110px">Proposals</th></tr>
      @php($peak = max(1, (int) $screening['by_status']->max()))
      @foreach ($screening['by_status'] as $status => $count)
        <tr>
          <td><span class="tag tag-{{ $status }}">{{ ucfirst($status) }}</span></td>
          <td><span class="bar"><span style="width:{{ round($count / $peak * 100) }}%"></span></span></td>
          <td>{{ $count }}</td>
        </tr>
      @endforeach
    </table>
  </div>
@endif

@foreach ($dimensions as $column => $label)
  @php($rows = $composed[$column])
  @php($max = max(1, (int) $rows->max('n')))
  <div class="card">
    <h2>{{ $label }}
      <a class="small" style="float:right;text-transform:none;letter-spacing:0;font-weight:400"
         href="{{ route('reports', ['export' => $column]) }}">export CSV</a></h2>
    <table>
      <tr><th>{{ $label }}</th><th style="width:300px">Share</th>
          <th style="width:90px">Holdings</th><th style="width:110px">Doc. released</th>
          <th style="width:110px">Downloads</th></tr>
      @foreach ($rows as $row)
        <tr>
          <td><a href="{{ route('search', [$column === 'year_published' ? 'year' : $column => $row->k]) }}">{{ $row->k }}</a></td>
          <td><span class="bar"><span style="width:{{ round($row->n / $max * 100) }}%"></span></span></td>
          <td>{{ $row->n }} <span class="muted small">({{ round($row->n / max(1, $total) * 100) }}%)</span></td>
          <td>{{ $row->releasable }}</td>
          <td>{{ $row->downloads }}</td>
        </tr>
      @endforeach
    </table>
  </div>
@endforeach

<div class="card">
  <h2>Deposit Volume by Quarter</h2>
  <table>
    <tr><th style="width:140px">Quarter</th><th>Deposits</th><th style="width:90px">Count</th></tr>
    @php($qm = max(1, (int) $quarters->max('n')))
    @foreach ($quarters as $row)
      <tr><td>{{ $row->k }}</td>
          <td><span class="bar"><span style="width:{{ round($row->n / $qm * 100) }}%"></span></span></td>
          <td>{{ $row->n }}</td></tr>
    @endforeach
  </table>
</div>
@endsection
