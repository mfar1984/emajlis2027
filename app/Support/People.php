<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Borang pelanggan dan majlis yang dikongsi oleh halaman Orders, Events dan Customers.
 */
class People
{
    /**
     * @return array<string, mixed>
     */
    public static function customer(Request $request, ?Customer $customer = null, string $prefix = ''): array
    {
        $phone = Customer::normalise($request->input("{$prefix}phone"));
        $values = $request->input(rtrim($prefix, '.')) ?? [];
        $clean = ['phone' => $phone, 'email' => mb_strtolower(trim((string) $request->input("{$prefix}email"))) ?: null];
        $request->merge($prefix ? [rtrim($prefix, '.') => [...(array) $values, ...$clean]] : $clean);

        $data = $request->validate([
            "{$prefix}name" => ['required', 'string', 'max:80'],
            "{$prefix}email" => ['nullable', "required_without:{$prefix}phone", 'email', 'max:255', Rule::unique('customers', 'email')->ignore($customer)],
            "{$prefix}phone" => ['nullable', 'digits_between:9,15'],
            "{$prefix}locale" => ['required', Rule::in(array_keys(config('site.locales')))],
        ], ["{$prefix}email.required_without" => __('admin.customers.contact_needed'), "{$prefix}email.unique" => __('admin.customers.email_taken')]);

        return $prefix ? $data[rtrim($prefix, '.')] : $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function event(Request $request, string $prefix = '', bool $cameraOnly = false): array
    {
        $data = $request->validate([
            "{$prefix}name" => ['required', 'string', 'max:120'],
            "{$prefix}type" => ['required', Rule::in(array_keys(app(CardCatalog::class)->types()))],
            "{$prefix}type_name" => EventForm::ownType("{$prefix}type"),
            // Tarikh menentukan bila kamera dibuka, jadi acara kamera sahaja tidak boleh dijual tanpanya.
            "{$prefix}date" => $cameraOnly ? ['bail', 'required', 'date_format:Y-m-d', EventForm::eve($request->input("{$prefix}type"))] : ['nullable', 'date_format:Y-m-d'],
            "{$prefix}time" => ['nullable', 'date_format:H:i'],
            "{$prefix}venue" => ['nullable', 'string', 'max:200'],
        ], ["{$prefix}type_name.required_if" => __('tempah.error.type_name')]);
        $data = $prefix ? $data[rtrim($prefix, '.')] : $data;
        $date = $data['date'] ?? null;

        return [
            'name' => $data['name'],
            'type' => $data['type'],
            'type_name' => $data['type'] === EventForm::OTHER ? $data['type_name'] : null,
            'venue' => $data['venue'] ?? null,
            'starts_at' => self::moment($date, $data['time'] ?? null),
            ...$cameraOnly ? EventForm::CAMERA_ONLY : [],
        ];
    }

    /**
     * Tarikh dan masa di Malaysia sebagai UTC. Tanpa masa, majlis dianggap bermula jam 11 pagi.
     */
    public static function moment(?string $date, ?string $time): ?CarbonImmutable
    {
        return $date ? CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.($time ?? '11:00'), config('admin.timezone'))->utc() : null;
    }

    /**
     * Carian pelanggan untuk borang tempahan dan majlis, supaya seorang pelanggan tidak didaftarkan dua kali.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function search(string $text): array
    {
        return trim($text) === '' ? [] : Customer::query()->whereNull('blocked_at')
            ->whereAny(['name', 'email', 'phone'], 'like', '%'.trim($text).'%')
            ->with(['events' => fn ($events) => $events->latest('id')->limit(10)])
            ->orderBy('name')->limit(8)->get()->map(self::person(...))->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function contact(Customer $customer): array
    {
        return $customer->only(['id', 'name', 'email', 'phone', 'locale']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function person(Customer $customer): array
    {
        return [...self::contact($customer), 'events' => $customer->events->map(fn (Event $event) => [...self::brief($event), 'card' => $event->card])];
    }

    /**
     * Pilihan jenis majlis untuk borang, dengan ikon mengikut suasananya.
     *
     * @return array<int, array{key: string, name: string, mood: string}>
     */
    public static function types(): array
    {
        return collect(app(CardCatalog::class)->types())->map(fn (string $mood, string $key) => ['key' => $key, 'name' => __("occasions.$key"), 'mood' => $mood])->values()->all();
    }

    /**
     * Maklumat ringkas satu majlis untuk senarai dan kepala halaman.
     *
     * @return array<string, mixed>
     */
    public static function brief(Event $event): array
    {
        $card = app(Invitation::class)->design($event);

        return [
            'id' => $event->id,
            'name' => $event->name,
            'type' => $event->typeName(),
            'mood' => app(CardCatalog::class)->types()[$event->type] ?? 'party',
            'at' => $event->starts_at?->toIso8601String(),
            'venue' => $event->venue,
            'thumb' => $card['thumb'] ?? null,
            'plan' => $event->plan,
            'camera_only' => $event->camera_only,
            'active' => $event->active,
            'camera' => $event->cameraOpen(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function cards(): array
    {
        return app(CardCatalog::class)->all()->map(fn (array $card) => ['slug' => $card['slug'], 'name' => $card['names'][app()->getLocale()] ?? $card['names']['en'], 'code' => $card['code'], 'price' => $card['price'], 'thumb' => $card['thumb']])->values()->all();
    }
}
