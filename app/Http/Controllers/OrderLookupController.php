<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Notifications\OrderLinks;
use App\Support\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;

/**
 * Semakan tempahan. Halaman ini tidak pernah memaparkan tempahan: pautannya dihantar ke e-mel pada tempahan itu,
 * dan jawapannya sama sama ada butiran itu betul atau salah, supaya tempahan orang lain tidak boleh diteka.
 */
class OrderLookupController extends Controller
{
    /** E-mel yang dihantar kepada satu pelanggan setiap jam, supaya borang ini tidak boleh membanjiri peti masuknya. */
    private const LIMIT = 3;

    public function show(Request $request): Response
    {
        return $this->page(sent: $request->boolean('sent'));
    }

    public function send(Request $request): Response|RedirectResponse
    {
        abort_unless(Post::ready(), 404);
        $text = fn (string $field) => is_string($request->input($field)) ? trim($request->input($field)) : '';
        $input = ['email' => mb_strtolower($text('email')), 'number' => $text('number')];
        $form = Validator::make($input, [
            'email' => ['required', 'email', 'max:255'],
            'number' => ['nullable', function (string $field, string $value, callable $fail) {
                if (Order::idFrom($value) === null) {
                    $fail(__('lookup.error.number'));
                }
            }],
        ], ['email' => __('akaun.error.email')]);

        if ($form->fails()) {
            return $this->page($input, $form->errors())->setStatusCode(422);
        }

        // Dihantar selepas jawapan, supaya masa menunggu juga tidak membezakan e-mel yang wujud.
        defer(fn () => $this->mail($input['email'], $input['number']));

        return redirect()->to(lroute('semak-tempahan').'?sent=1', 303);
    }

    private function mail(string $email, string $number): void
    {
        $customer = Customer::query()->where('email', $email)->first();
        $orders = $customer?->orders()->with('event')->when($number !== '', fn ($orders) => $orders->whereKey(Order::idFrom($number)))->latest('id')->get();

        if (! $orders?->isNotEmpty()) {
            return;
        }

        // Dikira sebelum dihantar, supaya permintaan serentak tidak melepasi had. E-mel yang gagal tidak dikira.
        $key = "order-lookup:$customer->id";

        if (RateLimiter::hit($key, 60 * 60) > self::LIMIT || ! Post::send($customer, new OrderLinks($orders))) {
            RateLimiter::decrement($key, 60 * 60);
        }
    }

    /**
     * @param  array<string, string>  $values
     */
    private function page(array $values = [], MessageBag $errors = new MessageBag, bool $sent = false): Response
    {
        return response()->view('marketing.find-order', ['values' => $values, 'errors' => $errors, 'sent' => $sent, 'mail' => Post::ready()]);
    }
}
