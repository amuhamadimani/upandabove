@use('App\Site\Text')
@use('App\Site\Video')
@extends('layouts.site')

@section('main')
  <main id="main" class="pt-16 md:pt-[72px]">
    <div class="grid gap-10 px-6 pb-[var(--space-section)] pt-[clamp(32px,round(down,4vw,4px),64px)] md:grid-cols-[4fr_6fr] md:gap-6">

      <aside class="detail-info md:sticky md:top-[88px] md:self-start md:pr-10">
        <a href="{{ $base }}work.html" class="detail-back link-draw"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="square" aria-hidden="true"><path d="M20 6v6H5M9 8l-4 4 4 4"/></svg> Back</a>
        <h1 class="detail-title" data-split>{!! Text::marked($work['title']) !!}</h1>
@if ($work['info'] !== '')
        <div class="detail-block">
          <p class="detail-label">About the work</p>
          <p class="detail-lede">{!! Text::lines($work['info']) !!}</p>
        </div>
@endif
@if ($work['scope'])
        <div class="detail-block">
          <p class="detail-label">Scope</p>
          <p class="detail-value">{!! implode(' <span aria-hidden="true">·</span> ', array_map(fn ($name) => e(Text::sentence($name)), $work['scope'])) !!}</p>
        </div>
@endif
@if ($work['client'] !== '' || $work['year'] !== '')
        <div class="detail-block detail-meta">
@foreach (['Client' => $work['client'], 'Year' => $work['year']] as $label => $value)
@if ($value !== '')
          <div>
            <p class="detail-label">{{ $label }}</p>
            <p class="detail-value">{!! Text::lines($value) !!}</p>
          </div>
@endif
@endforeach
        </div>
@endif
@if ($work['result'] !== '')
        <div class="detail-block">
          <p class="detail-label">Result</p>
          <p class="detail-value">{!! Text::lines($work['result']) !!}</p>
        </div>
@endif
@if (! empty($work['link']))
        <div class="detail-block">
          <a href="{{ $work['link']['url'] }}" class="detail-link link-draw hit" target="_blank" rel="noopener noreferrer">{{ $work['link']['label'] }} <svg class="home-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="square" aria-hidden="true"><path d="M5 19L18.5 5.5M7.5 5H19v11.5"/></svg></a>
        </div>
@endif
      </aside>

      <section class="detail-gallery" aria-label="Project images" data-gallery>
        @foreach ($gallery as $picture)
        <figure class="detail-fig detail-fig--{{ $picture['width'] === 'Narrow' ? 'tall' : 'wide' }}">
@if (Video::is($picture['image']))
          <video src="{{ $base }}{{ $picture['image'] }}" poster="{{ $base }}{{ Video::still($picture['image']) }}" muted loop playsinline preload="none" data-loop aria-label="{{ $title }}: video {{ $loop->iteration }}"></video>
@else
          <img src="{{ $base }}{{ $picture['image'] }}" alt="{{ $title }}: image {{ $loop->iteration }}" loading="lazy">
@endif
        </figure>
@endforeach
      </section>
    </div>
  </main>
@endsection
