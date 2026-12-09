@extends('layouts.app')

@push('head')
<link rel="canonical" href="{{ $url }}">
@foreach ($dc as $name => $content)
<meta name="{{ $name }}" content="{{ \Str::limit($content, 500, '') }}">
@endforeach
<meta name="citation_title" content="{{ $paper->title }}">
<meta name="citation_author" content="{{ $paper->authors }}">
<meta name="citation_publication_date" content="{{ $paper->year_published }}">
<script type="application/ld+json">{!! $jsonLd !!}</script>
@endpush

@section('content')
<div class="card">
  <div class="body">
    @unless ($paper->status === 'approved')
      <div class="flash warn" style="margin:0 0 12px">
        This submission is awaiting approval. It is not in the public archive yet, and
        only its depositor and the staff who review it can open this page.
      </div>
    @endunless
    <span class="tag tag-{{ $paper->access_level }}">{{ $paper->access_level }} record</span>
    <span class="tag">{{ $paper->subject_area }}</span>
    <h1 style="font-size:22px;margin:11px 0 6px">{{ $paper->title }}</h1>
    <p class="small" style="margin:0">
      <strong>Authors:</strong> {{ $paper->authors }}{{ $paper->co_authors ? ', ' . $paper->co_authors : '' }}<br>
      <strong>Adviser:</strong> {{ $paper->adviser }}<br>
      <strong>Origin:</strong> {{ $paper->college }}, {{ $paper->campus }} Campus<br>
      <strong>Year published:</strong> {{ $paper->year_published }}
      @if ($paper->agency) &middot; <strong>Agency:</strong> {{ $paper->agency }} @endif
      @if ($paper->keywords)<br><strong>Keywords:</strong> {{ $paper->keywords }}@endif
    </p>
    {{-- A holding catalogued from the shelf list has no abstract: the heading
         is dropped rather than left standing over nothing. --}}
    @if ($paper->abstract)
      <h3 style="font-size:14px;margin:18px 0 4px">Abstract</h3>
      <p style="margin:0">{!! nl2br(e($paper->abstract)) !!}</p>
    @endif
  </div>
</div>

<div class="card">
  <h2>Full Document</h2>
  <div class="body">
    @if ($paper->isWithheld())
      <div class="flash warn" style="margin:0 0 12px">
        The full document is withheld at the author&rsquo;s or adviser&rsquo;s instruction.
        The description above remains publicly available.
      </div>
      <p class="small" style="margin:0">
        <strong>To request a copy</strong>, write to the adviser, <strong>{{ $paper->adviser }}</strong>,
        through the {{ $paper->college }}, Carlos Hilado Memorial State University &ndash; {{ $paper->campus }} Campus.
        A withheld document is released by the author or adviser directly, not through this archive.
      </p>
      {{-- The button records the ask; it sends no mail. The page says so. --}}
      @auth
        @if (auth()->user()->isAdmin())
          {{-- The custodian releases it below rather than asking for it. --}}
        @elseif ($requested)
          <p class="small muted" style="margin:12px 0 0">
            You asked for a copy on {{ $requested->created_at->format('d M Y') }}.
            The request is in the research office&rsquo;s log.
          </p>
        @else
          <form method="post" action="{{ route('request-copy', $paper) }}" style="margin-top:12px">
            @csrf
            <button class="btn">Request a copy</button>
          </form>
          <p class="small muted" style="margin:8px 0 0">
            This records your name against the study in the research office&rsquo;s log.
            No message is sent from here.
          </p>
        @endif
      @else
        <a class="btn" style="margin-top:12px" href="{{ route('login') }}">Sign in to request a copy</a>
      @endauth
      @auth
        @if (auth()->user()->isAdmin())
          <p class="small muted" style="margin:12px 0 0">
            As custodian of the archive you may release it. The release is written to the system log.</p>
          <a class="btn" href="{{ route('download', $paper) }}">Release full document (PDF)</a>
        @endif
      @endauth
    @elseguest
      <div class="flash warn" style="margin:0 0 12px">
        The description above is public and indexable. The full document is released
        to authenticated institutional users only.
      </div>
      <a class="btn" href="{{ route('login') }}">Sign in to download</a>
    @else
      <p class="small muted" style="margin-top:0">Released to {{ auth()->user()->name }} as an
        authenticated institutional user. The release is written to the system log.</p>
      <a class="btn" href="{{ route('download', $paper) }}">Download full document (PDF)</a>
    @endif
    <p class="small muted" style="margin-bottom:0">
      {{ $paper->views }} views &middot; {{ $paper->downloads }} downloads &middot;
      deposited {{ $paper->created_at->format('d M Y') }}
    </p>
  </div>
</div>

@if ($preview)
<div class="card" id="document">
  <h2>{{ $preview === 'document' ? 'The Deposited Document' : 'Preview' }}</h2>
  <div class="body">
    <p class="small muted" style="margin-top:0">
      @if ($preview === 'document')
        The file as the depositor uploaded it. Read it here before deciding on the submission.
      @else
        Title page and Chapter 1, readable without an account. The remaining chapters
        are in the full document above.
      @endif
    </p>
    {{-- The viewer is a few hundred kilobytes of browser PDF machinery, so it
         loads when the reader asks for it, not on every record page. --}}
    <details class="reveal">
      <summary class="btn">
        <span class="when-closed">{{ $preview === 'document' ? 'Read the document' : 'Preview the first five pages' }}</span>
        <span class="when-open">Hide the {{ $preview === 'document' ? 'document' : 'preview' }}</span>
      </summary>
      <iframe src="{{ route('preview', $paper) }}#view=FitH" loading="lazy"
              title="First five pages of {{ $paper->title }}"
              style="width:100%;height:560px;border:1px solid var(--line);border-radius:var(--radius-sm)"></iframe>
      <p class="small muted" style="margin-bottom:0">
        <a href="{{ route('preview', $paper) }}" target="_blank" rel="noopener">Open it in a new tab</a>
        if it does not display here.
      </p>
    </details>
  </div>
</div>
@endif

{{-- The Dublin Core tags are written into the head of every approved record
     whether or not this is open: the toggle only shows a reader what a
     crawler already reads. --}}
<details class="reveal" style="margin-bottom:18px">
  <summary class="small" style="color:var(--green-ink);font-weight:600">
    <span class="when-closed">Show the search engine tags</span>
    <span class="when-open">Hide the search engine tags</span>
  </summary>
  <div class="panel">
    <p class="small muted" style="margin-top:0">
      These sit in the hidden part of the page on every approved record. They are how a
      search engine reads what this study is, without a person having to open it.
    </p>
    <table>
      @foreach ($dc as $name => $content)
        <tr><td style="width:170px;padding-left:0"><code>{{ $name }}</code></td>
            <td class="small">{{ \Str::limit($content, 150) }}</td></tr>
      @endforeach
    </table>
  </div>
</details>
@endsection
