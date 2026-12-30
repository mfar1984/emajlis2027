<?php

namespace App\Support;

use App\Notifications\TestEmail;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/**
 * Ujian sebenar bagi setiap sambungan, menggunakan butiran yang disimpan.
 */
class IntegrationTester
{
    /**
     * @param  string|null  $to  Penerima e-mel ujian. Tanpanya, SMTP hanya disemak dengan log masuk dan tiada e-mel dihantar
     * @return array{0: bool, 1: string|null, 2: string|null} Berjaya atau tidak, butiran ringkas daripada perkhidmatan itu, dan sebab SMTP gagal
     */
    public function run(string $service, ?string $to = null): array
    {
        try {
            return [true, match ($service) {
                'chip' => $this->chip(),
                'r2' => $this->r2(),
                'smtp' => $to ? $this->smtp($to) : $this->signIn(),
                'whatsapp' => $this->whatsapp(),
            }, null];
        } catch (Throwable $error) {
            return [false, Str::limit(self::withoutSecrets($service, $error->getMessage()), 240), $service === 'smtp' ? self::reason($error) : null];
        }
    }

    /**
     * Jawapan pelayan e-mel tanpa kata laluan, dan sebabnya.
     *
     * @return array{0: string, 1: string}
     */
    public static function explain(Throwable $error): array
    {
        return [Str::limit(self::withoutSecrets('smtp', $error->getMessage()), 240), self::reason($error)];
    }

    /**
     * Senarai kaedah bayaran memerlukan kunci dan brand yang betul, dan tidak mencipta sebarang bayaran.
     */
    private function chip(): string
    {
        $response = Http::withToken(config('services.chip.secret'))->acceptJson()->timeout(15)
            ->get(config('services.chip.url').'/payment_methods/', ['brand_id' => config('services.chip.brand_id'), 'currency' => 'MYR', 'amount' => 1000]);

        $this->check($response);

        $names = array_values((array) $response->json('names'));
        $methods = $names ?: (array) $response->json('available_payment_methods');

        if ($methods === []) {
            throw new RuntimeException('CHIP: no payment methods are active for this brand.');
        }

        return implode(', ', array_slice(array_filter($methods, 'is_string'), 0, 12));
    }

    /**
     * Tulis, baca dan padam satu fail kecil.
     */
    private function r2(): string
    {
        $disk = Storage::disk('r2');
        $path = 'ujian-sambungan/'.Str::uuid().'.txt';
        $disk->put($path, 'e-majlis');

        try {
            if ($disk->get($path) !== 'e-majlis') {
                throw new RuntimeException('R2: the test file could not be read back.');
            }
        } finally {
            $disk->delete($path);
        }

        return (string) config('filesystems.disks.r2.bucket');
    }

    private function smtp(string $to): string
    {
        Notification::route('mail', $to)->notify(new TestEmail);

        return $to;
    }

    /**
     * Log masuk ke pelayan e-mel, kemudian tutup. Panel menerangkan keputusan tanpa butiran ini sendiri.
     */
    private function signIn(): null
    {
        $transport = Mail::mailer('smtp')->getSymfonyTransport();

        if ($transport instanceof SmtpTransport) {
            $transport->start();
            $transport->stop();
        }

        return null;
    }

    /**
     * Punca kegagalan SMTP yang boleh dibaiki oleh staf. Penerangannya ada dalam admin.integrations.reasons.
     */
    private static function reason(Throwable $error): string
    {
        $message = strtolower($error->getMessage());
        $has = fn (string ...$words) => Str::contains($message, $words);

        return match (true) {
            $has('authenticat', 'code "535"', 'code "534"') => 'login',
            $has('getaddrinfo', 'name or service not known', 'no such host') => 'host',
            $has('certificate', 'ssl', 'tls', 'crypto') => 'tls',
            $has('refused', 'timed out', 'unreachable', 'could not be established') => 'port',
            $has('but got code "4', 'but got code "5') => 'refused',
            default => 'other',
        };
    }

    private function whatsapp(): string
    {
        $response = Http::withToken(config('services.whatsapp.token'))->acceptJson()->timeout(15)
            ->get(config('services.whatsapp.url').'/'.config('services.whatsapp.phone_id'), ['fields' => 'display_phone_number,verified_name']);

        $this->check($response);

        return trim($response->json('verified_name').', '.$response->json('display_phone_number'), ', ');
    }

    private function check(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $message = $response->json('error.message') ?? $response->json('__all__.0.message') ?? $response->json('__all__.message') ?? $response->reason();

        throw new RuntimeException('HTTP '.$response->status().': '.(is_string($message) ? $message : ''));
    }

    private static function withoutSecrets(string $service, string $message): string
    {
        $secret = (string) config(Settings::FIELDS[$service][Settings::SECRETS[$service]]);

        return $secret === '' ? $message : str_replace([$secret, base64_encode($secret)], '••••', $message);
    }
}
