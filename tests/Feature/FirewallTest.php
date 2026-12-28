<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BlockedAddress;
use App\Models\Staff;
use App\Notifications\SecurityAlert;
use App\Support\Firewall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Settings, tab Attacks: percubaan menggodam dikira, dan alamat yang mengulanginya disekat.
 */
class FirewallTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'http://portal.localhost';

    private const ATTACKER = '45.148.10.72';

    private const VISITOR = '175.139.1.1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        File::delete([config('admin.firewall_file'), config('admin.settings_file')]);
    }

    protected function tearDown(): void
    {
        File::delete([config('admin.firewall_file'), config('admin.settings_file')]);
        parent::tearDown();
    }

    private function at(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    private function inject(): void
    {
        $this->post('/login', ['email' => "x' OR '1'='1", 'password' => 'x']);
    }

    /** @return array<string, array{string}> */
    public static function traps(): array
    {
        return array_combine($paths = ['/wp-admin', '/wp-login.php', '/.env', '/.git/config', '/phpmyadmin/index.php', '/xmlrpc.php', '/backup.sql'], array_map(fn (string $path) => [$path], $paths));
    }

    #[DataProvider('traps')]
    public function test_looking_for_a_back_door_blocks_the_address_at_once(string $path): void
    {
        $this->at(self::ATTACKER)->get($path)->assertNotFound();
        $this->get('http://localhost/')->assertForbidden();
        $this->get(self::HOST.'/login')->assertForbidden();
        $this->at(self::VISITOR)->get('http://localhost/')->assertOk();

        $this->assertSame('probe', BlockedAddress::query()->sole()->reason);
        $this->travel(config('admin.attacks.block_hours') + 1)->hours();
        $this->at(self::ATTACKER)->get('http://localhost/')->assertOk();
    }

    public function test_repeated_injections_block_the_address(): void
    {
        $this->at(self::ATTACKER);

        for ($try = 1; $try < config('admin.attacks.block_after'); $try++) {
            $this->inject();
        }
        $this->get('http://localhost/')->assertOk();

        $this->inject();
        $this->get('http://localhost/')->assertForbidden();
        $this->assertSame(config('admin.attacks.block_after'), (int) DB::table('attack_counts')->where('kind', 'injection')->value('count'));
        // Satu rekod sahaja, bukan satu bagi setiap percubaan.
        $this->assertSame(1, AuditLog::query()->where('event', 'attack_injection')->count());
    }

    public function test_ordinary_words_are_not_attacks(): void
    {
        foreach (['Selamat pengantin baru <3', 'Please select your table and drop by', "It's 1 or 2 = fun", 'Union Hotel, select suite', "Ali's & Siti's; update later"] as $text) {
            $this->at(self::VISITOR)->post('/login', ['email' => $text, 'password' => "' or '1'='1"]);
        }

        $this->assertDatabaseMissing('attack_counts', ['kind' => 'injection']);
    }

    public function test_guessing_staff_passwords_blocks_the_address(): void
    {
        config(['admin.attacks.block_after' => 5]);

        for ($try = 0; $try < 5; $try++) {
            $this->at(self::ATTACKER)->post(self::HOST.'/login', ['email' => "staf$try@contoh.my", 'password' => 'teka']);
        }

        $this->get(self::HOST.'/login')->assertForbidden();
    }

    public function test_an_address_used_by_staff_is_never_blocked_automatically(): void
    {
        $staff = Staff::factory()->administrator()->create();
        $this->at(self::ATTACKER)->post(self::HOST.'/login', ['email' => $staff->email, 'password' => 'kata-laluan-ujian'])->assertRedirect();

        $this->get('/wp-admin')->assertNotFound();
        $this->assertDatabaseEmpty('blocked_addresses');
        $this->get('http://localhost/')->assertOk();
    }

    public function test_shared_addresses_are_never_blocked(): void
    {
        foreach (['127.0.0.1', '10.0.0.5', '104.16.0.1'] as $ip) {
            $this->at($ip)->get('/.env')->assertNotFound();
        }

        $this->assertDatabaseEmpty('blocked_addresses');
    }

    public function test_automatic_blocking_can_be_turned_off(): void
    {
        config(['admin.attacks.auto_block' => false, 'admin.attacks.trap' => false]);

        for ($try = 0; $try < 25; $try++) {
            $this->at(self::ATTACKER)->get('/wp-admin')->assertNotFound();
        }

        $this->assertDatabaseEmpty('blocked_addresses');
        $this->assertDatabaseHas('attack_counts', ['kind' => 'probe', 'count' => 25]);
    }

    public function test_an_ipv6_line_is_blocked_as_one(): void
    {
        $this->at('2a01:4f8:1:2::a')->get('/wp-admin');

        $this->at('2a01:4f8:1:2:ffff::b')->get('http://localhost/')->assertForbidden();
        $this->at('2a01:4f8:1:3::a')->get('http://localhost/')->assertOk();
        $this->assertSame('45.148.10.72', Firewall::address('::ffff:45.148.10.72'));
    }

    public function test_chip_can_always_reach_the_webhook(): void
    {
        app(Firewall::class)->block(self::ATTACKER, Firewall::MANUAL);

        $this->at(self::ATTACKER)->postJson('/chip/webhook', ['id' => 'x'])->assertUnauthorized();
        $this->assertDatabaseHas('attack_counts', ['kind' => 'webhook', 'count' => 1]);
    }

    public function test_staff_block_and_open_an_address(): void
    {
        $staff = Staff::factory()->can(['settings.view', 'settings.edit', 'logs.view'])->create();
        $this->actingAs($staff, 'staff')->at(self::VISITOR);

        foreach ([self::VISITOR, '10.0.0.5', '104.16.0.1', 'bukan-ip'] as $bad) {
            $this->post(self::HOST.'/settings/blocked', ['ip' => $bad])->assertSessionHasErrors('ip');
        }

        $this->post(self::HOST.'/settings/blocked', ['ip' => self::ATTACKER])->assertSessionHasNoErrors();
        $this->get(self::HOST.'/settings?tab=attacks')->assertInertia(fn (AssertableInertia $page) => $page->where('attacks.blocked.0.address', self::ATTACKER)->where('attacks.blocked.0.actor', $staff->name)->where('attacks.blocked.0.until', null)->etc());
        $this->at(self::ATTACKER)->get('http://localhost/')->assertForbidden();

        $this->at(self::VISITOR)->delete(self::HOST.'/settings/blocked/'.BlockedAddress::query()->sole()->id)->assertSessionHasNoErrors();
        $this->at(self::ATTACKER)->get('http://localhost/')->assertOk();
        $this->assertSame(['address_blocked', 'address_opened'], AuditLog::query()->where('event', 'like', 'address%')->orderBy('id')->pluck('event')->all());
    }

    public function test_the_owner_can_open_everything_from_the_server(): void
    {
        app(Firewall::class)->block(self::ATTACKER, Firewall::MANUAL);
        app(Firewall::class)->block(self::VISITOR, Firewall::MANUAL);

        $this->artisan('firewall:open', ['ip' => '8.8.8.8'])->assertFailed();
        $this->artisan('firewall:open', ['ip' => self::VISITOR])->assertSuccessful();
        $this->assertDatabaseCount('blocked_addresses', 1);
        $this->artisan('firewall:open')->assertSuccessful();
        $this->assertDatabaseEmpty('blocked_addresses');
    }

    public function test_the_list_is_read_without_the_database(): void
    {
        app(Firewall::class)->block(self::ATTACKER, Firewall::MANUAL);
        $this->app->forgetInstance(Firewall::class);
        DB::enableQueryLog();

        $this->at(self::ATTACKER)->get('http://localhost/')->assertForbidden();
        $this->at(self::VISITOR)->get('http://localhost/')->assertOk();
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_a_big_attack_is_mailed_once(): void
    {
        Notification::fake();
        $owner = Staff::factory()->administrator()->create();

        for ($n = 0; $n < Firewall::ALARM_AT + 5; $n++) {
            $this->at('45.148.'.intdiv($n, 200).'.'.($n % 200 + 1))->get('/wp-admin');
        }

        Notification::assertSentToTimes($owner, SecurityAlert::class, 1);
    }

    public function test_the_security_log_is_searched_and_filtered(): void
    {
        $this->at(self::ATTACKER)->get('/wp-admin');
        $this->at(self::VISITOR)->inject();
        $this->actingAs(Staff::factory()->can(['logs.view'])->create(), 'staff');
        $count = fn (string $query) => count($this->get(self::HOST."/logs?tab=security&$query")->assertOk()->viewData('page')['props']['logs']);

        $this->assertSame(3, $count('kind=attacks'));
        $this->assertSame(0, $count('kind=signin'));
        $this->assertSame(1, $count('kind=look'));
        $this->assertSame(1, $count('kind=attacks&q='.self::VISITOR));
        $this->assertSame(3, $count('kind=karut'));
    }
}
