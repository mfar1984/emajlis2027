<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\EventHelper;
use App\Models\Order;
use App\Models\Staff;
use App\Support\EventForm;
use App\Support\HallScreen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CameraOnlyTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-29 04:00:00');
        Storage::fake('local');
        Notification::fake();
        Http::preventStrayRequests();
        config(['services.chip.simulate' => true, 'services.chip.secret' => null, 'services.chip.brand_id' => null]);
        $this->customer = new Customer(['name' => 'Nadia', 'email' => 'nadia@example.com', 'phone' => '0125550142', 'locale' => 'ms']);
        $this->customer->forceFill(['password' => 'rahsia-besar'])->save();
    }

    /** @param array<string, mixed> $changes */
    private function form(array $changes = [])
    {
        return $this->post('/book/camera', ['type' => 'countdown', 'name' => 'Countdown 2027', 'date' => '2026-12-31', ...$changes]);
    }

    /** @param array<string, mixed> $rights */
    private function event(array $rights = []): Event
    {
        $event = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Countdown 2027', 'type' => 'countdown', 'starts_at' => '2026-12-31 03:00:00', ...EventForm::CAMERA_ONLY]);
        $event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90, ...$rights])->save();

        return $event;
    }

    public function test_an_event_is_bought_without_a_card_and_gets_its_qr_code(): void
    {
        $this->get('/book/camera')->assertOk()->assertSee('Acara bergambar sahaja')->assertSee('min="2026-12-29"', false)->assertSee('Countdown 2027');
        $this->form()->assertRedirect(url('/register'));
        $this->get('/register')->assertOk()->assertSee('Countdown 2027');
        $this->post('/login', ['email' => 'nadia@example.com', 'password' => 'rahsia-besar'])->assertRedirect(url('/book/package'));
        $this->get('/book/package')->assertOk()->assertSee(['RM99', 'RM149'])->assertDontSee('Kad digital sahaja');
        $this->post('/book/package', ['plan' => ''])->assertSessionHasErrors('plan');

        $pay = $this->post('/book/package', ['plan' => 'basic'])->headers->get('Location');
        $event = Event::query()->sole();
        $order = Order::query()->sole();
        $this->assertSame([9900, 1, null, true, false, 'live'], [$order->total, $order->items()->count(), $event->card, $event->camera_only, $event->rsvp_on, $event->album_view]);
        $this->get("/events/$event->id")->assertOk()->assertSee('belum dibayar')->assertDontSee('Simpan gambar QR');
        $this->get($order->url())->assertDontSee('Simpan gambar QR');

        $this->post($pay, ['jawapan' => 'bayar']);
        $this->get($order->url())->assertOk()->assertSee('Kod QR anda sudah siap')->assertSee('Simpan gambar QR')->assertSee("k/$event->slug/camera");
        $this->get("/events/$event->id")->assertOk()->assertSee('Simpan gambar QR')->assertSee('31 Disember')->assertDontSee("events/$event->id/guests", false);
        $this->get('/events')->assertOk()->assertSee('Countdown tahun baru');
    }

    public function test_the_form_asks_for_a_date_and_the_right_night(): void
    {
        $this->form(['name' => '', 'date' => '', 'type' => 'salah'])->assertSessionHasErrors(['name', 'date', 'type']);
        $this->form(['date' => '2027-01-01'])->assertSessionHasErrors(['date' => 'Pilih 31 Disember, iaitu malam kiraan detik bermula.']);
        $this->form(['date' => ['2027-01-01']])->assertSessionHasErrors('date');
        $this->form(['date' => '2026-12-28'])->assertSessionHasErrors('date');
        $this->form(['type' => 'konsert', 'date' => '2027-01-01'])->assertSessionHasNoErrors();
    }

    public function test_the_second_event_of_a_double_package_can_be_camera_only(): void
    {
        $this->actingAs($this->customer, 'customer');
        $this->form();
        $this->post($this->post('/book/package', ['plan' => 'double'])->headers->get('Location'), ['jawapan' => 'bayar']);
        $this->form(['type' => 'konsert', 'name' => 'Konsert Amal', 'date' => '2027-02-06']);
        $this->get('/book/package')->assertOk()->assertSee('RM0');
        $this->post('/book/package', ['plan' => 'baki']);
        $second = Event::query()->latest('id')->first();
        $this->assertSame([true, true, 'double'], [$second->camera_only, $second->active, $second->plan]);
    }

    public function test_guests_go_straight_to_the_camera_and_need_no_name(): void
    {
        $event = $this->event();
        $this->get("/k/$event->slug")->assertRedirect($event->cameraUrl());
        $this->get("/k/$event->slug/camera")->assertOk()->assertSee('Kamera dibuka pada')->assertDontSee('Lihat kad jemputan');
        $this->travelTo('2026-12-31 15:59:00');
        $this->get("/k/$event->slug/camera")->assertOk()->assertSee('quick\\u0022:true', false)->assertSee('Letak nama (pilihan)')->assertDontSee('km-gate', false);

        $send = fn (string $key, array $more = []) => $this->post("/k/$event->slug/camera", ['kind' => 'photo', 'device' => str_repeat('a', 32), 'key' => str_pad($key, 24, 'k'), 'file' => UploadedFile::fake()->image('x.jpg', 800, 600), ...$more]);
        $send('a')->assertOk();
        $send('b', ['guest' => ' Faiz '])->assertOk();
        $this->assertSame([null, 'Faiz'], $event->media()->orderBy('id')->pluck('guest')->all());
        $this->get("/k/$event->slug/album")->assertOk()->assertSee('Gambar oleh Faiz');
        $this->travelTo('2027-01-01 03:00:00');
        $send('c')->assertOk();
        $this->assertTrue($event->refresh()->cameraOpen());

        $event->update(['camera_only' => false]);
        $send('d')->assertStatus(422);
    }

    public function test_card_pages_are_closed_and_details_can_be_changed(): void
    {
        $event = $this->event();
        $this->actingAs($this->customer, 'customer');

        foreach (['card', 'preview', 'guests', 'tables'] as $page) {
            $this->get("/events/$event->id/$page")->assertRedirect(url("/events/$event->id"));
        }

        $this->post("/events/$event->id/card", ['name' => 'x'])->assertNotFound();
        $this->post("/events/$event->id/guests", ['name' => 'x'])->assertNotFound();

        foreach (['album', 'qr-cards', 'try-camera', 'screen', 'more', 'helpers', 'payments'] as $page) {
            $this->get("/events/$event->id/$page")->assertOk();
        }

        $this->post("/events/$event->id/details", ['name' => 'Sukan', 'type' => 'hari-sukan', 'date' => '2027-03-06', 'locale' => 'zh'])->assertSessionHasNoErrors();
        $event->refresh();
        $this->assertSame(['Sukan', 'hari-sukan', '2027-03-06 11:00', 'zh'], [$event->name, $event->type, $event->localStart()->format('Y-m-d H:i'), $event->locale]);
        $this->post("/events/$event->id/helpers", ['name' => 'Ali', 'role' => 'guests'])->assertSessionHasErrors('role');

        $other = Customer::query()->create(['name' => 'Ali', 'email' => 'ali@example.com', 'phone' => '0125550143', 'locale' => 'ms']);
        $helper = $event->helpers()->make(['name' => 'Ali', 'role' => 'view']);
        $helper->forceFill(['customer_id' => $other->id, 'joined_at' => now()])->save();
        $this->actingAs($other, 'customer');
        $this->get("/events/$event->id")->assertOk()->assertDontSee('id="butiran"', false);
        $this->post("/events/$event->id/details", ['name' => 'Lain'])->assertForbidden();
        $this->assertInstanceOf(EventHelper::class, $helper);

        $card = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Kad', 'type' => 'resepsi', 'card' => 'mawar-senja']);
        $this->actingAs($this->customer, 'customer')->post("/events/$card->id/details", ['name' => 'Lain'])->assertNotFound();
    }

    public function test_the_hall_screen_counts_down_to_midnight(): void
    {
        $event = $this->event(['hall_display' => true]);
        $setup = fn () => json_decode(html_entity_decode(explode('</script>', explode('id="tetapan">', $this->get(HallScreen::url($event->refresh()))->assertOk()->getContent())[1])[0]), true);
        $this->assertSame([strtotime('2026-12-31 16:00:00 UTC') * 1000, 2027], [$setup()['until'], $setup()['year']]);
        $event->update(['type' => 'konsert']);
        $this->assertNull($setup()['until']);
    }

    public function test_staff_can_create_one_and_the_public_pages_link_to_it(): void
    {
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        $this->post('http://portal.localhost/events', ['customer_id' => $this->customer->id, 'name' => 'Karnival', 'type' => 'karnival', 'date' => '2027-01-09', 'camera_only' => true])->assertRedirect();
        $event = Event::query()->sole();
        $this->assertTrue($event->camera_only);
        $this->get("http://portal.localhost/events/$event->id")->assertOk();

        foreach (['/', '/cards', '/en', '/zh/cards'] as $page) {
            $this->get("http://localhost$page")->assertOk()->assertSee('/book/camera', false);
        }
    }
}
