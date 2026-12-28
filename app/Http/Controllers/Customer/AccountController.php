<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Notifications\CustomerLink;
use App\Support\EmailVerification;
use App\Support\Firewall;
use App\Support\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Daftar, log masuk dan kata laluan pelanggan.
 */
class AccountController extends Controller
{
    private const RESET_HOURS = 2;

    /** Pautan yang dihantar kepada satu akaun setiap jam. Pautan terakhir kekal sah selepas had dicapai. */
    private const RESET_LIMIT = 3;

    /** Percubaan yang dibenarkan dan tempoh kunci dalam saat: satu e-mel dari satu IP, kemudian satu IP. */
    private const LIMITS = [[5, 15 * 60], [30, 60 * 60]];

    public function register(Request $request): View
    {
        return view('customer.register', ['draft' => Draft::read($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->clean($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('customers', 'email')],
            'phone' => ['required', 'digits_between:9,15'],
            'password' => ['required', 'string', Password::min(8), 'max:72'],
        ], [...$this->messages(), 'email.unique' => __('akaun.error.taken')]);

        $customer = new Customer([...collect($data)->except('password')->all(), 'locale' => app()->getLocale()]);
        $customer->forceFill(['password' => $data['password'], 'last_seen_at' => now()])->save();
        EmailVerification::sendLater($customer);

        return $this->enter($request, $customer);
    }

    public function login(Request $request): View
    {
        return view('customer.login', ['draft' => Draft::read($request)]);
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $this->clean($request);
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255'], 'password' => ['required', 'string', 'max:255']], $this->messages());
        $keys = ['customer-login:'.sha1($data['email'].'|'.$request->ip()), 'customer-login-ip:'.sha1((string) $request->ip())];

        foreach ($keys as $i => $key) {
            if (RateLimiter::tooManyAttempts($key, self::LIMITS[$i][0])) {
                throw ValidationException::withMessages(['email' => __('akaun.error.locked', ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))])])->status(429);
            }
        }

        // Pelanggan yang didaftarkan oleh staf belum ada kata laluan, jadi mereka tidak boleh masuk di sini.
        if (! Auth::guard('customer')->attempt($data, true)) {
            foreach ($keys as $i => $key) {
                // Pelanggan yang tersalah taip beberapa kali bukan serangan. Yang dikira ialah akaun yang sampai dikunci.
                if (RateLimiter::hit($key, self::LIMITS[$i][1]) === self::LIMITS[$i][0]) {
                    app(Firewall::class)->record($request, Firewall::PASSWORD);
                }
            }

            throw ValidationException::withMessages(['email' => __('akaun.error.login')]);
        }

        RateLimiter::clear($keys[0]);

        return $this->enter($request, Auth::guard('customer')->user());
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(lroute('home'));
    }

    public function forgot(): View
    {
        return view('customer.forgot', ['mail' => Post::ready()]);
    }

    /**
     * Jawapannya sama walaupun e-mel itu tiada akaun, supaya senarai pelanggan tidak boleh diteka.
     */
    public function sendLink(Request $request): RedirectResponse
    {
        abort_unless(Post::ready(), 404);
        $this->clean($request);
        $email = $request->validate(['email' => ['required', 'string', 'email', 'max:255']], $this->messages())['email'];

        if (($customer = Customer::query()->where('email', $email)->first()) && RateLimiter::attempt("customer-reset:$customer->id", self::RESET_LIMIT, fn () => true, 60 * 60)) {
            defer(fn () => Post::send($customer, new CustomerLink($customer->issueLink(self::RESET_HOURS, emailed: true), self::RESET_HOURS)));
        }

        return redirect()->to(lroute('lupa-kata-laluan'))->with('sent', true);
    }

    public function password(string $token): View
    {
        return view('customer.password', ['token' => $token, 'customer' => Customer::findByLink($token)]);
    }

    public function updatePassword(Request $request, string $token): RedirectResponse
    {
        if (! $customer = Customer::findByLink($token)) {
            return redirect()->to(lroute('kata-laluan', ['token' => $token]));
        }

        $data = $request->validate(['password' => ['required', 'string', Password::min(8), 'max:72']], $this->messages());

        if (! $customer->redeemLink($token, $data['password'])) {
            return redirect()->to(lroute('kata-laluan', ['token' => $token]));
        }

        return $this->enter($request, $customer);
    }

    public function settings(Request $request): View
    {
        return view('customer.settings', ['customer' => $request->user('customer')]);
    }

    /**
     * Kata laluan semasa diperlukan untuk menukar kata laluan atau e-mel, kerana kedua-duanya membuka akaun ini.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');
        $this->clean($request);
        $secure = $request->filled('new_password') || $request->input('email') !== (string) $customer->email;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('customers', 'email')->ignore($customer)],
            'phone' => ['required', 'digits_between:9,15'],
            'locale' => ['required', Rule::in([...array_keys(site_locales()), $customer->locale])],
            'password' => [Rule::requiredIf($secure), 'nullable', 'string', ...$secure ? ['current_password:customer'] : []],
            'new_password' => ['nullable', 'string', Password::min(8), 'max:72'],
        ], [...$this->messages(), 'email.unique' => __('akaun.error.used'), 'password' => __('akaun.error.current'), 'new_password' => __('akaun.error.password')]);

        // Borang lama yang masih terbuka tidak boleh membatalkan bahasa yang baru dipilih dari menu atas.
        $fields = ['name', 'email', 'phone', ...$data['locale'] === $request->input('locale_before') ? [] : ['locale']];
        $customer->fill(collect($data)->only($fields)->all());

        if ($data['new_password'] ?? null) {
            $customer->forceFill(['password' => $data['new_password'], 'remember_token' => Str::random(60)]);
        }

        $customer->save();
        Auth::guard('customer')->login($customer, true);

        if ($customer->wasChanged('email')) {
            EmailVerification::sendLater($customer);
        }

        return redirect()->to(lroute('akaun', [], $customer->preferredLocale()))->with('done', __('urus.saved', locale: $customer->preferredLocale()));
    }

    /**
     * Bahasa dashboard dan e-mel, ditukar terus dari menu atas.
     */
    public function language(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');
        $customer->update($request->validate(['locale' => ['required', Rule::in(array_keys(site_locales()))]]));

        return redirect()->to(lroute('majlis', [], $customer->preferredLocale()));
    }

    /**
     * Sambung semula tempahan yang sedang dibuat, jika ada.
     */
    private function enter(Request $request, Customer $customer): RedirectResponse
    {
        Auth::guard('customer')->login($customer, true);
        $request->session()->regenerate();

        return redirect()->intended(lroute(Draft::read($request) ? 'tempah.pakej' : 'majlis', [], $customer->preferredLocale()));
    }

    private function clean(Request $request): void
    {
        $text = fn (string $field) => is_string($request->input($field)) ? $request->input($field) : null;
        $request->merge(['email' => mb_strtolower(trim((string) $text('email'))), 'phone' => Customer::normalise($text('phone'))]);
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return collect(['name', 'email', 'phone', 'password'])->mapWithKeys(fn (string $field) => [$field => __("akaun.error.$field")])->all();
    }
}
