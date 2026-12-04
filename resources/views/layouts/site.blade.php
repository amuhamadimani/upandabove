<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <script>document.documentElement.classList.add('js');</script>
  <script>try{var d=document.documentElement;if(sessionStorage.getItem('page-transition')){sessionStorage.removeItem('page-transition');d.classList.add('is-entering');setTimeout(function(){d.classList.remove('is-entering')},4000)}}catch(e){}</script>
  <title>{{ $meta['title'] }}</title>
  <meta name="description" content="{{ $meta['description'] }}">
  <meta name="theme-color" content="#000000">
  <link rel="icon" href="{{ $base }}assets/favicon.svg" type="image/svg+xml">
  <link rel="icon" href="{{ $base }}assets/favicon-32.png" sizes="32x32" type="image/png">
  <link rel="apple-touch-icon" href="{{ $base }}assets/apple-touch-icon.png">
  <meta property="og:title" content="{{ $meta['ogTitle'] }}">
  <meta property="og:description" content="{{ $meta['ogDescription'] }}">
  <meta property="og:image" content="{{ $meta['ogImage'] }}">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
@if ($home)
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,300..800&family=Inter+Tight:wght@400;500;600&family=Instrument+Sans:wght@500..700&display=swap" rel="stylesheet">
@else
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,300..800&family=Inter+Tight:wght@400;500;600&display=swap" rel="stylesheet">
@endif
  <link rel="stylesheet" href="{{ $base }}dist/tailwind.css">
</head>
<body class="home bg-black font-body text-ink">
  <div class="page-curtain" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M9.9727 0H14.7471C14.7505 2.63025 14.8307 5.14353 14.388 7.74646C14.241 8.61351 14.2026 9.52316 14.0437 10.3993C14.6092 10.2476 15.3362 10.2111 15.922 10.1043C18.6297 9.61049 21.259 9.68915 24 9.69265V14.4811H14.1596C14.3536 15.9983 14.6397 17.7462 14.716 19.2522C14.7827 20.5661 14.7493 22.1352 14.7471 23.4683C14.755 23.6825 14.7545 23.7383 14.716 23.9482C14.6075 24.0293 10.4732 23.9912 9.9727 23.9902V14.4811H0V9.69265C1.64926 9.69028 3.4881 9.62003 5.11587 9.75323C6.57807 9.87272 8.54392 10.0905 9.9727 10.4045V0Z"/></svg></div>
  <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[200] focus:bg-ink focus:px-4 focus:py-3 focus:text-black">Skip to content</a>

  <header class="home-header fixed inset-x-0 top-0 z-50 flex h-10 items-center bg-black md:h-12 px-6" data-header>
@if ($home)
    <a href="#top" class="home-brand is-hidden md:hidden" aria-label="Up+Above, home"><img src="{{ $base }}assets/figma/logo-hero.svg" width="1392" height="246" alt="" class="block h-4 w-auto"></a>
@else
    <a href="{{ $base }}index.html" class="home-brand md:hidden" aria-label="Up+Above, home"><img src="{{ $base }}assets/figma/logo-hero.svg" width="1392" height="246" alt="" class="block h-4 w-auto"></a>
@endif
    <nav class="flex flex-1 items-center gap-6 t-nav font-medium text-white max-md:hidden" aria-label="Main">
      <a href="{{ $home ? '' : $base.'index.html' }}#about" class="link-draw hit">About <span class="text-lime">+</span> us</a>
      <a href="{{ $home ? '' : $base.'index.html' }}#services" class="link-draw hit">Services</a>
      <a href="{{ $base }}work.html" class="link-draw hit"@unless ($home || isset($legal)) aria-current="page"@endunless>Works<span class="text-lime">+</span></a>
      <a href="{{ $home ? '' : $base.'index.html' }}#clients" class="link-draw hit">Seen &amp; Trusted</a>
    </nav>
    <a href="#contact" class="home-talk link-draw hit flex items-center gap-1.5 t-nav font-medium text-lime max-md:hidden">
      Let’s talk <img src="{{ $base }}assets/figma/arrow.svg" width="20" height="14" alt="">
    </a>
    <button type="button" class="home-burger md:hidden" aria-label="Menu" aria-expanded="false" aria-controls="home-menu" data-menu-toggle><span></span><span></span></button>
  </header>

  <div id="home-menu" class="home-menu md:hidden" data-menu aria-hidden="true">
    <nav class="home-menu-panel" aria-label="Menu">
      <a href="{{ $home ? '' : $base.'index.html' }}#about" class="home-menu-link" data-menu-link>About + us</a>
      <a href="{{ $home ? '' : $base.'index.html' }}#services" class="home-menu-link" data-menu-link>Services</a>
      <a href="{{ $base }}work.html" class="home-menu-link"@unless ($home || isset($legal)) aria-current="page"@endunless data-menu-link>Works+</a>
      <a href="{{ $home ? '' : $base.'index.html' }}#clients" class="home-menu-link" data-menu-link>Seen &amp; Trusted</a>
      <div class="home-menu-foot" data-menu-link>
        <a href="#contact" class="home-menu-cta">Let’s talk <svg class="home-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="square" aria-hidden="true"><path d="M5 19L18.5 5.5M7.5 5H19v11.5"/></svg></a>
        <p class="home-menu-label">Social</p>
        <a href="https://www.instagram.com/upandabove_id/" target="_blank" rel="noopener" class="home-menu-social">Instagram <svg class="home-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="square" aria-hidden="true"><path d="M5 19L18.5 5.5M7.5 5H19v11.5"/></svg></a>
        <a href="https://www.linkedin.com/company/upandabove-agency/" target="_blank" rel="noopener" class="home-menu-social">LinkedIn <svg class="home-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="square" aria-hidden="true"><path d="M5 19L18.5 5.5M7.5 5H19v11.5"/></svg></a>
      </div>
    </nav>
  </div>

  @yield('main')

  <footer id="contact" class="bg-lime text-[#0b0b0a]" data-nav-light>
    <div class="grid gap-y-12 px-6 pt-[clamp(72px,round(down,7.778vw,4px),112px)] md:grid-cols-[1fr_42.38%] md:grid-rows-[minmax(calc(196.94*var(--px)),auto)] md:gap-x-6">
@if ($home)
      <h2 class="home-footer-h" data-split>Let’s make your brand <span class="hl">rise&nbsp;up</span>, go <span class="hl">above</span> &amp; <span class="hl">beyond</span>.</h2>
@else
      <h2 class="home-footer-h" data-split>Let’s make your brand <span class="hl">rise up</span> and go <span class="hl">above and beyond</span>.</h2>
@endif
      <div class="home-contact">
        <div>
          <p class="home-contact-label">Social</p>
          <ul class="home-contact-links">
            <li><a href="https://www.instagram.com/upandabove_id/" target="_blank" rel="noopener">Instagram <svg class="home-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="square" aria-hidden="true"><path d="M5 19L18.5 5.5M7.5 5H19v11.5"/></svg></a></li>
            <li><a href="https://www.linkedin.com/company/upandabove-agency/" target="_blank" rel="noopener">LinkedIn <svg class="home-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="square" aria-hidden="true"><path d="M5 19L18.5 5.5M7.5 5H19v11.5"/></svg></a></li>
          </ul>
        </div>
        <div>
          <p class="home-contact-label">Contact</p>
          <ul class="home-contact-links">
            <li><a href="mailto:marketing.communications@upandabove.id">Email us <svg class="home-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="square" aria-hidden="true"><path d="M5 19L18.5 5.5M7.5 5H19v11.5"/></svg></a></li>
          </ul>
        </div>
      </div>
    </div>

    <div class="grid px-6 pt-[clamp(64px,round(down,10vw,4px),144px)] md:grid-cols-[1fr_42.38%] md:gap-x-6">
      <p class="flex flex-wrap gap-6 t-micro md:col-start-2">
        <span>© Up+Above 2026.</span>
        <span>Designed by Parvis</span>
        <a href="{{ $base }}privacy.html" class="link-draw hit">Privacy policy</a>
        <a href="{{ $base }}terms.html" class="link-draw hit">Terms and conditions</a>
      </p>
    </div>

    <div class="home-mask overflow-hidden px-[1.239%] pb-[0.607%] pt-[4.957%]">
      <img src="{{ $base }}assets/figma/logo-footer.svg" width="1404" height="248" alt="" class="block h-auto w-full" data-home-mark>
    </div>
  </footer>

  <script src="{{ $base }}dist/{{ $home ? 'home' : 'work' }}.js"></script>
</body>
</html>
