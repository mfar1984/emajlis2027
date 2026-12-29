<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Rsvp;
use App\Support\Guests;
use App\Support\Invitation;
use App\Support\Seating;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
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
    public function index(Event $event, Invitation $invitation): View
    {
        $rows = $event->rsvps()->orderByDesc('answered_at')->orderByDesc('id')->get();

        return view('customer.guests', [
            'event' => $event,
            'design' => $invitation->design($event),
            'content' => $invitation->content($event),
            'rows' => $rows->map(fn (Rsvp $rsvp) => $this->row($event, $rsvp)),
            // Pautan sebenar setiap keluarga dimasukkan di pelayar, supaya mesej boleh dilihat sebelum dihantar.
            'messages' => ['unsent' => $invitation->message($event, ':url'), 'wait' => $invitation->message($event, ':url', true)],
        ]);
    }

    public function store(Request $request, Event $event): JsonResponse|RedirectResponse
    {
        abort_if($event->rsvps()->count() >= Rsvp::FAMILIES, 422, __('urus.guest.full', ['n' => Rsvp::FAMILIES]));
        $this->save($request, $event, $rsvp = $event->rsvps()->make());

        return $this->answer($request, __('urus.guest.added'), $this->row($event, $rsvp));
    }

    public function update(Request $request, Event $event, Rsvp $rsvp): JsonResponse|RedirectResponse
    {
        $this->save($request, $event, $rsvp);

        return $this->answer($request, __('urus.saved'), $this->row($event, $rsvp));
    }

    public function destroy(Request $request, Event $event, Rsvp $rsvp): JsonResponse|RedirectResponse
    {
        $rsvp->delete();

        return $this->answer($request, __('urus.guest.removed'));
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

    /**
     * Satu keluarga seperti yang dilukis dalam senarai. Jumlah di atas halaman dikira semula daripada baris ini.
     *
     * @return array<string, mixed>
     */
    private function row(Event $event, Rsvp $rsvp): array
    {
        $ago = fn (?CarbonInterface $at) => $at?->locale(app()->getLocale())->diffForHumans(['options' => CarbonInterface::JUST_NOW]);
        $waiting = $rsvp->reply === Rsvp::WAIT;

        return [
            ...$rsvp->only(['id', 'name', 'phone', 'reply', 'max', 'wish']),
            'state' => Guests::state($rsvp),
            'pax' => in_array($rsvp->reply, Rsvp::SEATED, true) ? $rsvp->pax : 0,
            'people' => $waiting ? array_map(fn (array $person) => [...$person, 'coming' => true], $rsvp->everyone()) : $rsvp->everyone(),
            'table' => Seating::label($event, $rsvp),
            'unseated' => $rsvp->reply === Rsvp::YES ? $rsvp->unseated() : 0,
            'sent' => $waiting ? $ago($rsvp->sent_at) : null,
            'days' => $waiting && $rsvp->sent_at ? (int) $rsvp->sent_at->diffInDays(now()) : 0,
            'answered' => $waiting ? null : $ago($rsvp->answered_at),
            'url' => $rsvp->setRelation('event', $event)->url(),
            'save' => lroute('urus.tetamu.satu', ['event' => $event, 'rsvp' => $rsvp]),
            'send' => lroute('urus.tetamu.hantar', ['event' => $event, 'rsvp' => $rsvp]),
        ];
    }

    /**
     * Halaman itu menyimpan tanpa dimuat semula, supaya carian dan tempat dalam senarai tidak hilang.
     *
     * @param  array<string, mixed>|null  $row
     */
    private function answer(Request $request, string $done, ?array $row = null): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() ? response()->json(['done' => $done, 'row' => $row]) : back()->with('done', $done);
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
