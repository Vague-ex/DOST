@extends('layouts.app')
@section('content')

<div class="hero">
  <h1>Completed research, findable before it is repeated</h1>
  <p>
    Undergraduate and graduate studies of Carlos Hilado Memorial State University,
    Talisay Campus. Every description is public. Proposed topics are screened against
    the holdings before the work begins.
  </p>
  <form action="{{ route('search') }}" method="get">
    <input type="text" name="q" placeholder="Search titles, authors, abstracts or keywords"
           aria-label="Search the holdings">
    <button class="btn">Search</button>
  </form>
</div>

<div class="grid cols-4" style="margin-bottom:22px">
  <div class="stat">
    <div class="label">Holdings</div>
    <div class="value">{{ $total }}</div>
    <div class="small muted">approved holdings, all publicly described</div>
  </div>
  <div class="stat">
    <div class="label">Full documents</div>
    <div class="value">{{ $releasable }}</div>
    <div class="small muted">released on institutional sign-in</div>
  </div>
  <div class="stat">
    <div class="label">Colleges</div>
    <div class="value">{{ $colleges }}</div>
    <div class="small muted">across the Talisay campus</div>
  </div>
  <div class="stat">
    <div class="label">Topics screened</div>
    <div class="value">{{ $screened }}</div>
    <div class="small muted">checked before the research started</div>
  </div>
</div>

{{-- The front door for the feature that distinguishes this from an archive. --}}
<div class="card" style="border-left:3px solid var(--gold)">
  <h2>Before You Start Writing</h2>
  <div class="body" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
    <p style="margin:0;flex:1;min-width:280px">
      Enter a proposed title and abstract and the repository ranks every completed
      study that covers the same ground, including the ones that describe it in
      different words. Your adviser reads the matches and decides on the topic.
      Nothing is deposited at this stage &mdash; the finished paper comes later.
    </p>
    @auth
      <a class="btn" href="{{ route('proposals.create') }}">Screen a proposed topic</a>
    @else
      <a class="btn" href="{{ route('login') }}">Sign in to screen a topic</a>
    @endauth
  </div>
</div>

<div class="card">
  <h2>Recently Deposited</h2>
  <table>
    <tbody>
    @foreach ($recent as $paper)
      <tr>
        <td><a href="{{ route('record', $paper) }}">{{ $paper->title }}</a>
            <div class="muted small">{{ $paper->authors }}</div></td>
        <td class="muted small" style="width:230px">{{ $paper->college }}</td>
        <td style="width:80px">{{ $paper->year_published }}</td>
        <td style="width:110px"><span class="tag tag-{{ $paper->access_level }}">{{ $paper->access_level }}</span></td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>

<p class="muted small">
  Descriptions on this repository are readable without an account, so the work is
  discoverable from outside the university. Full documents require an institutional
  sign-in, and the author sets the tier at deposit under a written deposit licence
  &mdash; the student keeps ownership of the work.
</p>
@endsection
