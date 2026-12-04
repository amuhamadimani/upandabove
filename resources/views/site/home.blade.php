@extends('layouts.site')

@section('main')
  <main id="main" class="flex flex-col gap-6 pt-16 md:pt-[72px]">

    <section id="top" class="px-6" aria-label="Up+Above">
      <h1 class="home-mask overflow-hidden">
        <img src="assets/figma/logo-hero.svg" width="1392" height="246" alt="Up+Above" class="block h-auto w-full" data-hero-mark>
      </h1>
    </section>

    <div class="home-banner relative aspect-[4/5] overflow-hidden md:aspect-video" data-reveal-img>
      <video class="absolute inset-0 size-full object-cover" autoplay muted loop playsinline preload="auto" poster="assets/video/hero-poster.webp" aria-label="Montage of Up+Above brand and campaign work" data-parallax-img data-hero-video>
        <source src="assets/video/hero.mp4" type="video/mp4">
        <source src="assets/video/hero.webm" type="video/webm">
      </video>
    </div>

    <section id="about" aria-label="Who we are" class="bg-black px-6 pb-[var(--space-section)] pt-[clamp(48px,round(down,4.4vw,4px),64px)]">
      <div class="flex flex-col items-start gap-8 md:flex-row md:justify-between">
        <p class="t-micro text-lime">(Who we are)</p>
        <div class="w-full md:w-[82.83%]">
          <h2 class="home-about-title" data-words>A strategic creative company</h2>
          <p class="home-statement text-[#f2f2ec] md:pr-16" data-words>
            We are your <span class="whitespace-nowrap"><span class="hl">uprising</span>
            <img src="assets/about/brain.webp" width="114" height="53" alt="" class="home-pill"></span>
            <span class="hl">brain<span class="text-lime">+</span>butter</span> partner
            that helps you and your brand <span class="whitespace-nowrap"><span class="hl">upscale</span>
            <img src="assets/about/upscale.webp" width="114" height="53" alt="" class="home-pill"></span>
            by <span class="whitespace-nowrap">connecting <span class="text-lime">+</span></span> strategy <span class="whitespace-nowrap">with <span class="hl">purpose</span>.</span>
          </p>
        </div>
      </div>
    </section>

    <section id="framework" class="bg-black px-6 pb-[var(--space-section)]" aria-label="Framework">
      <div class="flex flex-col items-start gap-8 md:flex-row md:justify-between">
        <p class="t-micro text-lime">(The U+A way)</p>
        <div class="w-full md:w-[82.83%] md:pr-16">
        <div class="fw-flow" data-framework>
          <div class="fw-stage">
            <p class="fw-cap">We drive business <span class="hl">top funnel</span></p>
            <div class="fw-body"><div class="fw-steps"><p>Brand strategy</p><span class="fw-go" aria-hidden="true"><svg viewBox="0 0 32 32"><circle cx="16" cy="16" r="16"/><path d="M13 9l7 7-7 7" fill="none" stroke="#0B0B0A" stroke-width="2.4" stroke-linecap="square"/></svg></span><p>Brand experience</p></div></div>
            <div class="fw-node"><span class="fw-dot"></span><span class="fw-name">Dissect</span></div>
          </div>
          <div class="fw-stage">
            <p class="fw-cap">Connecting strategy <span class="text-lime">+</span> strength <span class="text-lime">+</span> <span class="hl">purpose</span></p>
            <div class="fw-body"><div class="fw-plus"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9.9727 0H14.7471C14.7505 2.63025 14.8307 5.14353 14.388 7.74646C14.241 8.61351 14.2026 9.52316 14.0437 10.3993C14.6092 10.2476 15.3362 10.2111 15.922 10.1043C18.6297 9.61049 21.259 9.68915 24 9.69265V14.4811H14.1596C14.3536 15.9983 14.6397 17.7462 14.716 19.2522C14.7827 20.5661 14.7493 22.1352 14.7471 23.4683C14.755 23.6825 14.7545 23.7383 14.716 23.9482C14.6075 24.0293 10.4732 23.9912 9.9727 23.9902V14.4811H0V9.69265C1.64926 9.69028 3.4881 9.62003 5.11587 9.75323C6.57807 9.87272 8.54392 10.0905 9.9727 10.4045V0Z"/></svg></div></div>
            <div class="fw-node"><span class="fw-dot"></span><span class="fw-name">Orchestrate</span></div>
          </div>
          <div class="fw-stage">
            <p class="fw-cap">With impactful <span class="hl">bottom funnel</span></p>
            <div class="fw-body"><div class="fw-steps"><p>Integrated marketing</p><span class="fw-go" aria-hidden="true"><svg viewBox="0 0 32 32"><circle cx="16" cy="16" r="16"/><path d="M13 9l7 7-7 7" fill="none" stroke="#0B0B0A" stroke-width="2.4" stroke-linecap="square"/></svg></span><p>Creative solutions</p></div></div>
            <div class="fw-node"><span class="fw-dot"></span><span class="fw-name">Craft</span></div>
          </div>
        </div>
        </div>
      </div>
    </section>

    <section id="compound" class="bg-black px-6 pb-[calc(var(--space-section)/2)]" aria-label="Our compound">
      <div class="flex flex-col items-start gap-8 md:flex-row md:justify-between">
        <p class="t-micro text-lime">(Our compound)</p>
        <div class="cmp-grid w-full md:w-[82.83%] md:pr-16">
          <article class="cmp" data-reveal>
            <div class="cmp-in">
              <h3 class="cmp-name"><span class="cmp-no" aria-hidden="true">1</span>U<span class="text-lime">+</span>A <span class="hl">Roster</span></h3>
              <p class="cmp-desc">Personal brand representation for creative industry leaders.</p>
              <p class="cmp-tag">For the figures who are the brand.</p>
            </div>
            <span class="cmp-img" aria-hidden="true"><img src="assets/compound/roster.webp" width="270" height="320" alt="" loading="lazy"></span>
          </article>
          <article class="cmp" data-reveal>
            <div class="cmp-in">
              <h3 class="cmp-name"><span class="cmp-no" aria-hidden="true">2</span>Up <span class="hl">Market</span><span class="cmp-plus">+</span></h3>
              <p class="cmp-desc">Market provider partner.</p>
              <p class="cmp-tag">We curate market based on your crowd and momentum.</p>
              <a href="https://www.instagram.com/upmarket_id/" target="_blank" rel="noopener" class="cmp-cta link-draw hit" aria-label="Find out more about Up Market on Instagram">Find out more <svg class="home-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="square" aria-hidden="true"><path d="M3 12h17M13 5l7 7-7 7"/></svg></a>
            </div>
            <span class="cmp-img" aria-hidden="true"><img src="assets/compound/up-market.webp" width="270" height="320" alt="" loading="lazy"></span>
          </article>
        </div>
      </div>
    </section>

    <section id="services" class="bg-lime px-6 py-[var(--space-section)] text-black" data-nav-light>
      <div class="flex flex-col gap-12 md:flex-row md:justify-between">
        <p class="t-micro text-[#0B0B0A] md:shrink-0">(What we do)</p>

        <div class="relative flex flex-col gap-[clamp(40px,6.111vw,88px)] md:w-[82.83%]">
          <div class="flex flex-col gap-6 md:pr-[calc(270*var(--px)+24px)]" data-services>
            <div class="home-svc is-open" data-reveal data-svc data-img="assets/services/brand-consultancy.webp">
              <p class="svc-phase">Dissect <svg class="svc-arrow" viewBox="0 0 16 11" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="square" aria-hidden="true"><path d="M14 6.5H3.3A1.33 1.33 0 0 1 2 5.17V1M10.67 3.17 14 6.5l-3.33 3.33"/></svg></p>
              <h3><button type="button" class="home-svc-title" aria-expanded="true" aria-controls="svc-1" data-svc-trigger>Brand &amp; <span class="hl">marketing</span> consultancy</button></h3>
              <div id="svc-1" class="home-svc-panel" data-svc-panel>
                <p class="svc-note">Find the real challenge, and build a strategy around value, purpose and positioning that lasts.</p>
                <ul>
                <li data-img="assets/services/brand-audit.webp">Brand audit</li>
                <li data-img="assets/services/brand-strategy.webp">Brand strategy &amp; positioning</li>
                <li data-img="assets/services/brand-communication.webp">Brand communications strategy</li>
                <li data-img="assets/services/corporate-branding.webp">Corporate branding</li>
                <li data-img="assets/services/personal-branding.webp">Personal branding</li>
              </ul>
              </div>
            </div>
            <div class="home-svc" data-reveal data-reveal-delay="0.12" data-svc data-img="assets/services/campaign-experience.webp">
              <p class="svc-phase">Orchestrate <svg class="svc-arrow" viewBox="0 0 16 11" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="square" aria-hidden="true"><path d="M14 6.5H3.3A1.33 1.33 0 0 1 2 5.17V1M10.67 3.17 14 6.5l-3.33 3.33"/></svg></p>
              <h3><button type="button" class="home-svc-title" aria-expanded="false" aria-controls="svc-2" data-svc-trigger>Campaign &amp; <span class="hl">brand</span> experience</button></h3>
              <div id="svc-2" class="home-svc-panel" data-svc-panel>
                <p class="svc-note">Bring the strategy to life where people can see and feel it, across every touchpoint.</p>
                <ul>
                <li data-img="assets/services/integrated-marketing.webp">Integrated marketing plan</li>
                <li data-img="assets/services/campaign-strategy.webp">Campaign strategy &amp; activation</li>
                <li data-img="assets/services/brand-experience.webp">Brand experience &amp; events</li>
                <li data-img="assets/services/social-media.webp">Social media management</li>
              </ul>
              </div>
            </div>
            <div class="home-svc" data-reveal data-reveal-delay="0.24" data-svc data-img="assets/services/creative-design.webp">
              <p class="svc-phase">Craft <svg class="svc-arrow" viewBox="0 0 16 11" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="square" aria-hidden="true"><path d="M14 6.5H3.3A1.33 1.33 0 0 1 2 5.17V1M10.67 3.17 14 6.5l-3.33 3.33"/></svg></p>
              <h3><button type="button" class="home-svc-title" aria-expanded="false" aria-controls="svc-3" data-svc-trigger>Creative &amp; <span class="hl">design</span></button></h3>
              <div id="svc-3" class="home-svc-panel" data-svc-panel>
                <p class="svc-note">Make the brand visible, heard and remembered, everywhere it shows up.</p>
                <ul>
                <li data-img="assets/services/visual-identity.webp">Visual identity &amp; design</li>
                <li data-img="assets/services/content-development.webp">Content development</li>
                <li data-img="assets/services/digital-paid-media.webp">Digital + paid media</li>
                <li data-img="assets/services/photo-videography.webp">Photo &amp; videography</li>
              </ul>
              </div>
            </div>
          </div>

          <div class="home-svc-img relative overflow-hidden max-md:aspect-[270/320] max-md:w-2/3 md:absolute md:right-0 md:top-0 md:h-[320px] md:w-[270px]">
            <img src="assets/services/brand-consultancy.webp" width="720" height="853" alt="" class="absolute inset-0 size-full object-cover" data-svc-img>
          </div>
        </div>
      </div>
    </section>

    <section id="work" class="flex flex-col gap-10 bg-black px-6 py-[var(--space-section)]">
      <div class="flex min-h-[82px] items-end justify-between gap-6 pb-3">
        <h2 class="home-h2" data-split>Featured <span class="hl">works</span><span class="text-lime">+</span></h2>
        <a href="work.html" class="link-draw hit inline-flex shrink-0 items-center gap-2 t-small text-lime">See more work <img src="assets/figma/arrow.svg" width="16" height="11" alt=""></a>
      </div>

      <div class="grid gap-x-6 gap-y-10 md:grid-cols-2">
        @foreach ($cards as $card)
@include('site.partials.card')
@endforeach
      </div>
    </section>

    <section id="clients" class="flex flex-col gap-10 bg-black px-6 py-[var(--space-section)]">
      <div class="flex min-h-[82px] items-end pb-3">
        <h2 class="home-h2" data-split>Seen &amp; <span class="hl">Trusted</span></h2>
      </div>
      <div class="home-clients" data-clients>
        <ul class="home-clients-track" data-clients-track>
          @foreach ($clients as $client)<li><a href="#" aria-label="{{ $client['name'] }}"><img src="{{ $client['logo'] }}" alt="" loading="lazy"></a></li>@endforeach
        </ul>
      </div>
    </section>
  </main>
@endsection
