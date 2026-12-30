<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Event;
use App\Models\MailRecord;
use App\Models\Payment;
use App\Notifications\CustomerLink;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\EmailVerification;
use App\Support\People;
use App\Support\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Customers', [
            'tab' => $this->tab($request),
            'query' => (string) $request->string('q'),
            'counts' => ['all' => Customer::query()->count(), 'blocked' => Customer::query()->whereNotNull('blocked_at')->count()],
            'customers' => Paging::of($this->query($request)->with(['events' => fn ($events) => $events->latest('id')])->paginate(50)->withQueryString(), fn (Customer $customer) => [
                ...People::contact($customer),
                'event' => $customer->events->first()?->name,
                'events' => $customer->events->count(),
                'spent' => $this->spent($customer),
                'joined' => $customer->created_at->toIso8601String(),
                'blocked' => $customer->blocked_at !== null,
            ]),
            'locales' => $this->locales(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Audit::security('customers_exported', $this->tab($request));

        return Csv::download('customers', ['name', 'email', 'phone', 'language', 'events', 'spent_rm', 'joined', 'blocked'],
            $this->query($request)->withCount('events')->lazy(500)->map(fn (Customer $customer) => [
                $customer->name, $customer->email, $customer->phone, $customer->locale, $customer->events_count, $this->spent($customer) / 100,
                Csv::time($customer->created_at), $customer->blocked_at ? 'yes' : '',
            ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = Customer::query()->create(People::customer($request));
        Audit::activity('customer_created', $customer->name);
        Inertia::flash('done', 'saved');

        return to_route('admin.customers.show', $customer);
    }

    public function show(Request $request, Customer $customer): Response
    {
        $staff = $request->user('staff');
        $this->sums($query = Customer::query()->whereKey($customer->id));

        return Inertia::render('Customer', [
            'customer' => [
                ...People::contact($customer),
                'note' => $customer->note,
                'verified' => $customer->email_verified_at !== null,
                'blocked' => $customer->blocked_at?->toIso8601String(),
                'joined' => $customer->created_at->toIso8601String(),
                'spent' => $this->spent($query->first()),
            ],
            'events' => $staff->allows('events.view') ? $customer->events()->orderByDesc('starts_at')->get()->map(fn (Event $event) => People::brief($event)) : null,
            'orders' => $staff->allows('orders.view') ? $customer->orders()->with(['customer', 'event', 'items'])->orderByDesc('id')->get()->map(OrderController::row(...)) : null,
            'tickets' => $staff->allows('tickets.view') ? $customer->tickets()->latest('last_at')->limit(10)->get()->map(TicketController::row(...)) : null,
            'mails' => $customer->hasMany(MailRecord::class)->with('staff')->latest('id')->limit(10)->get()->map->row(),
            'locales' => $this->locales(),
            'deletable' => ! $customer->events()->exists() && ! $customer->orders()->exists(),
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $fields = ['name', 'email', 'phone', 'locale', 'note'];
        $before = $customer->only($fields);
        $customer->update([...People::customer($request, $customer), ...$request->validate(['note' => ['nullable', 'string', 'max:2000']])]);

        if ($changes = Audit::diff($before, $customer->only($fields))) {
            Audit::activity('customer_updated', $customer->name, $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    /**
     * Pautan untuk menetapkan kata laluan, bagi pelanggan yang didaftarkan oleh staf atau yang terlupa kata laluan.
     */
    public function link(Customer $customer): RedirectResponse
    {
        if (! $customer->email) {
            throw ValidationException::withMessages(['customer' => __('admin.customers.link_needs_email')]);
        }

        $hours = config('admin.invitation_days') * 24;
        $url = $customer->issueLink($hours);
        Audit::security('link_created', $customer->name);
        Inertia::flash('link', ['url' => $url, 'name' => $customer->name, 'sent' => Post::send($customer, new CustomerLink($url, $hours)), 'mail' => Post::ready(), 'isNew' => $customer->password === null]);

        return back();
    }

    /**
     * Hantar pautan pengesahan bagi pihak pelanggan, sama seperti butang dalam dashboardnya.
     */
    public function sendVerification(Customer $customer): RedirectResponse
    {
        $result = match (true) {
            ! $customer->email, (bool) $customer->email_verified_at => 'changed',
            ! Post::ready() => 'off',
            default => EmailVerification::send($customer),
        };

        if ($result !== EmailVerification::SENT) {
            throw ValidationException::withMessages(['mail' => __("admin.customers.verify_send.$result")]);
        }

        Audit::activity('customer_verification_sent', $customer->name);
        Inertia::flash('done', 'verification_sent');

        return back();
    }

    /**
     * Staf menanda e-mel sebagai sah tanpa menghantar apa-apa, bagi pihak pelanggan, contohnya selepas bertanya melalui WhatsApp.
     */
    public function verify(Request $request, Customer $customer): RedirectResponse
    {
        // Alamat yang dilihat oleh staf mesti masih sama, kerana pelanggan boleh menukarnya pada bila-bila masa.
        if (! $customer->email || $request->input('email') !== $customer->email) {
            throw ValidationException::withMessages(['verify' => __('admin.customers.verify_changed')]);
        }

        if (! $customer->email_verified_at) {
            $customer->markEmailVerified();
            Audit::activity('customer_verified', $customer->name, [['field' => 'email', 'old' => null, 'new' => $customer->email]]);
        }

        Inertia::flash('done', 'verified');

        return back();
    }

    /**
     * Pelanggan yang disekat tidak boleh membuat tempahan baharu. Majlis yang sudah dibayar tidak terjejas.
     */
    public function block(Customer $customer): RedirectResponse
    {
        $customer->forceFill(['blocked_at' => $customer->blocked_at ? null : now()])->save();
        Audit::activity($customer->blocked_at ? 'customer_blocked' : 'customer_unblocked', $customer->name);
        Inertia::flash('done', $customer->blocked_at ? 'blocked' : 'unblocked');

        return back();
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        if ($customer->events()->exists() || $customer->orders()->exists()) {
            throw ValidationException::withMessages(['customer' => __('admin.customers.keep')]);
        }

        $customer->delete();
        Audit::activity('customer_deleted', $customer->name);
        Inertia::flash('done', 'deleted');

        return to_route('admin.customers');
    }

    private function tab(Request $request): string
    {
        return $request->query('tab') === 'blocked' ? 'blocked' : 'all';
    }

    /**
     * @return Builder<Customer>
     */
    private function query(Request $request): Builder
    {
        $text = trim((string) $request->string('q'));
        $query = Customer::query()
            ->when($this->tab($request) === 'blocked', fn (Builder $query) => $query->whereNotNull('blocked_at'))
            ->when($text, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereAny(['name', 'email', 'phone'], 'like', "%$text%")
                ->when(Customer::normalise($text), fn (Builder $query, string $phone) => $query->orWhere('phone', 'like', "%$phone%"))
                ->orWhereHas('events', fn (Builder $event) => $event->where('name', 'like', "%$text%"))))
            ->orderByDesc('id');
        $this->sums($query);

        return $query;
    }

    /**
     * @param  Builder<Customer>  $query
     */
    private function sums(Builder $query): void
    {
        $query->withSum(['payments as received' => fn (Builder $payments) => $payments->incoming()->where('payments.status', Payment::DONE)], 'amount')
            ->withSum(['payments as returned' => fn (Builder $payments) => $payments->refund()->where('payments.status', Payment::DONE)], 'amount');
    }

    private function spent(Customer $customer): int
    {
        return (int) $customer->received - (int) $customer->returned;
    }

    /**
     * @return array<string, string>
     */
    private function locales(): array
    {
        return array_map(fn (array $locale) => $locale['name'], config('site.locales'));
    }
}
