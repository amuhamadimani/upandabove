@extends('layouts.site')

@section('main')
  <main id="main" class="pt-16 md:pt-[72px]">
    <article class="legal">
      <a href="{{ $base }}index.html" class="detail-back link-draw"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="square" aria-hidden="true"><path d="M20 6v6H5M9 8l-4 4 4 4"/></svg> Back</a>
      <h1 class="detail-title">Privacy policy</h1>
      <p class="legal-note">Sample text. The final wording will replace it.</p>

      <h2>What this page is about</h2>
      <p>This policy explains, in simple words, how Up+Above looks after information about the people who visit this website or get in touch with us.</p>

      <h2>What we collect</h2>
      <p>We receive the details you choose to send us, such as your name, your email address and your message. Our server also keeps ordinary technical records, such as the time of a visit.</p>

      <h2>How we use it</h2>
      <p>We use these details to answer you, to plan the work you ask about and to keep the website running safely.</p>

      <h2>Cookies and other services</h2>
      <p>Pages may load fonts or other files from outside services. Those services have their own privacy rules.</p>

      <h2>Your choices</h2>
      <p>You can ask us to show, correct or delete the details you sent us.</p>

      <h2>Contact</h2>
      <p>Questions? Write to <a href="mailto:marketing.communications@upandabove.id">marketing.communications@upandabove.id</a>.</p>
    </article>
  </main>
@endsection
