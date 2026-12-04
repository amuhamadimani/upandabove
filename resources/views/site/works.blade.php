@extends('layouts.site')

@section('main')
  <main id="main" class="flex flex-col gap-10 pt-16 md:pt-[72px]">
    <section class="flex flex-col gap-10 px-6 pb-4 pt-[clamp(48px,round(down,6vw,4px),96px)]">
      <h1 class="home-h2" data-split>All <span class="hl">works</span><span class="text-lime">+</span></h1>
    </section>

    <section class="px-6 pb-[var(--space-section)]" aria-label="Projects">
      <div class="grid gap-x-6 gap-y-12 sm:grid-cols-2">
        @foreach ($cards as $card)
@include('site.partials.card')
@endforeach
      </div>
    </section>
  </main>
@endsection
