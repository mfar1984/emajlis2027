<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Support\Audit;
use App\Support\Chip;
use App\Support\Csv;
use App\Support\People;
use App\Support\Post;
use App\Support\PromoError;
use App\Support\Sales;
use App\Support\SalesError;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class OrderController extends Controller
{
    private const TABS = ['all' => null, 'pending' => [Order::PENDING], 'paid' => [Order::PAID], 'cancelled' => [Order::CANCELLED, Order::REFUNDED]];

    public function __construct(private readonly Sales $sales) {}

    public function index(Request $request): Response
    {
        $counts = Order::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $page = $this->query($request)->with(['customer', 'event', 'items'])->paginate(50)->withQueryString();

        return Inertia::render('Orders', [
            'tab' => $this->tab($request),
            'query' => (string) $request->string('q'),
            'counts' => collect(self::TABS)->map(fn (?array $states) => $states ? $counts->only($states)->sum() : $counts->sum()),
            'camera' => config('site.plans.camera.on'),
            'orders' => Paging::of($page, self::row(...)),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Audit::security('orders_exported', $this->tab($request));

        return Csv::download('orders', ['order', 'created', 'status', 'customer', 'email', 'phone', 'event', 'items', 'discount_rm', 'promo_code', 'promo_rm', 'total_rm', 'paid'],
            $this->query($request)->with(['customer', 'event', 'items'])->lazy(500)->map(fn (Order $order) => [
                $order->number, Csv::time($order->created_at), $order->status, $order->customer->name, $order->customer->email, $order->customer->phone,
                $order->event->name, $order->items->pluck('name')->implode('; '), $order->discount / 100, $order->promo_code, $order->promo_discount / 100, $order->total / 100, Csv::time($order->paid_at),
            ]));
    }

    public function create(Request $request): Response
    {
        $event = Event::query()->with('customer')->find($request->integer('event'));
        $customer = $event?->customer ?? Customer::query()->find($request->integer('customer'));

        return Inertia::render('OrderForm', [
            'customer' => $customer ? People::person($customer) : null,
            'event' => $event ? [...People::brief($event), 'card' => $event->card] : null,
            'types' => People::types(),
            'cards' => People::cards(),
            'start' => $request->query('plan') === 'camera' && ! $event && config('site.plans.camera.on') ? 'camera' : null,
            'plans' => collect(config('site.plans'))->filter(fn (array $plan) => $plan['on'] ?? true)->map(fn (array $plan, string $key) => ['key' => $key, 'price' => $plan['price'], 'days' => $plan['days'], 'events' => $plan['events']])->values(),
            'addons' => collect(config('site.addons'))->filter(fn (array $addon) => $addon['on'] && $addon['price'] !== null)->map(fn (array $addon, string $key) => ['key' => $key, 'price' => $addon['price']])->values(),
            'locales' => collect(config('site.locales'))->map(fn (array $locale) => $locale['name']),
        ]);
    }

    public function customers(Request $request): array
    {
        return People::search((string) $request->string('q'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->whereNull('blocked_at')],
            'event_id' => ['nullable', 'integer', Rule::exists('events', 'id')->where('customer_id', $request->input('customer_id'))],
            'card' => ['nullable', 'string', Rule::in(array_column(People::cards(), 'slug'))],
            'plan' => ['nullable', Rule::in(array_keys(array_filter(config('site.plans'), fn (array $plan) => $plan['on'] ?? true)))],
            'addons' => ['present', 'array'],
            'addons.*' => ['distinct', Rule::in(array_keys(array_filter(config('site.addons'), fn (array $addon) => $addon['on'] && $addon['price'] !== null)))],
            'discount' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $event = isset($data['event_id']) ? Event::query()->findOrFail($data['event_id']) : null;

        if (! $data['card'] && ! $data['plan'] && ! $data['addons']) {
            throw ValidationException::withMessages(['card' => __('admin.orders.empty_order')]);
        }

        if ($data['addons'] && ! $data['plan'] && ! $event?->plan) {
            throw ValidationException::withMessages(['addons' => __('admin.orders.addon_needs_plan')]);
        }

        $camera = $event ? $event->camera_only : $data['plan'] === 'camera';

        if ($data['plan'] === 'camera' && ! $camera) {
            throw ValidationException::withMessages(['event_id' => __('admin.orders.camera_event')]);
        }

        if ($camera && $data['card']) {
            throw ValidationException::withMessages(['card' => __('admin.orders.camera_card')]);
        }

        $lines = $this->sales->lines($data['card'], $data['plan'], $data['addons']);
        $discount = (int) round($data['discount'] * 100);

        if ($discount > array_sum(array_column($lines, 'price'))) {
            throw ValidationException::withMessages(['discount' => __('admin.orders.discount_too_big')]);
        }

        $newCustomer = isset($data['customer_id']) ? null : People::customer($request, prefix: 'customer.');
        $newEvent = $event ? null : People::event($request, 'event.', $camera);

        $create = fn () => DB::transaction(function () use ($request, $data, $event, $lines, $discount, $newCustomer, $newEvent) {
            $customer = $newCustomer ? Customer::query()->create($newCustomer) : Customer::query()->findOrFail($data['customer_id']);
            $event ??= $customer->events()->create([...$newEvent, 'locale' => $customer->preferredLocale()]);

            if ($data['card']) {
                $event->update(['card' => $data['card']]);
            }

            return $this->sales->order($customer, $event, $lines, $discount, $data['note'], $request->user('staff'), $data['promo_code'] ?? null);
        });

        try {
            $order = $create();
        } catch (PromoError $error) {
            throw ValidationException::withMessages(['promo_code' => $error->text()]);
        }

        Audit::activity('order_created', $order->number, Audit::diff([], ['total' => $order->total / 100, ...$discount ? ['discount' => $discount / 100] : [], ...$order->promo_code ? ['promo_code' => $order->promo_code] : []]));
        Inertia::flash('done', 'saved');

        return to_route('admin.orders.show', $order);
    }

    public function show(Order $order, Chip $chip): Response
    {
        $order->load(['customer', 'event', 'items', 'staff', 'payments' => fn ($payments) => $payments->with('staff')->oldest('id')]);

        return Inertia::render('Order', [
            'order' => [
                ...self::row($order),
                'items' => $order->items->map(fn (OrderItem $item) => ['id' => $item->id, 'kind' => $item->kind, 'item' => $item->item, 'name' => self::name($item), 'list' => $item->list_price, 'price' => $item->price]),
                'discount' => $order->discount,
                'promoCode' => $order->promo_code,
                'promoDiscount' => $order->promo_discount,
                'note' => $order->note,
                'staff' => $order->staff?->name,
                'paidAt' => $order->paid_at?->toIso8601String(),
                'cancelledAt' => $order->cancelled_at?->toIso8601String(),
                'expiresAt' => $order->status === Order::PENDING ? $order->created_at->addDays(config('site.order_days'))->toIso8601String() : null,
                'url' => $order->url(),
                'eventsLeft' => $order->eventsLeft(),
            ],
            'customer' => People::contact($order->customer),
            'event' => People::brief($order->event),
            'payments' => $order->payments->map(fn (Payment $payment) => [...TransactionController::row($payment->setRelation('order', $order)), 'refundable' => $payment->refundable()]),
            'chip' => $chip->ready(),
            'mail' => Post::ready(),
            'methods' => Payment::MANUAL_METHODS,
        ]);
    }

    public function note(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $changes = Audit::diff($order->only('note'), $data);
        $order->update($data);

        if ($changes) {
            Audit::activity('order_note_updated', $order->number, $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function pay(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['method' => ['required', Rule::in(Payment::MANUAL_METHODS)], 'reference' => ['nullable', 'string', 'max:120']]);

        return $this->attempt(function () use ($request, $order, $data) {
            $this->sales->recordPayment($order, $data['method'], $data['reference'], $request->user('staff'));
            Audit::activity('order_paid', $order->number, [['field' => 'total', 'old' => null, 'new' => $order->total / 100], ['field' => 'method', 'old' => null, 'new' => $data['method']]]);
        }, 'paid');
    }

    public function cancel(Order $order): RedirectResponse
    {
        return $this->attempt(function () use ($order) {
            $this->sales->cancel($order);
            Audit::activity('order_cancelled', $order->number);
        }, 'cancelled');
    }

    /**
     * Tanya CHIP sekarang, tanpa menunggu webhook.
     */
    public function check(Payment $payment): RedirectResponse
    {
        return $this->attempt(fn () => $this->sales->check($payment), 'checked');
    }

    public function receipt(Order $order): RedirectResponse
    {
        abort_unless($order->status === Order::PAID, 404);

        if (! $this->sales->sendReceipt($order)) {
            throw ValidationException::withMessages(['order' => __('admin.orders.errors.receipt')]);
        }

        Audit::activity('order_receipt_sent', $order->number);
        Inertia::flash('done', 'sent');

        return back();
    }

    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'], 'reason' => ['required', 'string', 'max:160']]);
        $amount = (int) round($data['amount'] * 100);

        try {
            $refund = $this->sales->refund($payment, $amount, $data['reason'], $request->user('staff'));
        } catch (SalesError) {
            throw ValidationException::withMessages(['amount' => __('admin.orders.errors.too_much')]);
        }

        Audit::activity('order_refunded', $payment->order->number, [
            ['field' => 'amount', 'old' => null, 'new' => $amount / 100],
            ['field' => 'reason', 'old' => null, 'new' => $data['reason']],
        ]);
        Inertia::flash('done', "refund_$refund->status");

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(Order $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status,
            'customer' => $order->customer->name,
            'event' => $order->event->name,
            'package' => $order->items->map(fn (OrderItem $item) => self::name($item))->first(),
            'kind' => $order->items->first()?->kind,
            'plan' => $order->items->firstWhere('kind', OrderItem::PLAN)?->item,
            'total' => $order->total,
            'at' => $order->created_at->toIso8601String(),
        ];
    }

    private static function name(OrderItem $item): string
    {
        return $item->kind === OrderItem::PLAN ? __("admin.orders.plans.$item->item") : $item->label(app()->getLocale());
    }

    private function attempt(Closure $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (SalesError $error) {
            throw ValidationException::withMessages(['order' => __('admin.orders.errors.'.$error->getMessage())]);
        } catch (Throwable $error) {
            report($error);
            throw ValidationException::withMessages(['order' => __('admin.orders.errors.chip')]);
        }

        Inertia::flash('done', $done);

        return back();
    }

    private function tab(Request $request): string
    {
        return array_key_exists($tab = (string) $request->query('tab'), self::TABS) ? $tab : 'all';
    }

    /**
     * @return Builder<Order>
     */
    private function query(Request $request): Builder
    {
        return Order::query()
            ->when(self::TABS[$this->tab($request)], fn (Builder $query, array $states) => $query->whereIn('status', $states))
            ->when(trim((string) $request->string('q')), fn (Builder $query, string $text) => $query->search($text))
            ->orderByDesc('id');
    }
}
