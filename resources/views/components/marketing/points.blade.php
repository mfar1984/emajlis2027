@props(['text', 'count'])
<section class="bg-sand py-16 lg:py-20">
    <ul @class(['wrap grid gap-x-12 gap-y-10 sm:grid-cols-2', 'lg:grid-cols-4' => $count === 4, 'lg:grid-cols-3' => $count === 3])>
        @for ($n = 1; $n <= $count; $n++)
            <li><h2 class="t-3">{{ __("$text.$n.t") }}</h2><p class="mt-3 t-body text-muted">{{ __("$text.$n.b", plan_terms('corporate')) }}</p></li>
        @endfor
    </ul>
</section>
