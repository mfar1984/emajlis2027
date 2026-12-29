<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Harga pakej kamera, tambahan dan tona filem. Disimpan bersama tetapan lain, jadi laman hadapan
 * membacanya daripada config('site') tanpa pangkalan data.
 */
class PackageController extends Controller
{
    private const TABS = ['packages', 'addons', 'filters'];

    private const TONES = ['warm', 'classic', 'mono'];

    public function __construct(private readonly Settings $settings) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Packages', [
            'tab' => in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'packages',
            'plans' => collect(config('site.plans'))->map(fn (array $plan, string $key) => [
                'key' => $key,
                'name' => plan_name($key),
                'about' => __("pricing.$key.for"),
                'features' => array_map(fn (int $n) => __("pricing.$key.$n", plan_terms($key)), range(1, $plan['features'])),
                'price' => $plan['price'],
                'was' => $plan['was'],
                'days' => $plan['days'],
                'events' => $plan['events'],
                'recommended' => config('site.recommended_plan') === $key,
                'on' => $plan['on'] ?? true,
                'names' => $plan['names'] ?? null,
                'defaults' => isset($plan['names']) ? collect($plan['names'])->map(fn (?string $name, string $locale) => __("pricing.$key.name", locale: $locale)) : null,
            ])->values(),
            'addons' => collect(config('site.addons'))->map(fn (array $addon, string $key) => ['key' => $key, ...$addon])->values(),
            'tones' => array_map(fn (string $tone) => ['key' => $tone, 'name' => __("tone.$tone"), 'on' => in_array($tone, config('site.tones'), true)], self::TONES),
            'photo' => asset('images/kecil-lampu.webp'),
        ]);
    }

    public function update(Request $request, string $plan): RedirectResponse
    {
        abort_unless(array_key_exists($plan, config('site.plans')), 404);

        $data = $request->validate([
            'price' => ['required', 'integer:strict', 'between:1,99999'],
            'was' => ['present', 'nullable', 'integer:strict', 'max:99999', 'gt:price'],
            'days' => ['required', 'integer:strict', 'between:1,3650'],
            'recommended' => ['required', 'boolean:strict'],
            ...($plan === 'corporate' ? ['events' => ['required', 'integer:strict', 'between:1,100']] : []),
            ...($plan === 'camera' ? ['on' => ['required', 'boolean:strict'], 'name_ms' => ['present', 'nullable', 'string', 'max:40'], 'name_en' => ['present', 'nullable', 'string', 'max:40'], 'name_zh' => ['present', 'nullable', 'string', 'max:40']] : []),
        ]);

        $basic = $plan === 'basic' ? $data['price'] : config('site.plans.basic.price');
        $double = $plan === 'double' ? $data['price'] : config('site.plans.double.price');

        if (in_array($plan, ['basic', 'double'], true) && $double <= $basic) {
            throw ValidationException::withMessages(['price' => __('admin.packages.double_more')]);
        }

        // Kamera sahaja boleh ditutup, jadi ia tidak boleh menjadi pakej yang disyorkan.
        $recommended = $data['recommended'] && $plan !== 'camera';
        unset($data['recommended']);
        $values = collect($data)->mapWithKeys(fn (mixed $value, string $field) => ["{$plan}_$field" => $value])->all();

        // Mesti sentiasa ada satu pakej yang disyorkan, jadi ia hanya berpindah apabila pakej lain dipilih.
        if ($recommended) {
            $values['recommended'] = $plan;
        }

        return $this->save('packages', $values, 'package_updated', plan_name($plan, 'ms'), "{$plan}_");
    }

    public function addon(Request $request, string $addon): RedirectResponse
    {
        abort_unless(array_key_exists($addon, config('site.addons')), 404);

        $data = $request->validate([
            'price' => ['present', 'nullable', 'integer:strict', 'between:1,99999'],
            'on' => ['required', 'boolean:strict'],
        ]);

        if ($data['on'] && $data['price'] === null) {
            throw ValidationException::withMessages(['price' => __('admin.packages.needs_price')]);
        }

        return $this->save('addons', ["{$addon}_price" => $data['price'], "{$addon}_on" => $data['on']], 'addon_updated', $addon, "{$addon}_");
    }

    public function filters(Request $request): RedirectResponse
    {
        $chosen = $request->validate(['tones' => ['required', 'array', 'min:1'], 'tones.*' => ['distinct', Rule::in(self::TONES)]], ['tones.required' => __('admin.packages.tones_min')])['tones'];

        return $this->save('filters', ['tones' => array_values(array_intersect(self::TONES, $chosen))], 'filters_updated', null, '');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function save(string $group, array $values, string $event, ?string $subject, string $prefix): RedirectResponse
    {
        $changes = array_map(fn (array $change) => [...$change, 'field' => Str::after($change['field'], $prefix)], $this->settings->save($group, $values));

        if ($changes) {
            Audit::activity($event, $subject, $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
    }
}
