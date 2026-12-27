<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\CardCatalog;
use App\Support\People;
use App\Support\QrSvg;
use App\Support\Sales;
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
    public function __construct(private readonly CardCatalog $catalog, private readonly Sales $sales) {}

    /**
     * Pautan "Cipta majlis" dan pakej di laman utama bermula di katalog, kerana setiap majlis memerlukan kad.
     */
    public function start(Request $request): RedirectResponse
    {
        $plan = $request->query('pakej');

        return redirect()->to(lroute('kad-digital', in_array($plan, config('site.camera_plans'), true) ? ['pakej' => $plan] : []));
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
            'type' => ['required', Rule::in(array_keys($this->catalog->occasions()))],
            'name' => ['required', 'string', 'max:60'],
            'date' => ['nullable', 'date_format:Y-m-d', "after_or_equal:$today", 'before:+10 years'],
            'time' => ['nullable', 'date_format:H:i'],
            'venue' => ['nullable', 'string', 'max:200'],
        ], collect(['type', 'name', 'date', 'time', 'venue'])->mapWithKeys(fn (string $field) => [$field => __("tempah.error.$field")])->all());

        Draft::save($request, ['card' => $card, 'date' => null, 'time' => null, 'venue' => null, ...$data]);
        $request->session()->forget('url.intended'); // Selepas mendaftar, sambung ke pakej dan bukan ke halaman yang dibuka sebelum ini.

        return redirect()->to(lroute($request->user('customer') ? 'tempah.pakej' : 'daftar'));
    }

    public function plan(Request $request): View|RedirectResponse
    {
        if (! $draft = Draft::read($request)) {
            return redirect()->to(lroute('majlis'));
        }

        return view('customer.plan', ['draft' => $draft, 'card' => $this->catalog->find($draft['card'])]);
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

        $customer = $request->user('customer');

        if ($customer->blocked_at) {
            throw ValidationException::withMessages(['plan' => __('tempah.error.blocked')]);
        }

        $plan = $request->validate(['plan' => ['nullable', Rule::in(config('site.camera_plans'))]], ['plan' => __('tempah.error.plan')])['plan'] ?? null;

        $order = DB::transaction(function () use ($customer, $draft, $plan) {
            $event = Event::query()->create([
                'customer_id' => $customer->id, 'name' => $draft['name'], 'type' => $draft['type'], 'card' => $draft['card'],
                'venue' => $draft['venue'], 'starts_at' => People::moment($draft['date'], $draft['time']),
            ]);

            return $this->sales->order($customer, $event, $this->sales->lines($draft['card'], $plan, []));
        });
        Draft::forget($request);

        return redirect()->away($this->sales->payUrl($order));
    }

    /**
     * @return array<string, mixed>
     */
    private function find(string $slug): array
    {
        return $this->catalog->find($slug) ?? abort(404);
    }
}
