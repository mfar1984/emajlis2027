<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Role;
use App\Models\Staff;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'kata-laluan-ujian';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function signIn(Staff $staff): static
    {
        return $this->actingAs($staff, 'staff');
    }

    private function administrator(): Staff
    {
        return Staff::factory()->administrator()->create();
    }

    private function log(string $event): ?AuditLog
    {
        return AuditLog::query()->where('event', $event)->latest('id')->first();
    }

    // Log masuk

    public function test_guests_are_sent_to_the_sign_in_page_in_english(): void
    {
        foreach (['http://portal.localhost', 'http://portal.localhost/users', 'http://portal.localhost/roles', 'http://portal.localhost/logs', 'http://portal.localhost/orders', 'http://portal.localhost/account'] as $url) {
            $this->get($url)->assertRedirect('http://portal.localhost/login');
        }

        $this->get('http://portal.localhost/login')->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Login')->where('text.login.title', 'Sign in')->where('me', null));
    }

    public function test_staff_can_sign_in_and_out(): void
    {
        $staff = $this->administrator();

        $this->post('http://portal.localhost/login', ['email' => strtoupper($staff->email), 'password' => self::PASSWORD])->assertRedirect('http://portal.localhost');
        $this->assertAuthenticatedAs($staff, 'staff');
        $this->get('http://portal.localhost')->assertOk();
        $this->assertNotNull($staff->refresh()->last_seen_at);
        $this->assertSame($staff->id, $this->log('login')->staff_id);

        $this->post('http://portal.localhost/logout')->assertRedirect('http://portal.localhost/login');
        $this->assertGuest('staff');
        $this->assertSame($staff->name, $this->log('logout')->actor);
    }

    public function test_repeated_failures_lock_the_sign_in_even_with_the_right_password(): void
    {
        $staff = $this->administrator();

        for ($i = 0; $i < 5; $i++) {
            $this->post('http://portal.localhost/login', ['email' => $staff->email, 'password' => 'salah'])->assertSessionHasErrors('email');
        }

        $this->post('http://portal.localhost/login', ['email' => $staff->email, 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest('staff');
        $this->assertSame(5, AuditLog::query()->where('event', 'login_failed')->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'login_locked')->count());

        $this->travel(16)->minutes();
        $this->post('http://portal.localhost/login', ['email' => $staff->email, 'password' => self::PASSWORD])->assertRedirect('http://portal.localhost');
    }

    public function test_suspended_and_invited_staff_cannot_sign_in(): void
    {
        foreach ([Staff::SUSPENDED, Staff::INVITED] as $status) {
            $staff = Staff::factory()->status($status)->create();
            $this->post('http://portal.localhost/login', ['email' => $staff->email, 'password' => self::PASSWORD])->assertSessionHasErrors('email');
            $this->assertGuest('staff');
        }
    }

    public function test_suspending_ends_a_session_that_is_already_open(): void
    {
        $staff = Staff::factory()->can(['roles.view'])->create();
        $this->signIn($staff)->get('http://portal.localhost/roles')->assertOk();

        Staff::query()->whereKey($staff)->update(['status' => Staff::SUSPENDED]);
        $this->app['auth']->forgetGuards();

        $this->get('http://portal.localhost/roles')->assertRedirect('http://portal.localhost/login');
        $this->assertGuest('staff');
    }

    public function test_changing_the_password_needs_the_current_one_and_signs_out_other_devices(): void
    {
        $staff = $this->administrator();
        $new = ['password' => 'ayat baru yang panjang', 'password_confirmation' => 'ayat baru yang panjang'];

        $this->post('http://portal.localhost/login', ['email' => $staff->email, 'password' => self::PASSWORD]);
        $this->get('http://portal.localhost')->assertOk();
        $this->put('http://portal.localhost/account/password', ['current_password' => 'salah', ...$new])->assertSessionHasErrors('current_password');
        $this->put('http://portal.localhost/account/password', ['current_password' => self::PASSWORD, ...$new])->assertSessionHasNoErrors();
        $this->get('http://portal.localhost')->assertOk();
        $this->assertNotNull($this->log('password_changed'));

        // Peranti lain masih memegang kata laluan lama dalam sesinya.
        Staff::query()->whereKey($staff)->update(['password' => bcrypt('ditukar di peranti lain')]);
        $this->app['auth']->forgetGuards();
        $this->get('http://portal.localhost')->assertRedirect('http://portal.localhost/login');
    }

    // Kebenaran

    public function test_every_panel_route_except_the_public_ones_requires_a_staff_session(): void
    {
        $open = ['admin.login', 'admin.invitation', 'admin.language'];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'admin')) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $public = in_array($route->getName(), $open, true) || in_array($route->uri(), ['admin/login', 'admin/invitation/{token}'], true);
            $this->assertSame(! $public, in_array('auth:staff', $middleware, true) && in_array('staff.active', $middleware, true), $route->uri());
        }
    }

    public function test_menus_and_pages_follow_the_permissions_of_the_role(): void
    {
        $staff = Staff::factory()->can(['orders.view', 'users.view'])->create();

        $this->signIn($staff)->get('http://portal.localhost')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('nav', fn ($nav) => collect($nav)->flatMap(fn ($group) => Arr::pluck($group['items'], 'key'))->all() === ['orders', 'users'])
            ->where('activity', null)->where('setup', null));

        $this->get('http://portal.localhost/orders')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Orders'));
        $this->signIn(Staff::factory()->can(['promotions.view'])->create())->get('http://portal.localhost/promotions')->assertInertia(fn (AssertableInertia $page) => $page->component('Promotions'));
        $this->signIn($staff);
        $this->get('http://portal.localhost/users')->assertOk();

        foreach (['http://portal.localhost/roles', 'http://portal.localhost/logs', 'http://portal.localhost/logs/export', 'http://portal.localhost/settings', 'http://portal.localhost/integrations', 'http://portal.localhost/roles/create'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->get('http://portal.localhost/tiada')->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page->component('Error'));
        $this->post('http://portal.localhost/users', ['name' => 'A', 'email' => 'a@contoh.my', 'role_id' => $staff->role_id])->assertForbidden();
        $this->delete("http://portal.localhost/users/{$this->administrator()->id}")->assertForbidden();
    }

    public function test_exporting_logs_needs_the_special_permission(): void
    {
        $this->signIn(Staff::factory()->can(['logs.view'])->create())->get('http://portal.localhost/logs/export')->assertForbidden();

        AuditLog::query()->create(['channel' => 'activity', 'event' => 'role_created', 'actor' => '=1+1', 'subject' => 'Kewangan']);
        $csv = $this->signIn(Staff::factory()->can(['logs.view', 'special.export'])->create())->get('http://portal.localhost/logs/export')->assertOk()->streamedContent();

        $this->assertStringContainsString("'=1+1,role_created,Kewangan", $csv);
        $this->assertNotNull($this->log('logs_exported'));
    }

    // Kumpulan

    public function test_a_role_is_saved_with_its_matrix_and_the_change_is_logged(): void
    {
        $this->signIn($this->administrator());

        $this->post('http://portal.localhost/roles', ['name' => 'Jurukamera', 'permissions' => ['events.edit', 'special.photos']])->assertRedirect('http://portal.localhost/roles');
        $role = Role::query()->where('name', 'Jurukamera')->sole();
        $this->assertSame(['events.view', 'events.edit', 'special.photos'], $role->permissions);

        $this->put("http://portal.localhost/roles/{$role->id}", ['name' => 'Jurukamera', 'permissions' => ['events.view']])->assertSessionHasNoErrors();
        $this->assertSame([
            ['field' => 'permissions.events', 'old' => ['view', 'edit'], 'new' => ['view']],
            ['field' => 'permissions.special', 'old' => ['photos'], 'new' => []],
        ], $this->log('role_updated')->changes);

        $this->post('http://portal.localhost/roles', ['name' => 'Jurukamera', 'permissions' => []])->assertSessionHasErrors('name');
        $this->post('http://portal.localhost/roles', ['name' => 'Lain', 'permissions' => ['logs.delete']])->assertSessionHasErrors('permissions.0');
    }

    public function test_the_administrator_role_is_locked_and_roles_in_use_cannot_be_deleted(): void
    {
        $this->signIn($this->administrator());
        $locked = Role::administrator();

        $this->put("http://portal.localhost/roles/{$locked->id}", ['name' => 'Lain', 'permissions' => []])->assertForbidden();
        $this->delete("http://portal.localhost/roles/{$locked->id}")->assertForbidden();

        $used = Staff::factory()->create()->role;
        $this->delete("http://portal.localhost/roles/{$used->id}")->assertSessionHasErrors('role');

        $used->staff()->delete();
        $this->delete("http://portal.localhost/roles/{$used->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($used);
    }

    public function test_staff_cannot_raise_their_own_power(): void
    {
        $manager = Staff::factory()->can(['users.view', 'users.add', 'users.edit', 'users.delete', 'roles.view', 'roles.add', 'roles.edit', 'roles.delete'])->create();
        $administrator = $this->administrator();
        $finance = Role::factory()->can(['transactions.view', 'special.refund'])->create();
        $this->signIn($manager);

        // Kumpulan
        $this->post('http://portal.localhost/roles', ['name' => 'Baru', 'permissions' => ['special.refund']])->assertForbidden();
        $this->put("http://portal.localhost/roles/{$manager->role_id}", ['name' => 'Saya', 'permissions' => ['users.view']])->assertForbidden();
        $this->put("http://portal.localhost/roles/{$finance->id}", ['name' => 'Kewangan', 'permissions' => []])->assertForbidden();

        // Staf
        $this->post('http://portal.localhost/users', ['name' => 'A', 'email' => 'a@contoh.my', 'role_id' => $administrator->role_id])->assertForbidden();
        $this->post('http://portal.localhost/users', ['name' => 'A', 'email' => 'a@contoh.my', 'role_id' => $finance->id])->assertForbidden();
        $this->put("http://portal.localhost/users/{$manager->id}", ['name' => 'A', 'email' => 'a@contoh.my', 'role_id' => $manager->role_id])->assertForbidden();

        foreach (['suspend', 'activate', 'link'] as $action) {
            $this->post("http://portal.localhost/users/{$administrator->id}/$action")->assertForbidden();
        }

        $this->delete("http://portal.localhost/users/{$administrator->id}")->assertForbidden();
        $this->assertDatabaseMissing('staff', ['email' => 'a@contoh.my']);
    }

    // Staf

    public function test_an_invited_staff_member_sets_a_password_once_through_the_private_link(): void
    {
        $role = Role::factory()->can(['orders.view'])->create();
        $this->signIn($this->administrator());
        $this->post('http://portal.localhost/users', ['name' => 'Aisyah', 'email' => 'Aisyah@Contoh.my', 'role_id' => $role->id])->assertRedirect('http://portal.localhost/users?tab=invited');

        $url = null;
        $this->get('http://portal.localhost/users?tab=invited')->assertInertia(function (AssertableInertia $page) use (&$url) {
            $url = $page->toArray()['flash']['link']['url'] ?? null;

            return $page->where('staff.0.email', 'aisyah@contoh.my');
        });

        $staff = Staff::query()->where('email', 'aisyah@contoh.my')->sole();
        $this->assertNotNull($url);
        $this->assertStringNotContainsString($staff->invite_token, $url);
        $this->post('http://portal.localhost/logout');

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('staff.name', 'Aisyah'));
        $this->post($url, ['password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
        $this->post($url, ['password' => 'ayat yang panjang', 'password_confirmation' => 'ayat yang panjang'])->assertRedirect('http://portal.localhost');
        $this->assertAuthenticatedAs($staff, 'staff');
        $this->assertSame(Staff::ACTIVE, $staff->refresh()->status);

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('staff', null));
    }

    public function test_private_links_expire_and_die_when_the_account_is_suspended(): void
    {
        $staff = Staff::factory()->status(Staff::INVITED)->create();
        $token = basename($staff->issueLink());
        $this->assertNotNull(Staff::findByLink($token));

        $this->travel(8)->days();
        $this->assertNull(Staff::findByLink($token));

        $token = basename($staff->issueLink());
        $this->signIn($this->administrator())->post("http://portal.localhost/users/{$staff->id}/suspend")->assertSessionHasNoErrors();
        $this->post("http://portal.localhost/users/{$staff->id}/activate")->assertSessionHasNoErrors();
        $this->assertNull(Staff::findByLink($token));
    }

    public function test_changing_a_staff_role_goes_to_the_security_log_with_old_and_new_values(): void
    {
        $staff = Staff::factory()->create();
        $old = $staff->role;
        $new = Role::factory()->create();

        $this->signIn($this->administrator())
            ->put("http://portal.localhost/users/{$staff->id}", ['name' => 'Nama Baru', 'email' => $staff->email, 'role_id' => $new->id])
            ->assertSessionHasNoErrors();

        $this->assertSame([['field' => 'role', 'old' => $old->name, 'new' => $new->name]], $this->log('role_changed')->changes);
        $this->assertSame([['field' => 'name', 'old' => $staff->name, 'new' => 'Nama Baru']], $this->log('staff_updated')->changes);
    }

    public function test_the_last_active_administrator_cannot_be_removed(): void
    {
        $only = $this->administrator();
        $this->signIn($only);

        $this->post("http://portal.localhost/users/{$only->id}/suspend")->assertForbidden();
        $this->delete("http://portal.localhost/users/{$only->id}")->assertForbidden();

        // Seorang lagi Administrator boleh diuruskan selagi masih ada yang aktif.
        $other = $this->administrator();
        $this->post("http://portal.localhost/users/{$other->id}/suspend")->assertSessionHasNoErrors();
        $this->assertSame(Staff::SUSPENDED, $other->refresh()->status);
        $this->delete("http://portal.localhost/users/{$other->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($other);
    }

    public function test_logs_keep_the_name_after_the_account_is_deleted(): void
    {
        $staff = Staff::factory()->create();
        $this->post('http://portal.localhost/login', ['email' => $staff->email, 'password' => self::PASSWORD]);
        $staff->delete();

        $this->assertNull($this->log('login')->staff_id);
        $this->assertSame($staff->name, $this->log('login')->actor);
    }

    // Ringkasan, bahasa dan arahan

    public function test_the_overview_counts_only_real_sales_by_malaysian_day(): void
    {
        $this->travelTo('2026-12-27 17:30:00'); // 28 Disember 1:30 pagi di Malaysia
        $staff = $this->administrator();
        $customer = Customer::query()->create(['name' => 'Sofea', 'email' => 'sofea@contoh.my', 'locale' => 'ms']);
        $event = $customer->events()->create(['name' => 'Danial & Sofea', 'type' => 'walimatulurus', 'starts_at' => now()]);
        $order = $customer->orders()->create(['event_id' => $event->id, 'total' => 9900]);
        $pay = fn (string $at, int $amount, bool $test = false) => $order->payments()->create(['provider' => 'chip', 'reference' => $at.$amount, 'status' => 'done', 'amount' => $amount, 'is_test' => $test, 'completed_at' => $at]);
        $pay('2026-12-27 16:05:00', 9900);
        $pay('2026-12-27 15:55:00', 1000);
        $pay('2026-12-13 17:00:00', 2000);
        $pay('2026-12-27 17:00:00', 7700, true);

        $this->signIn($staff)->get('http://portal.localhost')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sales', 14)
            ->where('sales.13', ['date' => '2026-12-28', 'now' => 9900, 'before' => 2000])
            ->where('sales.12', ['date' => '2026-12-27', 'now' => 1000, 'before' => 0])
            ->where('orders.owed', 9900)
            ->where('events.today', 1)
            ->where('tickets.new', 0));
    }

    public function test_the_overview_follows_the_permissions_of_the_role(): void
    {
        $this->signIn(Staff::factory()->can(['cards.view'])->create())->get('http://portal.localhost')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cards.total', fn (int $total) => $total > 0)
            ->where('sales', null)->where('orders', null)->where('events', null)->where('tickets', null)->where('packages', null)
            ->where('staff', null)->where('activity', null)->where('setup', null));
    }

    public function test_the_language_choice_is_remembered_for_each_staff_member(): void
    {
        $staff = $this->administrator();
        $this->signIn($staff)->post('http://portal.localhost/language', ['locale' => 'ms'])->assertRedirect();
        $this->assertSame('ms', $staff->refresh()->locale);
        $this->get('http://portal.localhost')->assertInertia(fn (AssertableInertia $page) => $page->where('locale', 'ms')->where('text.login.title', 'Log masuk'));
        $this->post('http://portal.localhost/language', ['locale' => 'fr'])->assertSessionHasErrors('locale');
    }

    public function test_both_languages_have_the_same_lines(): void
    {
        $en = Arr::dot(require lang_path('en/admin.php'));
        $ms = Arr::dot(require lang_path('ms/admin.php'));

        $this->assertSame(array_keys($en), array_keys($ms));

        foreach ($en as $key => $line) {
            // English ada bentuk tunggal di depan "|", dan Bahasa Melayu tidak memerlukannya.
            preg_match_all('/:\w+/', Str::afterLast($line, '|'), $a);
            preg_match_all('/:\w+/', $ms[$key], $b);
            $this->assertEqualsCanonicalizing($a[0], $b[0], $key);
        }

        foreach (array_keys(Permissions::modules()) as $module) {
            $this->assertArrayHasKey("modules.$module.name", $en);
        }
    }

    public function test_the_console_command_creates_the_first_administrator_without_a_password(): void
    {
        $this->artisan('admin:create', ['--name' => 'Pemilik', '--email' => 'pemilik@contoh.my'])
            ->expectsOutputToContain('http://portal.localhost/invitation/')
            ->assertSuccessful();

        $staff = Staff::query()->where('email', 'pemilik@contoh.my')->sole();
        $this->assertTrue($staff->isAdministrator());
        $this->assertNull($staff->password);
        $this->assertSame(4, Role::query()->count());
    }

    public function test_the_public_site_still_works_without_a_session(): void
    {
        $this->get('/')->assertOk()->assertCookieMissing(config('session.cookie'));
    }
}
