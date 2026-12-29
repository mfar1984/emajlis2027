<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Rsvp;
use App\Support\Guests;
use App\Support\Invitation;
use App\Support\Seating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Senarai jemputan: satu keluarga satu jemputan, dan setiap ahli dinamakan.
 */
class GuestController extends Controller
{
    public function index(Event $event): View
    {
        $rows = $event->rsvps()->orderByDesc('answered_at')->orderByDesc('id')->get();

        return view('customer.guests', [
            'event' => $event,
            'totals' => Guests::totals($rows, $event),
            'rows' => $rows->map(fn (Rsvp $rsvp) => [
                ...$rsvp->only(['id', 'name', 'phone', 'reply', 'max', 'wish']),
                'state' => Guests::state($rsvp),
                'pax' => in_array($rsvp->reply, Rsvp::SEATED, true) ? $rsvp->pax : 0,
                'people' => $rsvp->reply === Rsvp::WAIT ? array_map(fn (array $person) => [...$person, 'coming' => true], $rsvp->everyone()) : $rsvp->everyone(),
                'table' => Seating::label($event, $rsvp),
                'url' => $rsvp->setRelation('event', $event)->url(),
                'save' => lroute('urus.tetamu.satu', ['event' => $event, 'rsvp' => $rsvp]),
                'send' => lroute('urus.tetamu.hantar', ['event' => $event, 'rsvp' => $rsvp]),
            ]),
        ]);
    }

    public function store(Request $request, Event $event): RedirectResponse
    {
        abort_if($event->rsvps()->count() >= Rsvp::FAMILIES, 422);
        $this->save($request, $event, $event->rsvps()->make());

        return back()->with('done', __('urus.guest.added'));
    }

    public function update(Request $request, Event $event, Rsvp $rsvp): RedirectResponse
    {
        $this->save($request, $event, $rsvp);

        return back()->with('done', __('urus.saved'));
    }

    public function destroy(Event $event, Rsvp $rsvp): RedirectResponse
    {
        $rsvp->delete();

        return back()->with('done', __('urus.guest.removed'));
    }

    /**
     * Buka WhatsApp dengan mesej dan pautan keluarga ini. Kami tidak menghantar apa-apa sendiri.
     */
    public function send(Event $event, Rsvp $rsvp, Invitation $invitation): RedirectResponse
    {
        abort_unless($event->active, 403);
        $reminder = $rsvp->sent_at && $rsvp->reply === Rsvp::WAIT;
        $rsvp->update(['sent_at' => now()]);
        $text = $invitation->message($event, $rsvp->setRelation('event', $event)->url(), $reminder);

        return redirect()->away("https://wa.me/$rsvp->phone?text=".rawurlencode($text));
    }

    public function limits(Request $request, Event $event): RedirectResponse
    {
        $coming = $event->coming();
        $event->update($request->validate([
            'guest_limit' => ['nullable', 'integer', 'between:'.max(1, $coming).',10000'],
            'open_max' => ['required', 'integer', 'between:1,'.Rsvp::MOST],
        ], ['guest_limit' => __('urus.limit.error', ['n' => max(1, $coming)]), 'open_max' => __('urus.max.error', ['n' => Rsvp::MOST])]));

        return back()->with('done', __('urus.saved'));
    }

    /**
     * Satu baris bagi setiap orang, untuk Excel atau Google Sheets.
     */
    public function export(Event $event): StreamedResponse
    {
        // Nama diisi oleh tetamu, jadi teks yang boleh dibaca sebagai formula dijadikan teks biasa.
        $safe = fn (?string $text) => preg_match('/^[=+\-@\t\r]/', (string) $text) ? "'$text" : (string) $text;

        return response()->streamDownload(function () use ($event, $safe) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\u{FEFF}");
            fputcsv($file, [__('urus.csv.family'), __('urus.csv.name'), __('urus.csv.reply'), __('urus.csv.table'), __('urus.csv.phone'), __('urus.csv.wish')], escape: '');

            foreach ($event->rsvps()->orderBy('name')->lazy() as $rsvp) {
                $people = $rsvp->everyone();
                $seating = $rsvp->seating();
                // Staf boleh merekod jumlah tanpa nama setiap orang.
                $unnamed = in_array($rsvp->reply, Rsvp::SEATED, true) ? $rsvp->pax - count(array_filter($people, fn (array $person) => $person['coming'])) : 0;

                foreach ([...$people, ...array_fill(0, max(0, $unnamed), ['name' => '', 'coming' => true])] as $i => $person) {
                    $state = in_array($rsvp->reply, Rsvp::SEATED, true) && ! $person['coming'] ? Rsvp::NO : Guests::state($rsvp);
                    $place = in_array($rsvp->reply, Rsvp::SEATED, true) && $person['coming'] ? array_shift($seating) : null;
                    fputcsv($file, [$safe($rsvp->name), $safe($person['name']), __("urus.state.$state"), $safe(Seating::name($event, $place['table'] ?? null)), $i ? '' : $rsvp->phone, $i ? '' : $safe($rsvp->wish)], escape: '');
                }
            }
        }, "tetamu-$event->slug.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function save(Request $request, Event $event, Rsvp $rsvp): void
    {
        $name = is_string($request->input('name')) ? trim($request->input('name')) : '';
        $rows = Guests::people($request->input('people'));
        // Baris pertama ialah wakil keluarga, dan namanya datang daripada medan Nama.
        $people = [['name' => $name, 'coming' => $request->boolean('lead', true)], ...$rows];
        $request->merge(['name' => $name, 'people' => $people, 'phone' => Customer::normalise(is_string($request->input('phone')) ? $request->input('phone') : null)]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'digits_between:9,15'],
            'max' => ['required', 'integer', 'between:1,'.Rsvp::MOST],
            'reply' => ['required', Rule::in(Rsvp::REPLIES)],
            'people' => ['array', 'max:'.max(1, (int) $request->input('max'))],
            'people.*.name' => ['string', 'max:80'],
        ], [
            'name' => __('urus.guest.error.name'), 'phone' => __('akaun.error.phone'), 'max' => __('urus.max.error', ['n' => Rsvp::MOST]),
            'people.max' => __('urus.guest.error.max'), 'people.*.name.max' => __('jemput.error.long'),
        ]);

        // Tiada seorang pun ditanda hadir bermaksud keluarga itu tidak hadir.
        $reply = in_array($data['reply'], Rsvp::SEATED, true) && ! array_filter(array_column($people, 'coming')) ? Rsvp::NO : $data['reply'];

        $rsvp->fill(['name' => $data['name'], 'phone' => $data['phone'], 'max' => $data['max']]);

        if (! $rsvp->exists || $reply !== $rsvp->reply || $people !== $rsvp->everyone()) {
            $rsvp->answer($reply, $people, $reply === Rsvp::WAIT ? null : ($rsvp->answered_at ?? now()));
        }

        if ($request->boolean('no_wish')) {
            $rsvp->wish = null;
        }

        $rsvp->save();
    }
}
