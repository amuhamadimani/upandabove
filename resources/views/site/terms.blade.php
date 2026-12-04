@extends('layouts.site')

@section('main')
  <main id="main" class="pt-16 md:pt-[72px]">
    <article class="legal">
      <a href="{{ $base }}index.html" class="detail-back link-draw"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="square" aria-hidden="true"><path d="M20 6v6H5M9 8l-4 4 4 4"/></svg> Back</a>
      <h1 class="detail-title">Terms and conditions</h1>
      <p class="legal-note">Sample text. The final wording will replace it.</p>

      <h2>Using this website</h2>
      <p>You are welcome to read this website and share links to it. Please do not try to disrupt it or reach parts of it that are not public.</p>

      <h2>Our work and content</h2>
      <p>The text, pictures, videos and logos here belong to Up+Above or to their owners. Please ask before you reuse them.</p>

      <h2>Links to other websites</h2>
      <p>Some links lead to websites that we do not run. We are not responsible for what they contain.</p>

      <h2>Information on this website</h2>
      <p>We try to keep everything correct and current, but details can change without notice.</p>

      <h2>Changes to these terms</h2>
      <p>We may update these terms. The version on this page is the one in use.</p>

      <h2>Contact</h2>
      <p>Questions? Write to <a href="mailto:marketing.communications@upandabove.id">marketing.communications@upandabove.id</a>.</p>
    </article>
  </main>
@endsection
