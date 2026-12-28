@props(['event', 'title'])
<a class="d-back" href="{{ lroute('urus.lagi', ['event' => $event]) }}"><x-customer.icon name="back" />{{ __('urus.tab.urus.lagi') }}</a>
<div class="d-hd"><h1 class="d-h1">{{ $title }}</h1></div>
