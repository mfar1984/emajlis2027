<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Tetapan yang diubah dalam panel admin. Nilainya disimpan dalam jadual settings dan
 * diletakkan di atas config semasa aplikasi bermula, jadi kod lain terus membaca config().
 */
class Settings
{
    /**
     * Kumpulan => medan => laluan config.
     */
    public const FIELDS = [
        'general' => ['name' => 'site.name', 'whatsapp' => 'site.whatsapp', 'tiktok' => 'site.tiktok', 'instagram' => 'site.instagram', 'facebook' => 'site.facebook', 'description' => 'site.description', 'maintenance' => 'site.maintenance', 'notice' => 'site.notice'],
        'images' => ['logo' => 'site.images.logo', 'icon' => 'site.images.icon', 'share' => 'site.images.share'],
        'company' => ['company' => 'site.company', 'ssm' => 'site.ssm', 'address' => 'site.address', 'email' => 'site.email', 'hours' => 'site.hours'],
        'languages' => ['default_locale' => 'admin.default_locale', 'site_locale' => 'site.default_locale', 'hidden_locales' => 'site.hidden_locales'],
        'albums' => ['delete_albums' => 'site.album.delete', 'album_grace' => 'site.album.grace'],
        'security' => [
            'require_two_factor' => 'admin.security.require_two_factor', 'login_attempts' => 'admin.security.login_attempts', 'lock_minutes' => 'admin.security.lock_minutes', 'idle_minutes' => 'admin.security.idle_minutes',
            'password_min' => 'admin.security.password_min', 'password_mixed' => 'admin.security.password_mixed', 'password_numbers' => 'admin.security.password_numbers', 'password_symbols' => 'admin.security.password_symbols',
        ],
        'keys' => ['confirm_password' => 'admin.keys.confirm_password', 'mail_changes' => 'admin.keys.mail_changes', 'daily_check' => 'admin.keys.daily_check', 'remind_months' => 'admin.keys.remind_months'],
        'attacks' => ['auto_block' => 'admin.attacks.auto_block', 'block_after' => 'admin.attacks.block_after', 'block_hours' => 'admin.attacks.block_hours', 'trap' => 'admin.attacks.trap', 'alarm' => 'admin.attacks.alarm'],
        'email' => ['from_name' => 'mail.from.name', 'from_address' => 'mail.from.address', 'reply_to' => 'mail.reply_to.address'],
        'packages' => [
            'basic_price' => 'site.plans.basic.price', 'basic_was' => 'site.plans.basic.was', 'basic_days' => 'site.plans.basic.days',
            'double_price' => 'site.plans.double.price', 'double_was' => 'site.plans.double.was', 'double_days' => 'site.plans.double.days',
            'corporate_price' => 'site.plans.corporate.price', 'corporate_was' => 'site.plans.corporate.was', 'corporate_days' => 'site.plans.corporate.days', 'corporate_events' => 'site.plans.corporate.events',
            'camera_price' => 'site.plans.camera.price', 'camera_was' => 'site.plans.camera.was', 'camera_days' => 'site.plans.camera.days', 'camera_on' => 'site.plans.camera.on',
            'camera_name_ms' => 'site.plans.camera.names.ms', 'camera_name_en' => 'site.plans.camera.names.en', 'camera_name_zh' => 'site.plans.camera.names.zh',
            'recommended' => 'site.recommended_plan',
        ],
        'addons' => [
            'hall_price' => 'site.addons.hall.price', 'hall_on' => 'site.addons.hall.on',
            'extend_price' => 'site.addons.extend.price', 'extend_on' => 'site.addons.extend.on',
            'print_price' => 'site.addons.print.price', 'print_on' => 'site.addons.print.on',
            'video_price' => 'site.addons.video.price', 'video_on' => 'site.addons.video.on',
        ],
        'filters' => ['tones' => 'site.tones'],
        'floor' => [
            'round_seats' => 'site.floor.round_seats', 'half_seats' => 'site.floor.half_seats', 'square_seats' => 'site.floor.square_seats', 'long_seats' => 'site.floor.long_seats',
            'markers' => 'site.floor.markers', 'seat_numbers' => 'site.floor.seat_numbers', 'lock_reserved' => 'site.floor.lock_reserved',
        ],
        'chip' => ['brand_id' => 'services.chip.brand_id', 'secret' => 'services.chip.secret'],
        'chip_webhook' => ['id' => 'services.chip.webhook_id', 'key' => 'services.chip.webhook_key'],
        'r2' => ['account_id' => 'filesystems.disks.r2.account_id', 'bucket' => 'filesystems.disks.r2.bucket', 'key' => 'filesystems.disks.r2.key', 'secret' => 'filesystems.disks.r2.secret'],
        'smtp' => ['host' => 'mail.mailers.smtp.host', 'port' => 'mail.mailers.smtp.port', 'username' => 'mail.mailers.smtp.username', 'password' => 'mail.mailers.smtp.password'],
        'whatsapp' => ['phone_id' => 'services.whatsapp.phone_id', 'token' => 'services.whatsapp.token'],
    ];

    /** Medan rahsia setiap perkhidmatan. Disulitkan, dan tidak pernah dihantar ke pelayar. */
    public const SECRETS = ['chip' => 'secret', 'r2' => 'secret', 'smtp' => 'password', 'whatsapp' => 'token'];

    /** Alamat contoh Laravel, bukan tetapan sebenar. */
    private const SAMPLE_SENDER = 'hello@example.com';

    /** @var array<string, string|null> Nilai JSON seperti dalam pangkalan data. */
    private array $rows = [];

    public function __construct(private readonly string $file) {}

    /**
     * Letakkan tetapan yang disimpan di atas config.
     */
    public function apply(): void
    {
        $this->rows = $this->load();

        foreach (self::FIELDS as $group => $fields) {
            foreach ($fields as $field => $path) {
                if (array_key_exists("$group.$field", $this->rows)) {
                    config([$path => $this->decode($group, $field)]);
                }
            }
        }

        // Kamera sahaja dijual pada harga pakej Asas sehingga staf menetapkan harganya sendiri.
        foreach (['price', 'was', 'days'] as $field) {
            if (! array_key_exists("packages.camera_$field", $this->rows)) {
                config(["site.plans.camera.$field" => config("site.plans.basic.$field")]);
            }
        }

        if ($account = config('filesystems.disks.r2.account_id')) {
            config(['filesystems.disks.r2.endpoint' => "https://$account.r2.cloudflarestorage.com"]);
        }

        if (isset($this->rows['smtp.host'])) {
            $implicitTls = (int) config('mail.mailers.smtp.port') === 465;
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.url' => null,
                'mail.mailers.smtp.scheme' => $implicitTls ? 'smtps' : 'smtp',
                'mail.mailers.smtp.require_tls' => ! $implicitTls,
                'mail.mailers.smtp.timeout' => 10,
            ]);

            // Pelayan e-mel biasanya menolak penghantar yang bukan pemilik akaun.
            if (config('mail.from.address') === self::SAMPLE_SENDER && filter_var($username = config('mail.mailers.smtp.username'), FILTER_VALIDATE_EMAIL)) {
                config(['mail.from.address' => $username]);
            }
        }
    }

    /**
     * Nilai semasa untuk dipaparkan dalam borang. Rahsia tidak disertakan.
     *
     * @return array<string, mixed>
     */
    public function values(string $group): array
    {
        $values = [];

        foreach (self::FIELDS[$group] as $field => $path) {
            if ((self::SECRETS[$group] ?? null) !== $field) {
                // Pemboleh ubah .env yang dikosongkan dibaca sebagai '', sama maksudnya dengan belum diisi.
                $values[$field] = config($path) === '' ? null : config($path);
            }
        }

        if ($group === 'smtp' && config('mail.default') !== 'smtp') {
            return ['host' => null, 'port' => 465, 'username' => null];
        }

        if ($group === 'email' && $values['from_address'] === self::SAMPLE_SENDER) {
            $values['from_address'] = null;
        }

        return $values;
    }

    public function hasSecret(string $service): bool
    {
        if ($service === 'smtp' && config('mail.default') !== 'smtp') {
            return false;
        }

        return filled(config(self::FIELDS[$service][self::SECRETS[$service]]));
    }

    /**
     * Empat aksara terakhir satu kunci, supaya staf dapat mengenalinya. Kata laluan e-mel tidak ditunjukkan langsung.
     */
    public function ending(string $service): ?string
    {
        $secret = (string) config(self::FIELDS[$service][self::SECRETS[$service]]);

        return $service !== 'smtp' && $this->hasSecret($service) && strlen($secret) >= 16 ? substr($secret, -4) : null;
    }

    /**
     * Bila kunci setiap perkhidmatan terakhir ditukar dalam panel. Kunci daripada .env tiada tarikh.
     *
     * @return array<string, CarbonImmutable>
     */
    public function changedAt(): array
    {
        $keys = collect(self::SECRETS)->map(fn (string $field, string $service) => "$service.$field");
        $rows = DB::table('settings')->whereIn('key', $keys)->pluck('updated_at', 'key');

        return $keys->filter(fn (string $key, string $service) => $rows->has($key) && $this->hasSecret($service))
            ->map(fn (string $key) => CarbonImmutable::parse($rows[$key]))->all();
    }

    /**
     * Bila kunci awam webhook CHIP disimpan, sama ada ditampal atau diambil oleh butang sambung.
     */
    public function webhookSavedAt(): ?CarbonImmutable
    {
        $at = DB::table('settings')->where('key', 'chip_webhook.key')->value('updated_at');

        return $at ? CarbonImmutable::parse($at) : null;
    }

    /**
     * Bila kunci setiap perkhidmatan patut ditukar, mengikut Settings, tab API keys.
     *
     * @return array<string, CarbonImmutable>
     */
    public function dueAt(): array
    {
        $months = config('admin.keys.remind_months');

        return $months ? array_map(fn (CarbonImmutable $changed) => $changed->addMonthsNoOverflow($months), $this->changedAt()) : [];
    }

    /**
     * Simpan nilai dan pulangkan perubahan untuk log. Rahsia hanya ditandakan sebagai bertukar.
     *
     * @param  array<string, mixed>  $values
     * @return array<int, array{field: string, old: mixed, new: mixed}>
     */
    public function save(string $group, array $values): array
    {
        $changes = [];
        $before = $this->values($group);
        $secret = self::SECRETS[$group] ?? null;

        foreach ($values as $field => $value) {
            if ($field !== $secret && ($before[$field] ?? null) === $value) {
                continue;
            }

            $changes[] = $field === $secret
                ? ['field' => $field, 'old' => $this->hasSecret($group) ? '••••' : null, 'new' => '••••••••']
                : ['field' => $field, 'old' => $before[$field] ?? null, 'new' => $value];
        }

        $rows = [];

        foreach ($values as $field => $value) {
            $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $rows["$group.$field"] = $field === $secret ? Crypt::encryptString($json) : $json;
        }

        // Keputusan ujian lama tidak lagi benar selepas butiran sambungan berubah.
        if ($secret && $changes) {
            $rows["$group.status"] = null;
        }

        $this->write($rows);

        return $changes;
    }

    /**
     * Buang semua butiran satu perkhidmatan yang disimpan dalam panel.
     */
    public function forget(string $service): void
    {
        DB::table('settings')->whereIn('key', array_map(fn (string $field) => "$service.$field", [...array_keys(self::FIELDS[$service]), 'status']))->delete();
        $this->refresh();

        foreach (self::FIELDS[$service] as $path) {
            config([$path => null]);
        }

        if ($service === 'smtp') {
            config(['mail.default' => 'log']);
        }
    }

    public function recordTest(string $service, bool $ok, ?string $detail, ?string $reason = null): void
    {
        $this->write(["$service.status" => json_encode(['ok' => $ok, 'detail' => $detail, 'reason' => $reason, 'at' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    }

    /**
     * @return array{state: 'off'|'untested'|'connected'|'failed', detail: string|null, reason: string|null, at: string|null}
     */
    public function status(string $service): array
    {
        $test = json_decode($this->rows["$service.status"] ?? 'null', true);

        return [
            'state' => match (true) {
                ! $this->hasSecret($service) => 'off',
                $test === null => 'untested',
                default => $test['ok'] ? 'connected' : 'failed',
            },
            'detail' => $test['detail'] ?? null,
            'reason' => $test['reason'] ?? null,
            'at' => $test['at'] ?? null,
        ];
    }

    /**
     * @param  array<string, string|null>  $rows
     */
    private function write(array $rows): void
    {
        DB::table('settings')->upsert(
            array_map(fn (string $key, ?string $value) => ['key' => $key, 'value' => $value, 'updated_at' => now()], array_keys($rows), $rows),
            ['key'],
            ['value', 'updated_at'],
        );

        $this->refresh();
    }

    private function refresh(): void
    {
        $this->store(DB::table('settings')->pluck('value', 'key')->all());
        $this->apply();
    }

    /**
     * @return array<string, string|null>
     */
    private function load(): array
    {
        if (is_file($this->file) && is_array($rows = json_decode((string) file_get_contents($this->file), true))) {
            return $rows;
        }

        try {
            $rows = DB::table('settings')->pluck('value', 'key')->all();
            $this->store($rows);

            return $rows;
        } catch (Throwable) {
            // Pangkalan data belum disediakan, contohnya semasa composer install. Nilai .env digunakan.
            return [];
        }
    }

    /**
     * @param  array<string, string|null>  $rows
     */
    private function store(array $rows): void
    {
        File::ensureDirectoryExists(dirname($this->file));
        File::replace($this->file, (string) json_encode((object) $rows, JSON_UNESCAPED_UNICODE), 0600);
    }

    private function decode(string $group, string $field): mixed
    {
        $value = $this->rows["$group.$field"];

        if ($value === null) {
            return null;
        }

        if ((self::SECRETS[$group] ?? null) === $field) {
            try {
                $value = Crypt::decryptString($value);
            } catch (DecryptException $error) {
                // APP_KEY telah bertukar. Perkhidmatan ini dianggap belum disambungkan sehingga kuncinya dimasukkan semula.
                report($error);

                return null;
            }
        }

        return json_decode($value, true);
    }
}
