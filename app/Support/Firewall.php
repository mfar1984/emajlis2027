<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\BlockedAddress;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Mengira percubaan menggodam dan menyekat alamat yang mengulanginya, mengikut Settings, tab Attacks.
 * Ini lapisan tambahan: suntikan dan skrip tetap tidak berkesan walaupun semua tetapan ini dimatikan,
 * kerana pertanyaan pangkalan data, paparan dan borang sudah melindunginya sendiri.
 */
class Firewall
{
    /** Suntikan atau skrip dalam borang dan alamat. */
    public const INJECTION = 'injection';

    /** Mencari pintu belakang seperti /wp-admin. */
    public const PROBE = 'probe';

    /** Meneka kata laluan. */
    public const PASSWORD = 'password';

    /** Panggilan yang mengaku daripada CHIP tanpa tandatangan yang sah. */
    public const WEBHOOK = 'webhook';

    public const KINDS = [self::INJECTION, self::PROBE, self::PASSWORD, self::WEBHOOK];

    /** Disekat oleh staf. */
    public const MANUAL = 'manual';

    /** Percubaan dikira dalam tempoh ini sebelum alamatnya disekat. */
    private const WINDOW = 10 * 60;

    private const LOGS_PER_DAY = 500;

    /** Sambungan yang digunakan oleh staf dalam tempoh ini tidak disekat secara automatik. */
    private const STAFF_DAYS = 30;

    /** Serangan besar: sebanyak ini dalam sejam. E-mel dihantar sekali dalam ALARM_HOURS. */
    public const ALARM_AT = 50;

    public const ALARM_HOURS = 6;

    /** @var array<string, int|null>|null Alamat => bila sekatannya tamat */
    private ?array $list = null;

    public function __construct(private readonly string $file) {}

    /**
     * Dibaca pada setiap permintaan, jadi ia tidak menyentuh pangkalan data.
     */
    public function blocks(?string $ip): bool
    {
        $list = $this->list();
        $address = self::address($ip);

        return $address !== null && array_key_exists($address, $list) && ($list[$address] === null || $list[$address] > now()->getTimestamp());
    }

    /**
     * Satu percubaan. Kegagalan di sini tidak boleh merosakkan halaman yang sedang dibuka.
     *
     * @param  array<int, array{field: string, old: mixed, new: mixed}>  $details
     */
    public function record(Request $request, string $kind, array $details = []): void
    {
        try {
            $this->count($kind);
            $this->remember($request, $kind, $details);
            $this->judge($request->ip(), $kind);
            $this->alarm();
        } catch (Throwable $error) {
            report($error);
        }
    }

    public function block(string $address, string $reason, ?string $actor = null, ?CarbonImmutable $until = null): void
    {
        BlockedAddress::query()->updateOrCreate(['address' => $address], ['reason' => $reason, 'actor' => $actor, 'expires_at' => $until, 'created_at' => now()]);
        $this->refresh();
    }

    public function open(BlockedAddress $blocked): void
    {
        $blocked->delete();
        RateLimiter::clear("attack:$blocked->address");
        $this->refresh();
    }

    public function openAll(): void
    {
        BlockedAddress::query()->get()->each($this->open(...));
    }

    /**
     * Buang sekatan yang sudah tamat dan kiraan lama.
     */
    public function clean(): void
    {
        BlockedAddress::query()->where('expires_at', '<=', now())->delete();
        DB::table('attack_counts')->where('day', '<', now()->subDays(90)->toDateString())->delete();
        $this->refresh();
    }

    /**
     * Satu alamat IPv4, atau rangkaian /64 bagi IPv6 kerana satu talian boleh menukar alamat di dalamnya sesuka hati.
     */
    public static function address(?string $ip): ?string
    {
        $packed = $ip === null ? false : @inet_pton($ip);

        if ($packed === false) {
            return null;
        }

        // IPv4 yang ditulis sebagai IPv6, contohnya ::ffff:203.0.113.10.
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        return strlen($packed) === 4 ? inet_ntop($packed) : inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }

    /** Alamat proksi atau rangkaian dalaman mewakili semua pelawat, jadi ia tidak boleh disekat. */
    public static function shared(string $address): bool
    {
        $ip = Str::before($address, '/');

        return ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            || IpUtils::checkIp($ip, config('proxies.cloudflare'))
            || $address === self::address(request()->server('SERVER_ADDR'));
    }

    private function count(string $kind): void
    {
        DB::table('attack_counts')->upsert(
            [['day' => now(config('admin.timezone'))->toDateString(), 'kind' => $kind, 'count' => 1]],
            ['day', 'kind'],
            ['count' => DB::raw(DB::getTablePrefix().'attack_counts.count + 1')],
        );
    }

    /**
     * Percubaan pertama setiap jenis dalam sejam sahaja, supaya satu serangan tidak menenggelamkan log yang lain.
     *
     * @param  array<int, array{field: string, old: mixed, new: mixed}>  $details
     */
    private function remember(Request $request, string $kind, array $details): void
    {
        // Kata laluan yang salah sudah direkodkan oleh halaman log masuk.
        if ($kind === self::PASSWORD || RateLimiter::hit("attack-log:$kind:".self::address($request->ip()), 60 * 60) > 1 || RateLimiter::hit('attack-logs', 24 * 60 * 60) > self::LOGS_PER_DAY) {
            return;
        }

        Audit::security("attack_$kind", null, $details, $kind === self::PROBE ? 'ok' : 'bad');
    }

    private function judge(?string $ip, string $kind): void
    {
        $address = self::address($ip);

        // CHIP yang salah ditetapkan tidak patut menutup laluan bayaran.
        if ($address === null || $kind === self::WEBHOOK) {
            return;
        }

        $hits = RateLimiter::hit("attack:$address", self::WINDOW);
        $enough = $kind === self::PROBE && config('admin.attacks.trap') || config('admin.attacks.auto_block') && $hits >= config('admin.attacks.block_after');

        if (! $enough || $this->blocks($ip) || self::shared($address) || $this->usedByStaff($address)) {
            return;
        }

        $hours = config('admin.attacks.block_hours');
        $this->block($address, $kind, until: CarbonImmutable::now()->addHours($hours));
        Audit::security('address_blocked', $address, [['field' => 'hours', 'old' => null, 'new' => $hours]]);
    }

    /**
     * Pejabat yang tersalah taip kata laluan, atau proksi yang belum dikenali, tidak boleh menutup panel kepada pemiliknya.
     */
    private function usedByStaff(string $address): bool
    {
        return AuditLog::query()->whereIn('event', ['login', 'login_recovery'])->whereNotNull('ip')->where('created_at', '>=', now()->subDays(self::STAFF_DAYS))
            ->distinct()->pluck('ip')->contains(fn (string $ip) => self::address($ip) === $address);
    }

    private function alarm(): void
    {
        $total = RateLimiter::hit('attacks', 60 * 60);

        if ($total >= self::ALARM_AT && config('admin.attacks.alarm') && Cache::add('attack-alarm', true, now()->addHours(self::ALARM_HOURS))) {
            StaffAlert::later('attack', ['n' => $total], '/settings?tab=attacks');
        }
    }

    /**
     * @return array<string, int|null>
     */
    private function list(): array
    {
        if ($this->list !== null) {
            return $this->list;
        }

        if (is_file($this->file) && is_array($list = json_decode((string) @file_get_contents($this->file), true))) {
            return $this->list = $list;
        }

        // Pangkalan data mungkin belum disediakan. Tanpa senarai, tiada siapa disekat.
        return $this->list = [];
    }

    private function refresh(): void
    {
        $this->list = BlockedAddress::query()->current()->get()->mapWithKeys(fn (BlockedAddress $row) => [$row->address => $row->expires_at?->getTimestamp()])->all();
        File::ensureDirectoryExists(dirname($this->file));
        File::replace($this->file, (string) json_encode((object) $this->list), 0600);
    }
}
