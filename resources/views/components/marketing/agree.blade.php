@props(['text'])
@php($link = fn (string $route, string $policy) => '<a href="'.e(lroute($route)).'" target="_blank" class="link-terra">'.e(__("polisi.$policy.title")).'</a>')
<p {{ $attributes->class('t-small text-muted') }}>{!! __("agree.$text", ['terms' => $link('terma-syarat', 'terms'), 'refund' => $link('polisi-bayaran-balik', 'refunds'), 'privacy' => $link('polisi-privasi', 'privacy')]) !!}</p>
