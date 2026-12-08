@extends('layouts.app')
@section('content')
@php($u = auth()->user())

<div class="card">
  <h2>Screen a Proposed Topic</h2>
  <div class="body">
    <p class="muted" style="margin-top:0">
      Before the work begins. Enter the title and abstract you intend to pursue and the
      archive will be searched for completed studies that already cover the ground.
      Nothing is deposited here &mdash; the finished paper is uploaded at graduation,
      once the topic has been approved.
    </p>

    <form method="post" action="{{ route('proposals.store') }}">@csrf
      <div class="field">
        <label>Proposed title</label>
        <input type="text" name="title" value="{{ old('title') }}" required
               placeholder="e.g. Web-Based Inventory Management System for a Hardware Store">
      </div>

      <div class="grid cols-2">
        <div class="field">
          <label>Adviser</label>
          <select name="adviser_id" required>
            <option value="">Select an adviser</option>
            @foreach ($advisers as $adviser)
              <option value="{{ $adviser->id }}" @selected(old('adviser_id') == $adviser->id)>
                {{ $adviser->name }}@if ($adviser->college !== $u->college) &mdash; {{ $adviser->college }}@endif
              </option>
            @endforeach
          </select>
        </div>
        <div class="field">
          <label>College</label>
          <select name="college" required>
            @foreach ($colleges as $college)
              <option value="{{ $college }}" @selected((old('college') ?: $u->college) === $college)>{{ $college }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="field">
        <label>Proposed abstract</label>
        <textarea name="abstract" required
                  placeholder="What the study will investigate, where, and with whom. The more of the intended scope you describe here, the better the comparison.">{{ old('abstract') }}</textarea>
        <span class="small muted">A short paragraph is enough. Screening works on the title alone
        if it must, but the abstract is what separates two studies that share a title pattern.</span>
      </div>

      <button class="btn">Screen this topic</button>
      <a class="btn btn-outline" href="{{ route('search') }}">Browse the archive instead</a>
    </form>
  </div>
</div>

@if ($mine->isNotEmpty())
  <div class="card">
    <h3>Your Proposals</h3>
    <table>
      <tr><th>Proposed title</th><th style="width:120px">Screened</th><th style="width:110px">Status</th></tr>
      @foreach ($mine as $proposal)
        <tr>
          <td><a href="{{ route('proposals.show', $proposal) }}">{{ $proposal->title }}</a></td>
          <td class="small muted">{{ $proposal->created_at->format('d M Y') }}</td>
          <td><span class="tag tag-{{ $proposal->status }}">{{ ucfirst($proposal->status) }}</span></td>
        </tr>
      @endforeach
    </table>
  </div>
@endif
@endsection
