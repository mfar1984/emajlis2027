<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Support\Invitation;
use App\Support\MapPlace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlaceTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->event = Event::query()->create(['customer_id' => $this->customer('nadia@contoh.my')->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'venue' => 'Kingwood Hotel']);
        $this->event->forceFill(['active' => true, 'plan' => 'basic'])->save();
        $this->actingAs($this->event->customer, 'customer');
    }

    private function customer(string $email): Customer
    {
        $customer = new Customer(['name' => 'Nadia', 'email' => $email, 'phone' => '60123456789', 'locale' => 'ms']);
        $customer->forceFill(['password' => 'rahsia-besar'])->save();

        return $customer;
    }

    private function find(string $text)
    {
        return $this->postJson("/events/{$this->event->id}/card/place", ['text' => $text]);
    }

    /** @return array<string, array{string, string, string|null}> */
    public static function links(): array
    {
        return [
            // Pin tempat, bukan tengah skrin selepas @.
            'tempat' => ['https://www.google.com/maps/place/Kingwood+Hotel/@2.2800,111.8200,17z/data=!3m1!4b1!4m9!3m8!1s0x31f7:0xab!5m2!4m1!1i2!8m2!3d2.2873!4d111.8305!16s%2Fg%2F1?entry=ttu', '2.287300,111.830500', 'Kingwood Hotel'],
            'titik darjah' => ['https://www.google.com/maps/place/3%C2%B008\'20.4%22N+101%C2%B041\'12.7%22E/@3.1,101.6,17z/data=!4m4!3m3!8m2!3d3.139003!4d101.686855', '3.139003,101.686855', null],
            'titik dijatuhkan' => ['https://www.google.com/maps/search/3.139003,+101.686855?entry=tts', '3.139003,101.686855', null],
            'q' => ['https://maps.google.com/?q=3.139003,101.686855', '3.139003,101.686855', null],
            'api' => ['https://www.google.com/maps/search/?api=1&query=3.139003%2C101.686855', '3.139003,101.686855', null],
            'arah' => ['https://www.google.com/maps/dir/?api=1&origin=1.5,103.7&destination=3.139003,101.686855', '3.139003,101.686855', null],
            'arah pada laluan' => ['https://www.google.com.my/maps/dir/1.5,103.7/3.139003,101.686855/@2.3,102.5,9z', '3.139003,101.686855', null],
            'arah tanpa asal' => ['https://www.google.com/maps/dir//40.053529,-75.32591/@40.053529,-75.3284903,17z/data=!4m2!4m1!3e0', '40.053529,-75.325910', null],
            'negara lain' => ['https://www.google.co.in/maps/place/Dewan/@12.9,80.2,17z/data=!3d12.9803765!4d80.2011409', '12.980377,80.201141', 'Dewan'],
            'tanpa https' => ['google.com/maps?q=3.139003,101.686855', '3.139003,101.686855', null],
            'selatan dan barat' => ['https://maps.google.com/?q=-33.8569,-151.2152', '-33.856900,-151.215200', null],
        ];
    }

    #[DataProvider('links')]
    public function test_full_links_are_read_without_opening_them(string $link, string $pin, ?string $name): void
    {
        $this->find($link)->assertOk()->assertExactJson(['place' => ['name' => $name, 'pin' => $pin]]);
        Http::assertNothingSent();
    }

    public function test_short_links_are_followed_even_with_the_name_copied_beside_them(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://consent.google.com/ml?continue='.urlencode('https://www.google.com/maps/place/Kingwood+Hotel/data=!4m2!3m1!8m2!3d2.2873!4d111.8305').'&gl=GB']),
        ]);
        $this->find("Kingwood Hotel\nhttps://maps.app.goo.gl/AbC123?g_st=ic")->assertOk()->assertJson(['place' => ['name' => 'Kingwood Hotel', 'pin' => '2.287300,111.830500']]);
        Http::assertSentCount(1);
    }

    public function test_a_view_of_the_map_without_a_place_only_moves_the_map(): void
    {
        $this->find('https://www.google.com/maps/@2.2873,111.8305,17z')->assertOk()->assertExactJson(['places' => [], 'near' => '2.287300,111.830500', 'view' => true]);
        Http::assertNothingSent();
    }

    public function test_a_view_of_the_map_looks_there_for_the_venue_already_typed(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['name' => 'Kingwood Hotel', 'display_name' => 'Kingwood Hotel, Sibu', 'lat' => '2.2837568', 'lon' => '111.8325409']])]);
        $this->postJson("/events/{$this->event->id}/card/place", ['text' => 'https://www.google.com/maps/@2.3118796,111.8305,15z?entry=ttu&g_ep=EgoyMDI2', 'venue' => 'Kingwood Hotel'])
            ->assertOk()->assertExactJson(['places' => [['name' => 'Kingwood Hotel', 'about' => 'Sibu', 'pin' => '2.283757,111.832541']], 'near' => '2.311880,111.830500', 'view' => true]);
    }

    public function test_guests_never_see_a_map_link_as_the_address(): void
    {
        $link = 'https://www.google.com/maps/@2.3118796,111.8305,15z?entry=ttu&g_ep=EgoyMDI2';
        $form = ['card' => 'mawar-senja', 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'locale' => 'ms', 'rsvp_on' => 1, 'wishes_on' => 1, 'map_on' => 1, 'count_on' => 1, 'gift_on' => 0];
        $this->postJson("/events/{$this->event->id}/card", [...$form, 'venue' => "Dewan $link", 'address' => $link])->assertJsonValidationErrors(['venue', 'address' => __('lokasi.error.address', locale: 'ms')]);

        // Pautan yang disimpan sebelum semakan ini wujud.
        $this->event->update(['address' => $link]);
        $this->get("/k/{$this->event->slug}")->assertOk()->assertDontSee('g_ep')->assertSee('query=Kingwood%20Hotel"', false);

        foreach (['Lorong Lanang 4, https://maps.app.goo.gl/AbC1' => 'Lorong Lanang 4', 'maps.google.com/?q=1,2' => null, 'Google Mapsville, Sibu' => 'Google Mapsville, Sibu', 'https://contoh.my/maps' => 'https://contoh.my/maps'] as $text => $words) {
            $this->assertSame($words, MapPlace::words($text));
        }
    }

    /** Bentuk sebenar pautan yang dikongsi daripada iPhone dan Android: nama dan nombor pengenalan sahaja. */
    public function test_links_from_the_phone_app_offer_places_by_that_name_in_that_area(): void
    {
        $id = '0x31da19a12dc691d5:0xde9eeb96459396f2';
        Http::fake([
            'maps.app.goo.gl/iphone' => Http::response('', 302, ['Location' => "https://maps.google.com/?q=Mandalay+Style,+North+Bridge+Rd,+Singapore&ftid=$id&entry=gps"]),
            'maps.app.goo.gl/android' => Http::response('', 302, ['Location' => "https://www.google.com/maps/place/Mandalay+Style,+Singapore/data=!4m2!3m1!1s$id?entry=gps"]),
            'nominatim.openstreetmap.org/*' => Http::response([['name' => 'Mandalay Style', 'display_name' => 'Mandalay Style, North Bridge Road, Singapore', 'lat' => '1.2921', 'lon' => '103.8505']]),
        ]);

        foreach (['iphone', 'android'] as $phone) {
            $this->find("https://maps.app.goo.gl/$phone")->assertOk()->assertExactJson([
                'places' => [['name' => 'Mandalay Style', 'about' => 'North Bridge Road, Singapore', 'pin' => '1.292100,103.850500']],
                // Tempat sebenarnya 1.2921111,103.8505585.
                'near' => '1.291880,103.850320',
                'view' => false,
            ]);
        }

        // Carian kedua diambil daripada simpanan, dan hanya di sekitar kawasan itu.
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => ($request['q'] ?? '') === 'Mandalay Style' && ($request['viewbox'] ?? '') === '103.55032,0.99188,104.15032,1.59188' && $request['bounded'] == 1);
    }

    public function test_a_house_number_is_shown_with_its_street(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['name' => '', 'display_name' => '12, Jalan Mawar, Sibu', 'lat' => '2.3', 'lon' => '111.8']])]);
        $this->find('12 Jalan Mawar')->assertOk()->assertExactJson(['places' => [['name' => '12, Jalan Mawar', 'about' => 'Sibu', 'pin' => '2.300000,111.800000']]]);
    }

    public function test_an_unknown_name_still_shows_the_area(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);
        $this->find('https://maps.google.com/?q=Dewan+Baru&ftid=0x31cc37d12d669c1f:0x9e3afdd17c8a9056')->assertOk()->assertExactJson(['places' => [], 'near' => '3.158068,101.712633', 'view' => false]);
    }

    /** @return array<string, array{string}> */
    public static function strangers(): array
    {
        return array_map(fn (string $link) => [$link], [
            'laman lain' => 'https://contoh.my/maps/place/x', 'dalaman' => 'http://127.0.0.1/maps', 'metadata' => 'http://169.254.169.254/latest', 'nama serupa' => 'https://google.com.jahat.my/maps/@3,101,9z',
            'nama di hadapan' => 'https://google.com@127.0.0.1/maps', 'akhiran' => 'https://jahatgoogle.com/maps/@3,101,9z', 'port' => 'https://www.google.com:8080/maps/@3,101,9z', 'bukan peta' => 'https://www.google.com/url?q=http://127.0.0.1',
            'goo.gl lain' => 'https://goo.gl/abc', 'persetujuan' => 'https://consent.google.com/ml?continue=http%3A%2F%2F127.0.0.1%2F',
        ]);
    }

    #[DataProvider('strangers')]
    public function test_the_server_never_opens_other_addresses(string $link): void
    {
        $this->find($link)->assertJsonValidationErrors(['text' => __('lokasi.error.link', locale: 'ms')]);
        Http::assertNothingSent();
    }

    public function test_redirects_are_checked_too(): void
    {
        foreach (['http://127.0.0.1/admin', 'https://www.google.com/url?q=http://127.0.0.1', '//169.254.169.254/', 'file:///etc/passwd'] as $to) {
            Http::swap(new Factory);
            Http::preventStrayRequests();
            Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, ['Location' => $to])]);
            $this->find('https://maps.app.goo.gl/AbC123')->assertUnprocessable();
            Http::assertSentCount(1);
        }

        // Lencongan yang berpusing berhenti sendiri.
        Http::swap(new Factory);
        Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://maps.app.goo.gl/AbC123'])]);
        $this->find('https://maps.app.goo.gl/AbC123')->assertUnprocessable();
        Http::assertSentCount(6);
    }

    public function test_searches_are_kept_and_identify_the_site(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['name' => '', 'display_name' => 'Dewan Suarah, Sibu', 'lat' => '2.3', 'lon' => '111.8'], ['lat' => 'x', 'lon' => 'y']])]);

        foreach (['Dewan Suarah', ' dewan  SUARAH '] as $text) {
            $this->find($text)->assertOk()->assertExactJson(['places' => [['name' => 'Dewan Suarah', 'about' => 'Sibu', 'pin' => '2.300000,111.800000']]]);
        }

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->header('User-Agent')[0], config('site.name')) && $request['countrycodes'] === 'my,sg,bn');
    }

    public function test_a_failed_search_says_so_and_is_not_kept(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()->pushFailedConnection()->push('', 429)->push([])]);
        $this->find('Dewan')->assertJsonValidationErrors(['text' => __('lokasi.error.busy', locale: 'ms')]);
        $this->travel(3)->seconds();
        $this->find('Dewan')->assertJsonValidationErrors(['text' => __('lokasi.error.busy', locale: 'ms')]);
        $this->travel(3)->seconds();
        $this->find('Dewan')->assertJsonValidationErrors(['text' => __('lokasi.error.none', locale: 'ms')]);
    }

    public function test_coordinates_are_accepted_as_typed(): void
    {
        $this->find('2.2873, 111.8305')->assertOk()->assertJson(['place' => ['pin' => '2.287300,111.830500']]);
        $this->assertSame([null, null, null, null], array_map(MapPlace::point(...), ['91,10', '3,181', '0,0', '3.1']));
    }

    public function test_the_pin_is_saved_with_the_card_and_opens_that_exact_spot(): void
    {
        $url = "/events/{$this->event->id}/card";
        $form = ['card' => 'mawar-senja', 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'locale' => 'ms', 'venue' => 'Kingwood Hotel', 'rsvp_on' => 1, 'wishes_on' => 1, 'map_on' => 1, 'count_on' => 1, 'gift_on' => 0];
        $maps = fn () => app(Invitation::class)->maps($this->event->refresh());

        // Majlis lama: nama dan alamat masih dicari seperti dahulu.
        $this->assertSame('https://www.google.com/maps/search/?api=1&query=Kingwood%20Hotel', $maps()['Google Maps']);
        $this->assertSame('https://waze.com/ul?q=Kingwood%20Hotel&navigate=yes', $maps()['Waze']);

        $this->postJson($url, [...$form, 'pin' => '2.2873,111.8305', 'changed' => ['', 'pin']])->assertOk();
        $this->assertSame(['Google Maps' => 'https://www.google.com/maps/search/?api=1&query=2.287300%2C111.830500', 'Waze' => 'https://waze.com/ul?ll=2.287300%2C111.830500&navigate=yes'], $maps());
        $this->get("/k/{$this->event->slug}")->assertOk()->assertSee('query=2.287300%2C111.830500', false)->assertSee('Kingwood Hotel');
        $this->get($url)->assertOk()->assertSee('value="2.287300,111.830500"', false);

        // Halaman yang dibuka sebelum pin wujud tidak menghantarnya, jadi pin kekal.
        $this->postJson($url, $form)->assertOk();
        $this->assertSame('2.287300,111.830500', $this->event->refresh()->pin);
        $this->postJson($url, [...$form, 'pin' => 'sini', 'changed' => ['pin']])->assertJsonValidationErrors('pin');

        $this->event->update(['map_on' => false]);
        $this->assertSame([], $maps());
        $this->postJson($url, [...$form, 'pin' => '', 'changed' => ['pin', 'map_on']])->assertOk();
        $this->assertNull($this->event->refresh()->pin);
        $this->assertStringContainsString('Kingwood', $maps()['Waze']);
    }

    public function test_only_people_who_may_change_the_card_can_search(): void
    {
        $helper = $this->customer('bantu@contoh.my');
        $row = $this->event->helpers()->make(['name' => 'Bantu', 'email' => $helper->email, 'role' => 'all']);
        $row->forceFill(['customer_id' => $helper->id, 'joined_at' => now()])->save();
        $this->actingAs($helper, 'customer');
        $this->find('2.2873,111.8305')->assertOk();
        $row->update(['role' => 'guests']);
        $this->find('2.2873,111.8305')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->customer('lain@contoh.my'), 'customer');
        $this->find('2.2873,111.8305')->assertNotFound();
    }
}
