<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChipTest;
use App\Support\Audit;
use App\Support\IntegrationTester;
use App\Support\PaymentTester;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    private const TABS = ['chip', 'r2', 'smtp', 'whatsapp'];

    public function index(Request $request, Settings $settings): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'chip';

        return Inertia::render('Integrations', [
            'tab' => $tab,
            'values' => $settings->values($tab),
            'hasSecret' => $settings->hasSecret($tab),
            'status' => $settings->status($tab),
            'sender' => $tab === 'smtp' ? config('mail.from.address') : null,
            'webhook' => $tab === 'chip' ? [
                'connected' => filled(config('services.chip.webhook_key')),
                'byHand' => filled(config('services.chip.webhook_key')) && blank(config('services.chip.webhook_id')),
                'url' => route('chip.webhook'),
            ] : null,
            'payment' => $tab === 'chip' ? $this->payment($request) : null,
            'states' => collect(self::TABS)->mapWithKeys(fn (string $service) => [$service => $settings->status($service)['state']]),
        ]);
    }

    public function update(Request $request, Settings $settings, string $service): RedirectResponse
    {
        $this->known($service);

        $secret = Settings::SECRETS[$service];
        $data = $request->validate([
            ...$this->rules($service),
            $secret => [$settings->hasSecret($service) ? 'nullable' : 'required', 'string', 'max:2000'],
        ]);

        if (blank($data[$secret] ?? null)) {
            unset($data[$secret]);

            // Tanpa ini, sesiapa yang boleh mengubah alamat pelayan boleh menghantar kata laluan yang disimpan ke pelayan mereka sendiri.
            if ($service === 'smtp' && $data !== Arr::only($settings->values('smtp'), array_keys($data))) {
                throw ValidationException::withMessages([$secret => __('admin.integrations.password_again')]);
            }
        }

        $chipSecret = config('services.chip.secret');
        $changes = $settings->save($service, $data);

        if ($changes) {
            Audit::security('integration_saved', $service, $changes);

            // Webhook milik akaun lama tidak berguna untuk akaun baharu.
            if ($service === 'chip') {
                $settings->forget('chip_webhook');
                app(PaymentTester::class)->forget($chipSecret);
            }
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function test(Request $request, Settings $settings, IntegrationTester $tester, string $service): RedirectResponse
    {
        $this->known($service);
        abort_unless($settings->hasSecret($service), 404);

        // E-mel ujian boleh dihantar ke mana-mana alamat, jadi penerimanya direkodkan dalam log.
        $to = $service === 'smtp' ? $request->validate(['to' => ['nullable', 'string', 'email', 'max:255']])['to'] ?? $request->user('staff')->email : null;
        [$ok, $detail, $reason] = $tester->run($service, (string) $to);

        $settings->recordTest($service, $ok, $detail, $reason);
        Audit::security('integration_tested', $service, $to ? [['field' => 'to', 'old' => null, 'new' => $to]] : [], status: $ok ? 'ok' : 'bad');
        Inertia::flash('done', $ok ? 'test_ok' : 'test_failed');

        return back();
    }

    /**
     * Kunci awam webhook yang dicipta sendiri dalam portal CHIP. Tanpa ID, panel ini tidak akan memadam webhook itu di CHIP.
     */
    public function webhook(Request $request, Settings $settings): RedirectResponse
    {
        abort_unless($settings->hasSecret('chip'), 404);
        $key = trim(str_replace(['\\n', '\/', "\r"], ["\n", '/', ''], $request->validate(['public_key' => ['required', 'string', 'max:4000']])['public_key']), " \n\"");

        if (! str_starts_with($key, '-----BEGIN PUBLIC KEY-----') || ! openssl_pkey_get_public($key)) {
            throw ValidationException::withMessages(['public_key' => __('admin.integrations.webhook.invalid')]);
        }

        $settings->save('chip_webhook', ['id' => null, 'key' => $key]);
        Audit::security('webhook_connected', 'chip');
        Inertia::flash('done', 'webhook');

        return back();
    }

    public function destroy(Settings $settings, string $service): RedirectResponse
    {
        $this->known($service);

        $chipSecret = config('services.chip.secret');
        $settings->forget($service);

        if ($service === 'chip') {
            $settings->forget('chip_webhook');
            app(PaymentTester::class)->forget($chipSecret);
        }

        Audit::security('integration_removed', $service, status: 'bad');
        Inertia::flash('done', 'disconnected');

        return back();
    }

    /**
     * Bayaran ujian yang dibuka melalui pautannya, atau yang terakhir.
     *
     * @return array<string, mixed>|null
     */
    private function payment(Request $request): ?array
    {
        $token = $request->string('payment')->toString();
        $test = ChipTest::query()->when($token, fn ($query) => $query->where('token', $token))->latest('id')->first();

        if (! $test) {
            return null;
        }

        $tester = app(PaymentTester::class);
        $error = $token ? $tester->check($test) : null;

        return [
            'open' => $token !== '',
            'amount' => $test->amount,
            'isTest' => $test->is_test,
            'status' => $test->status,
            'method' => $test->method,
            'detail' => $error ?? $test->detail,
            'webhook' => $tester->webhook($test),
            'url' => $request->user('staff')->allows('integrations.edit') ? $test->checkout_url : null,
            'at' => ($test->paid_at ?? $test->created_at)->toIso8601String(),
        ];
    }

    private function known(string $service): void
    {
        abort_unless(in_array($service, self::TABS, true), 404);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function rules(string $service): array
    {
        return match ($service) {
            'chip' => ['brand_id' => ['required', 'uuid']],
            'r2' => [
                'account_id' => ['required', 'regex:/^[0-9a-f]{32}$/'],
                'bucket' => ['required', 'regex:/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/'],
                'key' => ['required', 'alpha_num:ascii', 'max:128'],
            ],
            'smtp' => [
                'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
                'port' => ['required', 'integer:strict', 'between:1,65535'],
                'username' => ['required', 'string', 'max:255'],
            ],
            'whatsapp' => ['phone_id' => ['required', 'regex:/^\d{5,25}$/']],
        };
    }
}
