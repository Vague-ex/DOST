<?php echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"; ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($papers as $paper)
  <url>
    <loc>{{ route('record', $paper) }}</loc>
    <lastmod>{{ $paper->created_at->format('Y-m-d') }}</lastmod>
  </url>
@endforeach
</urlset>
