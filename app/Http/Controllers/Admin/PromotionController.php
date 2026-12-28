<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Promotion;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kod diskaun, dan ganjaran bagi kod yang dikongsi oleh pelanggan atau rakan niaga.
 */
class PromotionController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = $request->query('tab') === 'referrals' ? 'referrals' : 'codes';
        $text = trim((string) $request->string('q'));
        $page = $this->of($tab)
            ->when($text, fn (Builder $query) => $query->whereAny(['code', 'partner'], 'like', "%$text%"))
            ->withCount(['uses', 'earning', 'orders'])->withSum('earning', 'reward')->withSum('payouts', 'amount')
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return Inertia::render('Promotions', [
            'tab' => $tab,
            'query' => $text,
            'counts' => ['codes' => $this->of('codes')->count(), 'referrals' => $this->of('referrals')->count()],
            'promotions' => Paging::of($page, fn (Promotion $promotion) => [
                ...$promotion->only(['id', 'code', 'kind', 'value', 'applies_to', 'occasion', 'max_uses', 'once', 'active', 'partner_kind', 'partner', 'reward']),
                'event' => $promotion->occasion ? __("occasions.$promotion->occasion") : null,
                'starts_on' => $promotion->starts_on?->toDateString(),
                'ends_on' => $promotion->ends_on?->toDateString(),
                'state' => $promotion->state($promotion->uses_count),
                'uses' => $promotion->uses_count,
                'earning' => $promotion->earning_count,
                'owed' => max(0, (int) $promotion->earning_sum_reward - (int) $promotion->payouts_sum_amount),
                'paid' => (int) $promotion->payouts_sum_amount,
                // Kod yang pernah digunakan kekal sebagai rekod tempahan itu.
                'locked' => $promotion->orders_count > 0,
            ]),
            'occasions' => collect(config('site.occasions'))->map(fn (array $group, string $key) => [
                'key' => $key,
                'name' => __("occasions.$key"),
                'items' => array_map(fn (string $item) => ['key' => $item, 'name' => __("occasions.$item")], array_keys($group['items'])),
            ])->values(),
            'days' => config('site.order_days'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $promotion = Promotion::query()->create($this->data($request));
        Audit::activity('promotion_created', $promotion->code, Audit::diff([], array_filter($this->facts($promotion), fn (mixed $value) => $value !== null)));
        Inertia::flash('done', 'saved');

        return back();
    }

    public function update(Request $request, Promotion $promotion): RedirectResponse
    {
        $before = $this->facts($promotion);
        $promotion->update($this->data($request, $promotion));

        if ($changes = Audit::diff($before, $this->facts($promotion))) {
            Audit::activity('promotion_updated', $promotion->code, $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function destroy(Promotion $promotion): RedirectResponse
    {
        if ($promotion->orders()->exists() || $promotion->payouts()->exists()) {
            throw ValidationException::withMessages(['record' => __('admin.promotions.keep')]);
        }

        $promotion->delete();
        Audit::activity('promotion_deleted', $promotion->code);
        Inertia::flash('done', 'deleted');

        return back();
    }

    /**
     * Rekod ganjaran yang sudah dibayar sendiri kepada pemilik kod.
     */
    public function payout(Request $request, Promotion $promotion): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'], 'reference' => ['nullable', 'string', 'max:120'], 'paid' => ['required', 'integer']]);
        $amount = (int) round($data['amount'] * 100);

        DB::transaction(function () use ($request, $promotion, $data, $amount) {
            Promotion::query()->lockForUpdate()->findOrFail($promotion->id);

            // Borang yang dihantar dua kali, atau rekod oleh staf lain sementara borang ini terbuka.
            if ((int) $data['paid'] !== (int) $promotion->payouts()->sum('amount')) {
                throw ValidationException::withMessages(['amount' => __('admin.promotions.already')]);
            }

            if ($amount > (int) $promotion->earning()->sum('reward') - (int) $promotion->payouts()->sum('amount')) {
                throw ValidationException::withMessages(['amount' => __('admin.promotions.too_much')]);
            }

            $promotion->payouts()->create(['staff_id' => $request->user('staff')->id, 'amount' => $amount, 'reference' => $data['reference'] ?? null]);
        });

        Audit::activity('promotion_rewarded', $promotion->partner, Audit::diff([], ['amount' => 'RM'.$amount / 100, 'code' => $promotion->code]));
        Inertia::flash('done', 'saved');

        return back();
    }

    /**
     * @return Builder<Promotion>
     */
    private function of(string $tab): Builder
    {
        return Promotion::query()->whereNull('partner_kind', not: $tab === 'referrals');
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Request $request, ?Promotion $promotion = null): array
    {
        $request->merge(['code' => Promotion::normalise($request->string('code'))]);
        $used = $promotion?->orders()->exists();
        $occasions = collect(config('site.occasions'))->flatMap(fn (array $group, string $key) => [$key, ...array_keys($group['items'])]);

        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique('promotions')->ignore($promotion), ...$used ? [Rule::in([$promotion->code])] : []],
            'kind' => ['required', Rule::in(Promotion::KINDS)],
            'value' => ['required', 'numeric', ...$request->input('kind') === Promotion::PERCENT ? ['integer', 'between:1,100'] : ['decimal:0,2', 'between:1,99999']],
            'applies_to' => ['required', Rule::in(Promotion::APPLIES)],
            'occasion' => ['nullable', Rule::in($occasions)],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...$request->filled('starts_on') ? ['after_or_equal:starts_on'] : []],
            'max_uses' => ['nullable', 'integer', 'between:1,1000000'],
            'once' => ['required', 'boolean'],
            'active' => ['required', 'boolean'],
            // Kod biasa dan kod rujukan tidak bertukar jenis selepas dicipta.
            'partner_kind' => ['nullable', Rule::in(Promotion::PARTNERS), ...$promotion ? [$promotion->partner_kind ? 'required' : 'prohibited'] : []],
            'partner' => ['nullable', 'required_with:partner_kind', 'string', 'max:80'],
            'reward' => ['nullable', 'required_with:partner_kind', 'numeric', 'decimal:0,2', 'between:0,99999'],
        ], ['code.regex' => __('admin.promotions.code_format'), 'code.in' => __('admin.promotions.code_used'), 'code.unique' => __('admin.promotions.code_taken')]);

        $sen = fn (mixed $ringgit) => (int) round($ringgit * 100);
        $referral = filled($data['partner_kind'] ?? null);

        return [
            ...$data,
            'value' => $data['kind'] === Promotion::PERCENT ? (int) $data['value'] : $sen($data['value']),
            'max_uses' => isset($data['max_uses']) ? (int) $data['max_uses'] : null,
            'once' => (bool) $data['once'],
            'active' => (bool) $data['active'],
            'partner' => $referral ? $data['partner'] : null,
            'reward' => $referral ? $sen($data['reward']) : 0,
        ];
    }

    /**
     * Keadaan kod dalam bentuk yang dibaca pada halaman Logs.
     *
     * @return array<string, mixed>
     */
    private function facts(Promotion $promotion): array
    {
        return [
            'code' => $promotion->code,
            'offer' => $promotion->kind === Promotion::PERCENT ? "$promotion->value%" : 'RM'.$promotion->value / 100,
            'applies_to' => $promotion->applies_to,
            'occasion' => $promotion->occasion ? __("occasions.$promotion->occasion") : null,
            'starts_on' => $promotion->starts_on?->toDateString(),
            'ends_on' => $promotion->ends_on?->toDateString(),
            'max_uses' => $promotion->max_uses,
            'once' => $promotion->once,
            'active' => $promotion->active,
            'partner' => $promotion->partner,
            'reward' => $promotion->partner_kind ? 'RM'.$promotion->reward / 100 : null,
        ];
    }
}
