        <a href="{{ $card['href'] }}" class="home-work group">
          <span class="home-work-img">
@if ($card['cover'] && $card['cover']['still'])
            <video src="{{ $card['cover']['src'] }}" poster="{{ $card['cover']['still'] }}"@if ($card['cover']['width']) width="{{ $card['cover']['width'] }}" height="{{ $card['cover']['height'] }}"@endif muted loop playsinline preload="none" data-loop aria-label="{{ $card['title'] }}"></video>
@elseif ($card['cover'])
            <img src="{{ $card['cover']['src'] }}"@if ($card['cover']['width']) width="{{ $card['cover']['width'] }}" height="{{ $card['cover']['height'] }}"@endif alt="{{ $card['title'] }}" loading="lazy">
@endif
          </span>
          <span class="home-work-meta">
            <span class="home-work-title">{{ $card['title'] }}</span>@if ($card['desc'] !== '')
            <span class="home-work-desc">{{ $card['desc'] }}</span>@endif
          </span>
        </a>
