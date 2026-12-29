<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Rsvp;
use App\Models\Song;
use App\Support\EventForm;
use App\Support\Guests;
use App\Support\Invitation;
use App\Support\People;
use App\Support\QrSvg;
use App\Support\Sales;
use App\Support\SalesError;
use App\Support\Seating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request, Invitation $invitation): View
    {
        $customer = $request->user('customer');
        $events = $customer->events()->with(['coveredBy.customer', 'orders' => fn ($orders) => $orders->with('customer')->latest('id')])->latest('id')->get();

        return view('customer.events', [
            'customer' => $customer,
            'draft' => Draft::read($request),
            'helping' => $customer->helping()->with('event.customer')->latest('joined_at')->get(),
            'cards' => $events->mapWithKeys(fn (Event $event) => [$event->id => $invitation->design($event)]),
            'events' => $events,
            'contents' => $events->mapWithKeys(fn (Event $event) => [$event->id => $invitation->content($event)]),
        ]);
    }

    public function show(Event $event, Invitation $invitation): View
    {
        $pending = $event->active || $event->viewer ? null : $event->orders()->where('status', Order::PENDING)->latest('id')->first();

        if ($event->camera_only) {
            $photos = $event->media()->where('kind', 'photo')->whereNull('hidden_at');

            return view('customer.overview-camera', [
                'event' => $event,
                'qr' => QrSvg::make($event->cameraUrl()),
                'types' => EventForm::cameraTypes(),
                'count' => $event->may('album') ? (clone $photos)->count() : 0,
                'shots' => $event->may('album') ? $photos->latest('id')->limit(12)->get() : collect(),
                'pending' => $pending,
            ]);
        }

        $rows = $event->rsvps()->get();
        $totals = Guests::totals($rows, $event);

        return view('customer.overview', [
            'event' => $event,
            'design' => $invitation->design($event),
            'content' => $invitation->content($event),
            'facts' => $invitation->content($event, app()->getLocale()),
            'message' => $invitation->message($event, $event->url()),
            'totals' => $totals,
            'latest' => $rows->whereNotNull('answered_at')->sortByDesc('answered_at')->take(5),
            'waiting' => $event->isOver() ? collect() : $rows->where('reply', Rsvp::WAIT)->take(5),
            'tags' => Seating::tags($event, $rows),
            'shots' => $event->plan && $event->may('album') ? $event->media()->where('kind', 'photo')->whereNull('hidden_at')->latest('id')->limit(8)->get() : collect(),
            'steps' => $this->steps($event, $totals),
            'pending' => $pending,
        ]);
    }

    /**
     * Nama, jenis, tarikh dan bahasa acara kamera sahaja. Majlis lain mengubahnya bersama kad.
     */
    public function details(Request $request, Event $event): RedirectResponse
    {
        abort_unless($event->camera_only, 404);
        [$rules, $errors] = EventForm::cameraOnly($request, '2020-01-02');
        $data = $request->validate([...$rules, 'locale' => ['required', Rule::in([...array_keys(site_locales()), $event->locale])]], $errors);
        $event->update([...Arr::except($data, 'date'), 'starts_at' => People::moment($data['date'], $event->localStart()?->format('H:i'))]);

        return back()->with('done', __('urus.saved'));
    }

    public function more(Event $event): View
    {
        return view('customer.more', ['event' => $event]);
    }

    public function payments(Event $event): View
    {
        return view('customer.payments', [
            'event' => $event,
            'orders' => Order::query()->with(['items', 'customer'])->where(fn ($query) => $query->where('event_id', $event->id)->orWhere('id', $event->covered_by))->latest('id')->get(),
        ]);
    }

    public function camera(Event $event): View|RedirectResponse
    {
        return $event->plan || ! $event->active
            ? redirect()->to(lroute('urus', ['event' => $event]))
            : view('customer.camera', ['event' => $event, 'prices' => $this->prices($event), 'credit' => $this->credit($event)]);
    }

    /**
     * Tambah kamera pada kad yang sudah dibayar. Harga dikira semula di sini.
     */
    public function addCamera(Request $request, Event $event, Sales $sales): RedirectResponse
    {
        abort_if($event->plan || ! $event->active, 403);

        if ($request->user('customer')->blocked_at) {
            throw ValidationException::withMessages(['plan' => __('tempah.error.blocked')]);
        }

        $plan = $request->validate(['plan' => ['required', Rule::in($this->plans($event))]], ['plan' => __('tempah.error.plan')])['plan'];
        $lines = $sales->lines(null, $plan, []);
        $code = Codes::read($request);
        $discount = min($this->credit($event), array_sum(array_column($lines, 'price')));
        $total = array_sum(array_column($lines, 'price')) - $discount;

        // Tempahan kamera yang belum dibayar digunakan semula, atau diganti jika pakej atau harganya sudah berubah.
        foreach ($event->orders()->with('items')->where('status', Order::PENDING)->get() as $order) {
            if ($order->items->where('kind', OrderItem::PLAN)->where('item', $plan)->isNotEmpty() && $order->beforePromo() === $total) {
                return redirect()->away(Codes::pay($sales, $order, $code));
            }

            Codes::check($order, $lines, $code, $discount);

            try {
                $sales->cancel($order);
            } catch (SalesError) {
                return redirect()->away($order->url());
            }
        }

        return redirect()->away(Codes::order($sales, $event, $lines, $code, $discount));
    }

    /**
     * Harga kad (dalam sen) yang ditolak daripada harga kamera.
     */
    private function credit(Event $event): int
    {
        return config('site.card_credit') ? $event->cardPaid() : 0;
    }

    /**
     * @return list<string>
     */
    private function plans(Event $event): array
    {
        return $event->camera_only ? ['camera'] : config('site.camera_plans');
    }

    /**
     * @return array<string, int> Harga selepas ditolak, dalam sen
     */
    private function prices(Event $event): array
    {
        return collect($this->plans($event))->mapWithKeys(fn (string $plan) => [$plan => max(0, config("site.plans.$plan.price") * 100 - $this->credit($event))])->all();
    }

    /**
     * Apa yang masih perlu dibuat sebelum hari majlis.
     *
     * @param  array<string, int|null>  $totals
     * @return array<int, array{key: string, done: bool, about: string, url: string}>
     */
    private function steps(Event $event, array $totals): array
    {
        $at = $event->localStart()?->locale(app()->getLocale());
        $kad = lroute('urus.kad', ['event' => $event]);

        // Tuan rumah boleh dinamakan dalam ayat ringkas atau ayat undangan penuh.
        $hosts = $event->hosts || array_filter(Arr::only($event->look ?? [], ['hosts1', 'hosts2', 'full1', 'full2']));

        $steps = array_filter([
            ['key' => 'card', 'done' => (bool) $event->card, 'about' => __($event->plan ? 'urus.step.card.about' : 'urus.step.card.fixed'), 'url' => "$kad#design"],
            ['key' => 'details', 'done' => $at && $event->venue && $hosts, 'about' => match (true) {
                ! $at => __('urus.step.details.date'),
                ! $event->venue => __('urus.step.details.venue'),
                ! $hosts => __('urus.step.details.hosts'),
                default => $at->isoFormat('LL'),
            }, 'url' => $at && ! $event->venue ? "$kad#place" : ($at ? "$kad#invite" : "$kad#names")],
            $event->song || Song::query()->available()->exists() ? ['key' => 'song', 'done' => (bool) $event->song_id, 'about' => $event->song?->title ?? __('urus.step.song.about'), 'url' => "$kad#song"] : null,
            ['key' => 'send', 'done' => $totals['families'] > 0 && ! $totals['unsent'], 'about' => match (true) {
                ! $totals['families'] => __('urus.step.send.none'),
                $totals['unsent'] > 0 => trans_choice('urus.step.send.left', $totals['unsent'], ['n' => $totals['unsent']]),
                default => __('urus.step.send.all'),
            }, 'url' => lroute('urus.tetamu', ['event' => $event])],
            ['key' => 'seats', 'done' => $event->floor && ! $totals['unseated'], 'about' => match (true) {
                $totals['unseated'] > 0 => trans_choice('urus.step.seats.left', $totals['unseated'], ['n' => $totals['unseated']]),
                (bool) $event->floor => __('urus.step.seats.all'),
                default => __('urus.step.seats.none'),
            }, 'url' => lroute('urus.meja', ['event' => $event])],
        ]);

        // Pembantu hanya melihat langkah yang boleh dibuatnya.
        return array_values(array_filter($steps, fn (array $step) => $event->may(['send' => 'guests', 'seats' => 'tables'][$step['key']] ?? 'card', true)));
    }
}
