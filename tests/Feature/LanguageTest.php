<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Domain, pautan dan bahasa asal seperti di laman sebenar: English.
 */
class LanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['site.default_locale' => 'en']);
        app()->setLocale('en');
    }

    protected function tearDown(): void
    {
        File::delete(config('admin.settings_file'));
        parent::tearDown();
    }

    private function customer(string $locale): Customer
    {
        $customer = new Customer(['name' => 'Nadia', 'email' => "$locale@contoh.my", 'phone' => '60123456789', 'locale' => $locale]);
        $customer->forceFill(['password' => 'rahsia-besar'])->save();

        return $customer;
    }

    public function test_the_config_starts_in_english(): void
    {
        $this->assertSame(['en', 'en'], [(require config_path('site.php'))['default_locale'], (require config_path('admin.php'))['default_locale']]);
    }

    public function test_english_has_no_prefix_and_the_others_do(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('<html lang="en">', false);
        $this->get('/log-masuk')->assertNotFound();
        $this->get('/')->assertOk()->assertSee('<html lang="en">', false)->assertSee('href="'.url('/ms').'" hreflang="ms"', false);
        $this->get('/login')->assertOk()->assertSee('<html lang="en">', false);
        $this->get('/ms/login')->assertOk()->assertSee('<html lang="ms">', false);
        $this->get('/zh/login')->assertOk()->assertSee('<html lang="zh-Hans">', false);
        $this->get('/en/cards?event=resepsi')->assertRedirect(url('/cards?event=resepsi'));
        $this->get('/events')->assertRedirect(url('/login'));
        $this->get('/ms/events')->assertRedirect(url('/ms/login'));
    }

    public function test_a_missing_page_keeps_the_language_of_its_address(): void
    {
        $this->get('/ms/no-such-page')->assertNotFound()->assertSee('<html lang="ms">', false);
        $this->get('/zh/no-such-page')->assertNotFound()->assertSee('<html lang="zh-Hans">', false);
        $this->get('http://'.config('admin.host').'/ms/no-such-page')->assertNotFound()->assertDontSee('<html lang="ms">', false);
    }

    public function test_the_dashboard_uses_the_language_of_the_account_and_not_of_the_card(): void
    {
        $customer = $this->customer('ms');
        $event = Event::query()->create(['customer_id' => $customer->id, 'name' => 'Nadia & Amir', 'type' => 'resepsi', 'card' => 'songket', 'locale' => 'en', 'starts_at' => now()->addDays(40)]);
        $day = $event->localStart();

        $this->actingAs($customer, 'customer')->get("/ms/events/$event->id")->assertOk()
            ->assertSee('<p>'.$day->locale('ms')->isoFormat('dddd, LL'), false)->assertSee('40 hari lagi');
    }

    public function test_every_address_is_in_english(): void
    {
        $malay = '/(tempah|daftar|masuk|keluar|laluan|majlis|akaun|lagu|bayar|kamera|semua|kad|tetamu|senarai|hantar|meja|cetak|tiket|gambar|kongsi|korporat|rakan|semak|terma|polisi|hubungi)/';

        foreach (Route::getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression($malay, preg_replace('/\{\w+\}/', '', $route->uri()));
        }
    }

    public function test_the_default_is_changed_in_settings_and_old_links_keep_working(): void
    {
        $this->actingAs(Staff::factory()->can(['settings.view', 'settings.edit'])->create(), 'staff');
        $save = fn (string $site, array $hidden) => $this->put('http://portal.localhost/settings/languages', ['default_locale' => 'en', 'site_locale' => $site, 'hidden_locales' => $hidden]);

        $save('ms', ['ms'])->assertSessionHasErrors('hidden_locales.0');
        $save('fr', [])->assertSessionHasErrors('site_locale');
        $save('ms', ['zh'])->assertSessionHasNoErrors();

        $this->get('/login')->assertOk()->assertSee('<html lang="ms">', false);
        $this->get('/en/login')->assertOk()->assertSee('<html lang="en">', false);
        $this->get('/ms/login')->assertRedirect(url('/login'));
        $this->get('/zh/login')->assertRedirect(url('/login'));
        $this->assertSame('ms', $this->customer('zh')->preferredLocale());
    }

    public function test_the_dashboard_follows_each_customer(): void
    {
        $customer = $this->customer('ms');
        $this->post('/login', ['email' => 'ms@contoh.my', 'password' => 'rahsia-besar'])->assertRedirect(url('/ms/events'));
        $this->get('/account?x=1')->assertRedirect(url('/ms/account?x=1'));
        $this->get('/ms/account')->assertOk()->assertSee('<html lang="ms">', false);

        $this->post('/ms/language', ['locale' => 'zh'])->assertRedirect(url('/zh/events'));
        $this->assertSame('zh', $customer->refresh()->locale);
        $this->post('/ms/language', ['locale' => 'fr'])->assertSessionHasErrors('locale');
        $this->get('/ms/events')->assertRedirect(url('/zh/events'));
        $this->get('/zh/events')->assertOk()->assertSee('<html lang="zh-Hans">', false);
        $this->get('/ms')->assertOk()->assertSee('<html lang="ms">', false);
    }

    public function test_an_old_account_form_does_not_undo_a_new_language(): void
    {
        $customer = $this->customer('zh');
        $this->actingAs($customer, 'customer');
        $form = ['name' => 'Nadia Baru', 'email' => 'zh@contoh.my', 'phone' => '60123456789'];

        $this->post('/zh/account', [...$form, 'locale' => 'ms', 'locale_before' => 'ms'])->assertSessionHasNoErrors();
        $this->assertSame(['Nadia Baru', 'zh'], [$customer->refresh()->name, $customer->locale]);
        $this->post('/zh/account', [...$form, 'locale' => 'en', 'locale_before' => 'zh'])->assertSessionHasNoErrors();
        $this->assertSame('en', $customer->refresh()->locale);
    }

    public function test_an_event_made_in_the_panel_starts_in_the_customers_language(): void
    {
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');

        foreach (['en', 'zh'] as $locale) {
            $data = ['customer_id' => $this->customer($locale)->id, 'name' => 'Hakim & Nadia', 'type' => 'resepsi'];
            $this->post('http://portal.localhost/events', $data)->assertSessionHasNoErrors();
            $this->assertSame($locale, Event::query()->latest('id')->first()->locale);
        }

        $order = [
            'customer_id' => null, 'customer' => ['name' => 'Sofea', 'email' => 'sofea@contoh.my', 'phone' => '60123456780', 'locale' => 'zh'],
            'event_id' => null, 'event' => ['name' => 'Danial & Sofea', 'type' => 'resepsi'],
            'card' => 'songket', 'plan' => null, 'addons' => [], 'discount' => '0', 'note' => null,
        ];
        $this->post('http://portal.localhost/orders', $order)->assertSessionHasNoErrors();
        $this->assertSame(['Danial & Sofea', 'zh'], array_values(Event::query()->latest('id')->first()->only(['name', 'locale'])));
    }

    public function test_the_card_keeps_its_own_language(): void
    {
        $event = Event::query()->create(['customer_id' => $this->customer('en')->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'locale' => 'zh']);
        $event->forceFill(['active' => true])->save();
        $this->get($event->url())->assertSee('<html lang="zh-Hans"', false);
        $this->assertSame('zh', $event->refresh()->locale);
    }

    public function test_the_panel_and_the_site_do_not_share_addresses(): void
    {
        $this->get('/admin')->assertNotFound();
        $this->get('/admin/login')->assertNotFound();
        $this->get('/settings')->assertNotFound();

        $portal = 'http://portal.localhost';
        $this->get("$portal/login")->assertOk()->assertInertia(fn ($page) => $page->component('Login'));
        $this->actingAs(Staff::factory()->can([])->create(), 'staff');

        foreach (['ms', 'cards/mawar-senja/book', 'register', 'ms/login', 'k/hakim-nadia', 'account/x'] as $path) {
            $this->get("$portal/$path")->assertNotFound();
        }

        $this->post("$portal/chip/webhook")->assertNotFound();
    }

    public function test_the_address_without_www_goes_to_www(): void
    {
        config(['app.url' => 'https://www.contoh.my']);
        $this->get('https://contoh.my/k/hakim?a=1')->assertStatus(301)->assertRedirect('https://www.contoh.my/k/hakim?a=1');
        $this->get('https://www.contoh.my/login')->assertOk();
        $this->get('https://portal.localhost/login')->assertOk();
    }

    public function test_the_panel_links_to_the_public_site(): void
    {
        config(['app.url' => 'https://www.contoh.my']);
        $event = Event::query()->create(['customer_id' => $this->customer('ms')->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => 'mawar-senja']);
        $staff = Staff::factory()->can(['integrations.view', 'integrations.edit'])->create();

        $this->actingAs($staff, 'staff')->get('https://portal.localhost/integrations?tab=chip')->assertOk()
            ->assertInertia(fn ($page) => $page->where('webhook.url', 'https://www.contoh.my/chip/webhook')->where('site.url', 'https://www.contoh.my'));
        $this->assertSame("https://www.contoh.my/k/$event->slug", $event->url());
        $this->assertStringStartsWith('https://www.contoh.my/ms/password/', $event->customer->issueLink(2));
        $this->assertSame('https://portal.localhost/users', route('admin.users'));
        $this->assertSame('https://portal.localhost/build/x.js', asset('build/x.js'));
    }
}
