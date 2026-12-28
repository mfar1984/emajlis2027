<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\EmailVerification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pengesahan e-mel pelanggan: hantar pautan, dan halaman yang dibuka daripada e-mel itu.
 */
class VerificationController extends Controller
{
    public function send(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');

        if (! EmailVerification::needed($customer)) {
            return back(fallback: lroute('majlis'));
        }

        $result = EmailVerification::send($customer);

        return back(fallback: lroute('majlis'))->with($result === EmailVerification::SENT ? 'done' : 'verify_error', __("sah.$result", ['email' => $customer->email]));
    }

    /**
     * Jika pelanggan sudah log masuk pada peranti ini, e-melnya terus disahkan. Jika tidak, satu butang perlu ditekan,
     * kerana penapis e-mel sering membuka setiap pautan sebelum penerimanya.
     */
    public function show(Request $request, string $token): View
    {
        $customer = Customer::findByVerification($token);

        if ($customer && ! $customer->email_verified_at && $request->user('customer')?->is($customer)) {
            $customer->markEmailVerified();
        }

        return $this->page($request, $token, $customer);
    }

    public function confirm(Request $request, string $token): RedirectResponse
    {
        Customer::findByVerification($token)?->markEmailVerified();

        return redirect()->to(lroute('sah-emel', ['token' => $token]));
    }

    private function page(Request $request, string $token, ?Customer $customer): View
    {
        return view('customer.verify', [
            'token' => $token,
            'customer' => $customer,
            'state' => match (true) {
                ! $customer => 'old',
                (bool) $customer->email_verified_at => 'done',
                default => 'ask',
            },
            'inside' => $request->user('customer') !== null,
        ]);
    }
}
