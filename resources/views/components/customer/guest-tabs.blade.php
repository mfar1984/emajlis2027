@props(['event', 'at'])
<nav class="d-seg" aria-label="{{ __('urus.tab.urus.tetamu') }}">
    <a href="{{ lroute('urus.tetamu', ['event' => $event]) }}" @if ($at === 'list') aria-current="page" @endif>{{ __('urus.guest.list') }}</a>
    <a href="{{ lroute('urus.meja', ['event' => $event]) }}" @if ($at === 'seats') aria-current="page" @endif>{{ __('urus.seats') }}@unless ($event->plan)<x-customer.icon name="lock" />@endunless</a>
</nav>
