{{-- Butiran syarikat daripada Settings. Yang belum diisi dipaparkan dalam kurungan siku, seperti di kaki laman. --}}
@php
    $site = config('site');
    $links = ['whatsapp' => $site['whatsapp'] ? 'https://wa.me/'.$site['whatsapp'] : null, 'email' => $site['email'] ? 'mailto:'.$site['email'] : null];
@endphp
<dl {{ $attributes->class('contacts') }}>
    @foreach (['whatsapp', 'email', 'hours', 'address'] as $key)
        <div><dt>{{ __("contact.$key") }}</dt><dd>@if ($links[$key] ?? null)<a href="{{ $links[$key] }}" class="link-terra">{{ $key === 'whatsapp' ? '+'.$site[$key] : $site[$key] }}</a>@else{{ $site[$key] ?: __("footer.todo.$key") }}@endif</dd></div>
    @endforeach
    <div><dt>{{ __('footer.company') }}</dt><dd>{{ $site['company'] ?: __('footer.todo.company') }}<br>{{ $site['ssm'] ?: __('footer.todo.ssm') }}</dd></div>
</dl>
