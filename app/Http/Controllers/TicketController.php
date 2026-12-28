<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Ticket;
use App\Notifications\TicketReceived;
use App\Support\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;

/**
 * Borang tiket di laman hadapan. Halaman ini tanpa sesi, jadi ralat borang dipaparkan terus dan bukan melalui flash.
 */
class TicketController extends Controller
{
    public function create(Request $request): Response
    {
        return $this->form(['kind' => $request->query('for') === 'corporate' ? Ticket::CORPORATE : Ticket::SUPPORT], new MessageBag, $request->boolean('sent'));
    }

    public function store(Request $request): Response|RedirectResponse
    {
        $input = $request->only(['kind', 'name', 'email', 'phone', 'subject', 'body']);
        $done = redirect()->to(lroute('tiket').'?sent=1', 303);

        // Medan tersembunyi: orang tidak nampak, robot mengisinya.
        if ($request->filled('laman')) {
            return $done;
        }

        $form = Validator::make([...$input, 'phone' => Customer::normalise(is_string($input['phone'] ?? null) ? $input['phone'] : null)], [
            'kind' => ['required', Rule::in(Ticket::KINDS)],
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'digits_between:9,15'],
            'subject' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:4000'],
        ]);

        if ($form->fails()) {
            return $this->form(array_filter($input, is_string(...)), $form->errors())->setStatusCode(422);
        }

        $data = $form->validated();

        if ($this->isFirst($data)) {
            $ticket = Ticket::open([
                ...collect($data)->except('body'),
                'locale' => app()->getLocale(),
                'customer_id' => Customer::query()->where('email', mb_strtolower($data['email']))->value('id'),
            ], $data['body']);
            defer(fn () => Post::send($ticket, new TicketReceived));
        }

        return $done;
    }

    public function show(Request $request, string $token): Response
    {
        return $this->thread($this->find($token), new MessageBag, sent: $request->boolean('sent'));
    }

    public function reply(Request $request, string $token): Response|RedirectResponse
    {
        $ticket = $this->find($token);
        $form = Validator::make($request->only('body'), ['body' => ['required', 'string', 'max:4000']]);

        if ($form->fails()) {
            return $this->thread($ticket, $form->errors(), is_string($request->input('body')) ? $request->input('body') : '')->setStatusCode(422);
        }

        ['body' => $body] = $form->validated();

        if ($this->isFirst([$ticket->id, $body])) {
            $ticket->receive($body);
        }

        return redirect()->to(lroute('tiket.papar', ['token' => $token]).'?sent=1#latest', 303);
    }

    private function find(string $token): Ticket
    {
        return Ticket::query()->where('token', $token)->firstOrFail();
    }

    /**
     * Butang yang ditekan dua kali tidak membuat dua mesej.
     *
     * @param  array<int|string, mixed>  $data
     */
    private function isFirst(array $data): bool
    {
        return Cache::add('ticket-'.hash('sha256', json_encode($data)), true, 120);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function form(array $values, MessageBag $errors, bool $sent = false): Response
    {
        return response()->view('marketing.ticket', ['values' => $values, 'errors' => $errors, 'sent' => $sent, 'mail' => Post::ready()]);
    }

    private function thread(Ticket $ticket, MessageBag $errors, string $body = '', bool $sent = false): Response
    {
        return response()->view('marketing.ticket-thread', [
            'ticket' => $ticket, 'messages' => $ticket->messages()->oldest('id')->get(), 'errors' => $errors, 'body' => $body, 'sent' => $sent,
        ])->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
