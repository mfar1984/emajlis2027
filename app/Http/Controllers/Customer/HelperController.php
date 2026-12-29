<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Event;
use App\Models\EventActivity;
use App\Models\EventHelper;
use App\Notifications\HelperInvite;
use App\Support\HallScreen;
use App\Support\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Urus bersama: pemilik menjemput pasangan atau keluarga, dan mereka menerimanya dengan akaun sendiri.
 */
class HelperController extends Controller
{
    public function index(Event $event): View
    {
        return view('customer.helpers', [
            'event' => $event,
            'helpers' => $event->helpers()->with('customer')->oldest('id')->get(),
            'activities' => $event->activities()->latest('updated_at')->latest('id')->limit(20)->get(),
            'mail' => Post::ready(),
        ]);
    }

    public function store(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::in(EventHelper::roles($event))],
        ], ['name' => __('urus.guest.error.name'), 'email' => __('akaun.error.email'), 'role' => __('bantu.error.role')]);

        $helper = DB::transaction(function () use ($event, $data) {
            Event::query()->lockForUpdate()->find($event->id);

            if ($event->helpers()->count() >= EventHelper::MOST) {
                throw ValidationException::withMessages(['name' => __('bantu.error.most', ['n' => EventHelper::MOST])]);
            }

            $helper = $event->helpers()->make($data);
            $helper->renew();

            return $helper;
        });
        EventActivity::record($event, $request->user('customer'), 'invited', $helper->name);

        return back()->with('done', Post::send($helper, new HelperInvite) ? __('bantu.sent', ['email' => $helper->email]) : __('bantu.ready'));
    }

    public function update(Request $request, Event $event, EventHelper $helper): RedirectResponse
    {
        $role = $request->validate(['role' => ['required', Rule::in(EventHelper::roles($event))]], ['role' => __('bantu.error.role')])['role'];
        $before = clone $helper;
        $helper->update(['role' => $role]);

        if (! $helper->may('screen')) {
            HallScreen::lostBy($event, $before);
        }

        if ($helper->wasChanged('role')) {
            EventActivity::record($event, $request->user('customer'), 'role', $helper->name);
        }

        return back()->with('done', __('urus.saved'));
    }

    public function renew(Event $event, EventHelper $helper): RedirectResponse
    {
        abort_if($helper->joined_at !== null, 404);
        $helper->renew();

        return back()->with('done', __('bantu.ready'));
    }

    public function destroy(Request $request, Event $event, EventHelper $helper): RedirectResponse
    {
        $helper->delete();
        EventActivity::record($event, $request->user('customer'), 'removed', $helper->name);

        HallScreen::lostBy($event, $helper);

        return back()->with('done', __('bantu.removed'));
    }

    /**
     * Pembantu berhenti membantu.
     */
    public function leave(Request $request, Event $event): RedirectResponse
    {
        $helper = $event->viewer ?? abort(404);
        $helper->delete();
        EventActivity::record($event, $request->user('customer'), 'left');
        HallScreen::lostBy($event, $helper);

        return redirect()->to(lroute('majlis'))->with('done', __('bantu.left'));
    }

    public function invitation(Request $request, string $token): Response|RedirectResponse
    {
        $helper = EventHelper::findByToken($token);
        $customer = $request->user('customer');

        if ($helper && ! $customer) {
            // Selepas log masuk atau mendaftar, kembali ke jemputan ini.
            redirect()->setIntendedUrl(lroute('jemputan', ['token' => $token]));
        }

        if ($helper && $customer && $this->joined($helper->event, $customer)) {
            return redirect()->to(lroute('urus', ['event' => $helper->event], $customer->preferredLocale()));
        }

        return response()->view('customer.invitation', ['helper' => $helper, 'token' => $token, 'customer' => $customer, 'own' => $helper && $helper->event->customer_id === $customer?->id], $helper ? 200 : 404);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $helper = EventHelper::findByToken($token);
        $customer = $request->user('customer');

        if (! $helper || $helper->event->customer_id === $customer->id || ! $helper->accept($customer)) {
            return redirect()->to(lroute('jemputan', ['token' => $token]));
        }

        EventActivity::record($helper->event, $customer, 'joined');

        return redirect()->to(lroute('urus', ['event' => $helper->event], $customer->preferredLocale()))->with('done', __('bantu.joined', locale: $customer->preferredLocale()));
    }

    private function joined(Event $event, Customer $customer): bool
    {
        return $event->helpers()->where('customer_id', $customer->id)->exists();
    }
}
