<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Support\CardCatalog;
use App\Support\EventForm;
use App\Support\People;
use App\Support\PromoError;
use App\Support\Promotions;
use App\Support\QrSvg;
use App\Support\Sales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Tempah kad: isi nama dan lihat kad, daftar, kemudian pilih kamera dan bayar.
 */
class CheckoutController extends Controller
{
    /** Majlis tambahan dengan pakej yang sudah dibayar. */
    private const COVERED = 'baki';

    public function __construct(private readonly CardCatalog $catalog, private readonly Sales $sales) {}

    /**
     * Pautan "Cipta majlis" dan pakej di laman utama bermula di katalog, kerana setiap majlis memerlukan kad.
     */
    public function start(Request $request): RedirectResponse
    {
        $plan = $request->query('package');

        if ($plan === 'camera') {
            return redirect()->to(lroute('tempah.kamera'));
        }

        return redirect()->to(lroute('kad-digital', in_array($plan, config('site.camera_plans'), true) ? ['package' => $plan] : []));
    }

    public function card(Request $request, string $card): View
    {
        return view('customer.card', ['card' => $this->find($card), 'draft' => Draft::read($request), 'qr' => QrSvg::make(lroute('demo'))]);
    }

    public function storeCard(Request $request, string $card): RedirectResponse
    {
        $this->find($card);
        $today = now(config('admin.timezone'))->toDateString();
        $data = $request->validate([
            'type' => ['required', Rule::in(EventForm::cardTypes())],
            'type_name' => EventForm::ownType(),
            'name' => ['required', 'string', 'max:60'],
            'date' => ['nullable', 'date_format:Y-m-d', "after_or_equal:$today", 'before:+10 years'],
            'time' => ['nullable', 'date_format:H:i'],
            'venue' => ['nullable', 'string', 'max:200'],
        ], collect(['type', 'type_name', 'name', 'date', 'time', 'venue'])->mapWithKeys(fn (string $field) => [$field => __("tempah.error.$field")])->all());

        Draft::save($request, ['card' => $card, 'date' => null, 'time' => null, 'venue' => null, ...$data]);
        $request->session()->forget('url.intended'); // Selepas mendaftar, sambung ke pakej dan bukan ke halaman yang dibuka sebelum ini.

        return redirect()->to(lroute($request->user('customer') ? 'tempah.pakej' : 'daftar'));
    }

    /**
     * Acara untuk bergambar sahaja. Tiada kad untuk dipilih, jadi nama dan tarikh sudah mencukupi.
     */
    public function camera(Request $request): View|RedirectResponse
    {
        if (! config('site.plans.camera.on')) {
            return redirect()->to(lroute('home').'#pricing');
        }

        $draft = Draft::read($request);
        $types = EventForm::cameraTypes();

        return view('customer.camera-only', ['draft' => $draft && $draft['card'] === null ? $draft : null, 'types' => $types, 'type' => in_array($request->query('type'), $types, true) ? $request->query('type') : null]);
    }

    public function storeCamera(Request $request): RedirectResponse
    {
        if (! config('site.plans.camera.on')) {
            return redirect()->to(lroute('home').'#pricing');
        }

        $data = $request->validate(...EventForm::cameraOnly($request, now(config('admin.timezone'))->toDateString()));
        Draft::save($request, ['card' => null, 'time' => null, 'venue' => null, ...$data]);
        $request->session()->forget('url.intended');

        return redirect()->to(lroute($request->user('customer') ? 'tempah.pakej' : 'daftar'));
    }

    public function plan(Request $request): View|RedirectResponse
    {
        if (! $draft = Draft::read($request)) {
            return redirect()->to(lroute('majlis'));
        }

        return view($draft['card'] === null ? 'customer.plan-camera' : 'customer.plan', ['draft' => $draft, 'card' => $draft['card'] === null ? null : $this->catalog->find($draft['card']), 'covered' => (bool) $this->covering($request->user('customer'))]);
    }

    /**
     * Harga dikira semula di sini; jumlah pada halaman hanya untuk paparan.
     */
    public function storePlan(Request $request): RedirectResponse
    {
        // Butang yang ditekan dua kali: tempahan pertama sudah dibuat dan drafnya sudah tiada.
        if (! $draft = Draft::read($request)) {
            return redirect()->to(lroute('majlis'));
        }

        if ($request->has('stamp') && $request->input('stamp') !== Draft::stamp($draft)) {
            throw ValidationException::withMessages(['plan' => __('tempah.error.changed')])->redirectTo(lroute('tempah.pakej'));
        }

        $customer = $request->user('customer');

        if ($customer->blocked_at) {
            throw ValidationException::withMessages(['plan' => __('tempah.error.blocked')]);
        }

        $plan = $request->validate(['plan' => [$draft['card'] === null ? 'required' : 'nullable', Rule::in([...$this->plans($draft), self::COVERED])]], ['plan' => __('tempah.error.plan')])['plan'] ?? null;
        $values = [
            'customer_id' => $customer->id, 'name' => $draft['name'], 'type' => $draft['type'], 'type_name' => $draft['type'] === EventForm::OTHER ? $draft['type_name'] ?? null : null, 'card' => $draft['card'], 'locale' => app()->getLocale(),
            'venue' => $draft['venue'], 'starts_at' => People::moment($draft['date'], $draft['time']),
            ...$draft['card'] === null ? EventForm::CAMERA_ONLY : [],
        ];

        if ($plan === self::COVERED) {
            $event = $this->useCover($customer, $values);
            Draft::forget($request);

            return redirect()->to(lroute('urus', ['event' => $event]));
        }

        $code = Codes::read($request);

        try {
            $order = DB::transaction(function () use ($customer, $draft, $plan, $values, $code) {
                $event = Event::query()->create($values);

                return $this->sales->order($customer, $event, $this->sales->lines($draft['card'], $plan, []), code: $code);
            });
        } catch (PromoError $error) {
            throw ValidationException::withMessages(['code' => $error->text()]);
        }

        Draft::forget($request);

        return redirect()->away($this->sales->payUrl($order));
    }

    /**
     * Diskaun satu kod bagi setiap pilihan pada halaman pakej, untuk paparan. storePlan() menyemaknya semula.
     */
    public function code(Request $request, Promotions $promotions): JsonResponse
    {
        $draft = Draft::read($request) ?? abort(409);
        $code = Codes::read($request) ?? '';
        $options = [];

        foreach (['', ...$this->plans($draft)] as $plan) {
            try {
                $options[$plan] = ['off' => $promotions->quote($code, $request->user('customer'), $draft['type'], $this->sales->lines($draft['card'], $plan ?: null, []))[1], 'note' => __('promo.applied')];
            } catch (PromoError $error) {
                $options[$plan] = ['off' => 0, 'note' => $error->text()];
            }
        }

        return response()->json(['options' => [...$options, self::COVERED => ['off' => 0, 'note' => __('promo.error.free')]]]);
    }

    /**
     * Pakej untuk draf ini: Kamera sahaja jika tiada kad, dan pakej kad jika ada.
     *
     * @param  array<string, ?string>  $draft
     * @return list<string>
     */
    private function plans(array $draft): array
    {
        return $draft['card'] === null ? ['camera'] : config('site.camera_plans');
    }

    /**
     * Tempahan berbayar yang pakejnya masih ada baki majlis, contohnya Majlis berganda.
     */
    private function covering(Customer $customer): ?Order
    {
        return $customer->orders()->with('items')->where('status', Order::PAID)->oldest('id')->get()->first(fn (Order $order) => $order->eventsLeft() > 0);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function useCover(Customer $customer, array $values): Event
    {
        return DB::transaction(function () use ($customer, $values) {
            // Kunci pelanggan supaya dua majlis serentak tidak menggunakan baki yang sama.
            Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $order = $this->covering($customer) ?? throw ValidationException::withMessages(['plan' => __('tempah.error.plan')]);
            $event = Event::query()->create($values);
            $event->forceFill(['covered_by' => $order->id])->save();
            $event->refreshRights();

            return $event;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function find(string $slug): array
    {
        return $this->catalog->find($slug) ?? abort(404);
    }
}
