<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * Semakan sambungan tanpa menghantar e-mel atau bayaran, dari Integrations dan setiap hari melalui cron.
 */
class ConnectionCheck
{
    private const TRIES = 3;

    public function __construct(private readonly Settings $settings, private readonly IntegrationTester $tester) {}

    /**
     * @param  array<int, string>  $services
     * @return array<string, bool> Perkhidmatan yang ada kunci => berjaya atau tidak
     */
    public function run(array $services, int $tries = 1): array
    {
        $results = [];

        foreach ($services as $service) {
            if (! $this->settings->hasSecret($service)) {
                continue;
            }

            for ($try = 1; $try <= $tries; $try++) {
                [$ok, $detail, $reason] = $this->tester->run($service);

                if ($ok || $try === $tries) {
                    break;
                }

                Sleep::for(5)->seconds();
            }

            $this->settings->recordTest($service, $ok, $detail, $reason);
            $results[$service] = $ok;
        }

        return $results;
    }

    /**
     * Dicuba beberapa kali kerana satu gangguan rangkaian bukan masalah kunci, dan R2 yang gagal mengalihkan gambar baharu ke pelayan ini.
     * E-mel hanya dihantar apabila sambungan yang tadinya berfungsi mula gagal, bukan setiap hari.
     */
    public function daily(): void
    {
        if (config('admin.keys.daily_check')) {
            $services = array_keys(Settings::SECRETS);
            $before = collect($services)->mapWithKeys(fn (string $service) => [$service => $this->settings->status($service)['state']]);

            foreach ($this->run($services, self::TRIES) as $service => $ok) {
                if (! $ok && $before[$service] !== 'failed') {
                    Audit::security('integration_tested', $service, status: 'bad');
                    StaffAlert::send('connection', ['service' => $service], "/integrations?tab=$service");
                }
            }
        }

        foreach ($this->settings->dueAt() as $service => $due) {
            if ($due->isPast() && Cache::add("key-reminder:$service", true, now()->addDays(30))) {
                StaffAlert::send('old_key', ['service' => $service, 'months' => config('admin.keys.remind_months')], "/integrations?tab=$service");
            }
        }
    }
}
