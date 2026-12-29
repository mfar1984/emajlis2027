<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Halaman maklumat: hubungi, korporat, rakan niaga dan polisi. Teks polisi berada dalam lang/{bahasa}/polisi.php.
 */
class PageController extends Controller
{
    /** Tarikh teks polisi terakhir diubah. Kemas kini apabila maksudnya berubah. */
    private const POLICY_DATE = '2026-12-29';

    public function contact(): View
    {
        return view('marketing.contact');
    }

    public function corporate(): View
    {
        return view('marketing.corporate');
    }

    public function partners(): View
    {
        return view('marketing.partners');
    }

    public function policy(string $policy): View
    {
        // Nombor datang daripada tetapan yang sama seperti sistem, supaya polisi tidak bercanggah dengannya.
        $values = [
            'name' => config('site.name'),
            'company' => config('site.company') ?: __('footer.todo.company'),
            'order_days' => config('site.order_days'),
            'refund_days' => config('site.refund_days'),
            'claim_days' => config('site.claim_days'),
            'late_days' => config('site.camera.late_days'),
            'grace_days' => config('site.album.grace', 30),
            'voices' => config('site.camera.voices'),
            'seconds' => config('site.camera.seconds'),
            'most' => number_format(config('site.camera.most')),
            'terms_url' => lroute('terma-syarat'),
            'privacy_url' => lroute('polisi-privasi'),
            'refund_url' => lroute('polisi-bayaran-balik'),
            'contact_url' => lroute('hubungi'),
            'ticket_url' => lroute('tiket'),
        ];

        return view('marketing.policy', ['policy' => __("polisi.$policy", $values), 'date' => self::POLICY_DATE]);
    }
}
