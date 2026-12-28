<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Ticket;
use App\Models\WebhookCall;
use App\Support\CardCatalog;
use App\Support\People;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ringkasan hanya memaparkan angka sebenar, dan setiap bahagian mengikut kebenaran staf.
 */
class OverviewController extends Controller
{
    private const DAYS = 14;

    public function __invoke(Request $request, CardCatalog $catalog): Response
    {
        $me = $request->user('staff');
        $cards = $catalog->all();
        $logs = $me->allows('logs.view');
        $orders = $me->allows('orders.view');
        $events = $me->allows('events.view');
        $tickets = $me->allows('tickets.view');

        return Inertia::render('Overview', [
            'sales' => $me->allows('transactions.view') ? $this->sales() : null,
            'packages' => $orders ? $this->packages() : null,
            'orders' => $orders ? [
                ...$this->counts(Order::query()->where('created_at', '>=', now()->subDays(self::DAYS)), [Order::PAID, Order::PENDING, Order::CANCELLED]),
                'owed' => (int) Order::query()->where('status', Order::PENDING)->sum('total'),
                'waiting' => Order::query()->where('status', Order::PENDING)->count(),
                'latest' => Order::query()->with(['customer', 'event', 'items'])->latest('id')->limit(6)->get()->map(OrderController::row(...)),
            ] : null,
            'events' => $events ? $this->events() : null,
            'tickets' => $tickets ? [
                ...$this->counts(Ticket::query(), [Ticket::NEW, Ticket::REPLIED, Ticket::RESOLVED]),
                'oldest' => Ticket::query()->where('status', Ticket::NEW)->oldest('last_at')->first()?->last_at->toIso8601String(),
            ] : null,
            'cards' => $me->allows('cards.view') ? ['total' => $cards->count(), 'min' => $cards->min('price'), 'max' => $cards->max('price'), 'themes' => $cards->countBy('theme')->sortDesc()->values()] : null,
            'attention' => [
                'webhooks' => $me->allows('transactions.view') ? WebhookCall::query()->where('status', WebhookCall::FAILED)->count() : 0,
                'signins' => $logs ? AuditLog::query()->whereIn('event', ['login_failed', 'login_suspended', 'login_locked'])->where('created_at', '>=', now()->subDay())->count() : 0,
                'connections' => $me->allows('integrations.view') ? $this->connections() : ['failed' => [], 'old' => []],
            ],
            'staff' => $me->allows('users.view') ? Staff::query()->with('role')->whereNotNull('last_seen_at')->orderByDesc('last_seen_at')->limit(6)->get()
                ->map(fn (Staff $staff) => ['id' => $staff->id, 'name' => $staff->name, 'role' => $staff->role->name, 'seen' => $staff->last_seen_at->toIso8601String()]) : null,
            'activity' => $logs ? $this->latest(AuditLog::ACTIVITY) : null,
            'security' => $logs ? $this->latest(AuditLog::SECURITY) : null,
            'setup' => $me->isAdministrator() ? $this->setup($cards->isNotEmpty()) : null,
        ]);
    }

    /**
     * Bayaran yang diterima setiap hari, dan pada hari yang sama dalam tempoh sebelumnya. Bayaran ujian CHIP tidak dikira.
     *
     * @return array<int, array{date: string, now: int, before: int}>
     */
    private function sales(): array
    {
        $today = CarbonImmutable::now(config('admin.timezone'))->startOfDay();
        $totals = Payment::query()->incoming()->where('status', Payment::DONE)->where('is_test', false)
            ->where('completed_at', '>=', $today->subDays(self::DAYS * 2 - 1)->utc())
            ->get(['completed_at', 'amount'])
            ->groupBy(fn (Payment $payment) => $payment->completed_at->copy()->setTimezone(config('admin.timezone'))->toDateString())
            ->map->sum('amount');

        return collect(range(self::DAYS - 1, 0))->map(fn (int $ago) => [
            'date' => $today->subDays($ago)->toDateString(),
            'now' => (int) $totals->get($today->subDays($ago)->toDateString()),
            'before' => (int) $totals->get($today->subDays($ago + self::DAYS)->toDateString()),
        ])->all();
    }

    /**
     * Tempahan berbayar dalam tempoh ini mengikut pakej. Tempahan tanpa pakej kamera ialah "card".
     *
     * @return Collection<int, array{key: string, count: int, total: int}>
     */
    private function packages(): Collection
    {
        return Order::query()->with('items')->where('status', Order::PAID)
            ->where('paid_at', '>=', CarbonImmutable::now(config('admin.timezone'))->startOfDay()->subDays(self::DAYS - 1)->utc())
            ->whereDoesntHave('payments', fn (Builder $payments) => $payments->where('is_test', true)->where('status', Payment::DONE))
            ->get()
            ->groupBy(fn (Order $order) => $order->items->firstWhere('kind', OrderItem::PLAN)->item ?? 'card')
            ->map(fn (Collection $orders, string $key) => ['key' => $key, 'count' => $orders->count(), 'total' => (int) $orders->sum('total')])
            ->sortByDesc('total')->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function events(): array
    {
        $today = CarbonImmutable::now(config('admin.timezone'))->startOfDay();
        $query = fn () => Event::query()->where('starts_at', '>=', $today->utc());

        return [
            'today' => $query()->where('starts_at', '<', $today->addDay()->utc())->count(),
            'month' => $query()->where('starts_at', '>=', $today->addDay()->utc())->where('starts_at', '<', $today->addDays(31)->utc())->count(),
            'later' => $query()->where('starts_at', '>=', $today->addDays(31)->utc())->count(),
            'next' => $query()->orderBy('starts_at')->limit(6)->get()->map(People::brief(...)),
        ];
    }

    /**
     * @param  array<int, string>  $states
     * @return array<string, int>
     */
    private function counts(Builder $query, array $states): array
    {
        $counts = $query->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return collect($states)->mapWithKeys(fn (string $state) => [$state => (int) $counts->get($state)])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function latest(string $channel): array
    {
        return AuditLog::query()->where('channel', $channel)->orderByDesc('created_at')->orderByDesc('id')->limit(6)->get()
            ->map(LogController::row(...))->all();
    }

    /**
     * Sambungan yang gagal dalam ujian terakhir, dan yang kuncinya sudah lama.
     *
     * @return array{failed: array<int, string>, old: array<int, string>}
     */
    private function connections(): array
    {
        $settings = app(Settings::class);

        return [
            'failed' => array_values(array_filter(array_keys(Settings::SECRETS), fn (string $service) => $settings->status($service)['state'] === 'failed')),
            'old' => array_keys(array_filter($settings->dueAt(), fn (CarbonImmutable $due) => $due->isPast())),
        ];
    }

    /**
     * Perkara yang mesti siap sebelum sistem dibuka kepada pelanggan.
     *
     * @return array<int, array{key: string, done: bool, link: string}>
     */
    private function setup(bool $hasCards): array
    {
        $company = collect(['company', 'ssm', 'address', 'email', 'whatsapp'])->every(fn (string $key) => filled(config("site.$key")));

        $ok = fn (string $service) => app(Settings::class)->status($service)['state'] === 'connected';

        return [
            ['key' => 'cards', 'done' => $hasCards, 'link' => 'cards'],
            ['key' => 'company', 'done' => $company, 'link' => 'settings'],
            ['key' => 'https', 'done' => str_starts_with((string) config('app.url'), 'https://'), 'link' => 'settings'],
            ['key' => 'email', 'done' => $ok('smtp'), 'link' => 'integrations?tab=smtp'],
            ['key' => 'chip', 'done' => $ok('chip'), 'link' => 'integrations?tab=chip'],
            ['key' => 'storage', 'done' => $ok('r2'), 'link' => 'integrations?tab=r2'],
        ];
    }
}
