<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\MailRecord;
use App\Models\Staff;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/**
 * Semua e-mel keluar melalui kelas ini, terus kepada pelayan SMTP dan tanpa queue. Kegagalan pelayan e-mel tidak boleh
 * menggagalkan kerja yang sudah disimpan, jadi ia direkodkan dalam Logs, tab Emails.
 */
class Post
{
    public static function ready(): bool
    {
        return app()->runningUnitTests() || config('mail.default') === 'smtp';
    }

    /**
     * @param  object{email: ?string}  $to  Model dengan Notifiable
     */
    public static function send(object $to, Notification $message): bool
    {
        if (! $to->email) {
            return false;
        }

        $kind = Str::snake(class_basename($message));
        $customer = $to instanceof Customer ? $to->id : ($to instanceof Staff ? null : $to->customer_id);

        if (! self::ready()) {
            self::record($kind, $to->email, MailRecord::OFF, customer: $customer);

            return false;
        }

        try {
            $to->notify($message);
        } catch (Throwable $error) {
            report($error);
            [$detail, $reason] = IntegrationTester::explain($error);
            self::record($kind, $to->email, MailRecord::FAILED, $detail, $reason, $customer);

            return false;
        }

        self::record($kind, $to->email, MailRecord::SENT, customer: $customer);

        return true;
    }

    /**
     * Rekod yang gagal disimpan tidak boleh mengubah keputusan hantaran.
     */
    public static function record(string $kind, string $email, string $status, ?string $detail = null, ?string $reason = null, ?int $customer = null): void
    {
        rescue(fn () => MailRecord::query()->create([
            'kind' => $kind, 'email' => $email, 'status' => $status, 'detail' => $detail, 'reason' => $reason,
            'customer_id' => $customer, 'staff_id' => Auth::guard('staff')->id(),
        ]));
    }
}
