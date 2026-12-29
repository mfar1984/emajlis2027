<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\WebhookCall;
use App\Support\Audit;
use App\Support\Chip;
use App\Support\ChipWebhook;
use App\Support\Csv;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TransactionController extends Controller
{
    private const TABS = ['payments', 'refunds', 'webhook'];

    public function index(Request $request): Response
    {
        $tab = $this->tab($request);
        $page = $tab === 'webhook'
            ? WebhookCall::query()->with('order')->orderByDesc('updated_at')->orderByDesc('id')
            : $this->query($request)->with(['order.customer', 'staff']);

        return Inertia::render('Transactions', [
            'tab' => $tab,
            'query' => (string) $request->string('q'),
            'counts' => [
                'payments' => Payment::query()->incoming()->count(),
                'refunds' => Payment::query()->refund()->count(),
                'webhook' => WebhookCall::query()->where('status', WebhookCall::FAILED)->count(),
            ],
            'rows' => Paging::of($page->paginate(50)->withQueryString(), $tab === 'webhook' ? $this->call(...) : fn (Payment $payment) => [...self::row($payment), 'customer' => $payment->order->customer->name]),
            'webhook' => ['connected' => filled(config('services.chip.webhook_key')), 'byHand' => filled(config('services.chip.webhook_key')) && blank(config('services.chip.webhook_id')), 'chip' => app(Chip::class)->ready() && ! app(Chip::class)->simulated(), 'url' => route('chip.webhook')],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_if($this->tab($request) === 'webhook', 404);
        Audit::security('transactions_exported', $this->tab($request));

        return Csv::download($this->tab($request), ['reference', 'order', 'customer', 'provider', 'method', 'amount_rm', 'status', 'reason', 'created', 'completed', 'test'],
            $this->query($request)->with('order.customer')->lazy(500)->map(fn (Payment $payment) => [
                $payment->reference, $payment->order->number, $payment->order->customer->name, $payment->provider, $payment->method, $payment->amount / 100,
                $payment->status, $payment->reason, Csv::time($payment->created_at), Csv::time($payment->completed_at), $payment->is_test ? 'yes' : '',
            ]));
    }

    public function retry(WebhookCall $call, ChipWebhook $webhook): RedirectResponse
    {
        abort_unless($call->status === WebhookCall::FAILED, 404);
        $webhook->run($call);

        if ($call->status === WebhookCall::FAILED) {
            throw ValidationException::withMessages(['call' => $call->error]);
        }

        Audit::activity('webhook_retried', $call->event);
        Inertia::flash('done', 'checked');

        return back();
    }

    /**
     * Daftarkan alamat webhook dengan CHIP dan simpan kunci awamnya.
     */
    public function connect(Chip $chip, Settings $settings): RedirectResponse
    {
        abort_unless($chip->ready() && ! $chip->simulated(), 404);
        $url = route('chip.webhook');

        if (! str_starts_with($url, 'https://') || parse_url($url, PHP_URL_PORT)) {
            throw ValidationException::withMessages(['webhook' => __('admin.transactions.needs_https')]);
        }

        try {
            $old = config('services.chip.webhook_id');
            $webhook = $chip->createWebhook($url);
            $settings->save('chip_webhook', ['id' => $webhook['id'], 'key' => $webhook['public_key']]);

            if ($old) {
                rescue(fn () => $chip->removeWebhook($old));
            }
        } catch (Throwable $error) {
            report($error);
            throw ValidationException::withMessages(['webhook' => __('admin.orders.errors.chip')]);
        }

        Audit::security('webhook_connected', 'chip');
        Inertia::flash('done', 'webhook');

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'orderId' => $payment->order_id,
            'order' => $payment->order->number,
            'isRefund' => $payment->refund_of !== null,
            'provider' => $payment->provider,
            'reference' => $payment->reference,
            'status' => $payment->status,
            'amount' => $payment->amount,
            'method' => $payment->method,
            'reason' => $payment->reason,
            'detail' => $payment->detail,
            'staff' => $payment->staff?->name,
            'isTest' => $payment->is_test,
            'at' => ($payment->completed_at ?? $payment->created_at)->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function call(WebhookCall $call): array
    {
        return [
            'id' => $call->id,
            'event' => $call->event,
            'reference' => $call->reference,
            'orderId' => $call->order_id,
            'order' => $call->order?->number,
            'status' => $call->status,
            'attempts' => $call->attempts,
            'error' => $call->error,
            'at' => $call->updated_at->toIso8601String(),
        ];
    }

    private function tab(Request $request): string
    {
        return in_array($tab = $request->query('tab'), self::TABS, true) ? $tab : 'payments';
    }

    /**
     * @return Builder<Payment>
     */
    private function query(Request $request): Builder
    {
        return Payment::query()
            ->when($this->tab($request) === 'refunds', fn (Builder $query) => $query->refund(), fn (Builder $query) => $query->incoming())
            ->when(trim((string) $request->string('q')), fn (Builder $query, string $text) => $query
                ->where(fn (Builder $query) => $query->where('reference', 'like', "%$text%")->orWhereHas('order', fn (Builder $order) => $order->search($text))))
            ->orderByDesc('id');
    }
}
