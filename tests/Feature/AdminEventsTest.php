<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Event;
use App\Models\FloorPlan;
use App\Models\Order;
use App\Models\Rsvp;
use App\Models\Song;
use App\Models\SongCategory;
use App\Models\Staff;
use App\Support\Sales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminEventsTest extends TestCase
{
    use RefreshDatabase;

    private Staff $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->admin = Staff::factory()->administrator()->create();
        $this->actingAs($this->admin, 'staff');
    }

    private function event(array $changes = [], ?string $plan = 'basic'): Event
    {
        $customer = Customer::query()->firstOrCreate(['phone' => '60123456789'], ['name' => 'Sofea']);
        $event = $customer->events()->create(['name' => 'Danial & Sofea', 'type' => 'walimatulurus', 'starts_at' => now()->addDays(5), 'card' => 'songket', ...$changes]);
        $sales = app(Sales::class);
        $order = $sales->order($customer, $event, $sales->lines('songket', $plan, []));
        $sales->recordPayment($order, 'cash', null, $this->admin);

        return $event->refresh();
    }

    private function table(string $id, int $seats, array $changes = []): array
    {
        return ['id' => $id, 'kind' => 'table', 'shape' => 'round', 'label' => strtoupper($id), 'seats' => $seats, 'role' => 'guest', 'x' => 100, 'y' => 100, 'turn' => 0, ...$changes];
    }

    public function test_events_are_sorted_by_the_day_in_malaysia(): void
    {
        $this->travelTo('2027-01-08 17:30:00'); // 9 Januari, 1.30 pagi di Malaysia
        $today = $this->event(['name' => 'Hari ini', 'starts_at' => '2027-01-09 03:00:00']);
        // Kameranya ditutup, kerana acara semalam yang kameranya masih terbuka kekal dalam senarai hari ini.
        $this->event(['name' => 'Semalam', 'starts_at' => '2027-01-08 03:00:00'])->forceFill(['camera_closed_at' => now()])->save();
        $this->event(['name' => 'Tiada tarikh', 'starts_at' => null]);

        $names = fn (string $url) => collect($this->get($url)->assertOk()->inertiaProps('events.rows'))->pluck('name')->all();
        $this->assertSame(['Hari ini'], $names('http://portal.localhost/events'));
        $this->assertSame(['Tiada tarikh'], $names('http://portal.localhost/events?tab=upcoming'));
        $this->assertSame(['Semalam'], $names('http://portal.localhost/events?tab=past'));
        $this->assertSame([], $names('http://portal.localhost/events?tab=past&q=tiada'));

        foreach (['details', 'card', 'rsvp', 'album', 'seating', 'payment'] as $tab) {
            $this->get("http://portal.localhost/events/$today->id?tab=$tab")->assertOk()->assertInertia(fn ($page) => $page->where('tab', $tab)->has('data'));
        }
    }

    public function test_details_and_card_are_changed_with_a_log(): void
    {
        $event = $this->event(['starts_at' => '2027-01-10 03:00:00']);
        $this->put("http://portal.localhost/events/$event->id", ['name' => $event->name, 'type' => 'resepsi', 'date' => '2027-01-09', 'time' => '20:00', 'venue' => null, 'guest_limit' => 300])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-09 12:00', $event->refresh()->starts_at->format('Y-m-d H:i'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'event_updated', 'subject' => $event->name]);

        $card = ['card' => 'wisteria', 'song_id' => null, 'rsvp_on' => false, 'gift_on' => true, 'map_on' => true];
        $this->put("http://portal.localhost/events/$event->id/card", $card)->assertSessionHasNoErrors();
        $this->assertTrue($event->refresh()->active);
        $this->assertSame(['wisteria', false], [$event->refresh()->card, $event->rsvp_on]);
        $this->put("http://portal.localhost/events/$event->id/card", [...$card, 'card' => 'tiada'])->assertSessionHasErrors('card');
        $this->put("http://portal.localhost/events/$event->id/card", [...$card, 'song_id' => 99])->assertSessionHasErrors('song_id');
    }

    public function test_families_are_counted_and_seated_together(): void
    {
        $event = $this->event();
        $add = fn (array $data) => $this->post("http://portal.localhost/events/$event->id/rsvps", ['phone' => null, 'reply' => 'yes', 'pax' => 1, 'members' => [], 'wish' => null, ...$data])->assertSessionHasNoErrors();
        $add(['name' => 'Faiz', 'members' => ['Isteri', 'Anak 1', 'Anak 2']]);
        $add(['name' => 'Geng futsal', 'pax' => 6]);
        $add(['name' => 'Rosnah', 'reply' => 'no']);
        [$faiz, $geng, $rosnah] = Rsvp::query()->orderBy('id')->get()->all();
        $this->assertSame(4, $faiz->pax);

        $this->actingAs($event->customer, 'customer');
        $save = fn (array $items, array $seats) => $this->put("http://localhost/events/$event->id/tables", ['items' => $items, 'places' => $this->together($seats)]);
        $save([$this->table('m1', 8)], [$faiz->id => 'm1', $geng->id => 'm1'])->assertSessionHasErrors('seats');
        $this->assertNull($event->refresh()->floor);

        $save([$this->table('m1', 10, ['reserved' => true])], [$faiz->id => 'm1', $geng->id => 'tiada', $rosnah->id => 'm1'])->assertSessionHasNoErrors();
        $this->assertSame(['m1', null, null], [$faiz->refresh()->firstTable(), $geng->refresh()->firstTable(), $rosnah->refresh()->firstTable()]);
        $this->assertTrue($event->refresh()->floor[0]['reserved']);
        $this->get("http://portal.localhost/events/$event->id?tab=rsvp")->assertInertia(fn ($page) => $page->where('data.totals', ['yes' => 10, 'maybe' => 0, 'no' => 1, 'wait' => 0, 'unseated' => 6]));

        // Hanya orang yang baharu perlu dipilih kerusinya, dan meja yang dibuang mengosongkan tempat.
        $this->put("http://portal.localhost/events/$event->id/rsvps/$faiz->id", ['name' => 'Faiz', 'reply' => 'yes', 'pax' => 9, 'members' => []])->assertSessionHasNoErrors();
        $this->assertSame([['Faiz', 0], ['Faiz +1', null]], array_map(fn (array $person) => [$person['name'], $person['seat']], array_slice($faiz->refresh()->seating(), 0, 2)));

        $other = $this->event(['name' => 'Lain']);
        $this->put("http://portal.localhost/events/$other->id/rsvps/$faiz->id", ['name' => 'X', 'reply' => 'yes', 'pax' => 1, 'members' => []])->assertNotFound();
        $this->delete("http://portal.localhost/events/$event->id/rsvps/$faiz->id")->assertSessionHasNoErrors();
        $save(FloorPlan::query()->first()->items, [])->assertSessionHasNoErrors();
    }

    public function test_staff_and_the_customer_change_the_same_floor_plan(): void
    {
        $event = $this->event(['floor' => [$this->table('m1', 10, ['colour' => 'teal'])]]);
        $rsvp = $event->rsvps()->create(['name' => 'Faiz', 'reply' => 'yes', 'pax' => 2, 'places' => [['m1', 0], ['m1', 4]]]);
        $url = "http://portal.localhost/events/$event->id";
        $stamp = $this->get("$url?tab=seating")->assertInertia(fn ($page) => $page->where('data.items.0.colour', 'teal')->where('data.parties.0.people.1', ['name' => 'Faiz +1', 'table' => 'm1', 'seat' => 4]))->viewData('page')['props']['data']['stamp'];
        $before = ['stamp' => $stamp, 'moved' => true, 'places' => [$rsvp->id => $rsvp->seating()]];

        $this->put("$url/seating", ['items' => [$this->table('m1', 10), $this->table('m2', 8, ['x' => 400])], 'places' => $this->together([$rsvp->id => 'm2']), 'before' => $before])->assertSessionHasNoErrors();
        $this->assertSame([['m2', 0], ['m2', 1]], $rsvp->refresh()->places);
        $this->assertDatabaseHas('audit_logs', ['event' => 'event_seating_updated', 'subject' => $event->name]);

        // Halaman pelanggan yang dibuka sebelum itu tidak menulis semula perubahan staf.
        $this->actingAs($event->customer, 'customer')->put("http://localhost/events/$event->id/tables", ['items' => [], 'places' => [], 'before' => $before])->assertSessionHasErrors('seats');
        $this->assertCount(2, $event->refresh()->floor);

        $this->actingAs(Staff::factory()->can(['events.view'])->create(), 'staff');
        $this->get("$url?tab=seating")->assertOk();
        $this->put("$url/seating", ['items' => [], 'places' => []])->assertForbidden();
    }

    public function test_guest_photos_need_the_special_permission(): void
    {
        $event = $this->event();
        Storage::disk('local')->put('album/a.webp', 'gambar');
        $photo = $event->media()->create(['kind' => 'photo', 'disk' => 'local', 'path' => 'album/a.webp', 'mime' => 'image/webp', 'size' => 6]);
        $url = "http://portal.localhost/events/$event->id/media/$photo->id";

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->post("$url/hide")->assertSessionHasNoErrors();
        $this->assertNotNull($photo->refresh()->hidden_at);
        $this->delete("http://portal.localhost/events/$event->id")->assertSessionHasErrors('event');

        $other = $this->event(['name' => 'Lain']);
        $this->get("http://portal.localhost/events/$other->id/media/$photo->id")->assertNotFound();

        $this->actingAs(Staff::factory()->can(['events.view', 'events.edit', 'events.delete'])->create(), 'staff');
        $this->get("http://portal.localhost/events/$event->id?tab=album")->assertOk()->assertInertia(fn ($page) => $page->where('data', null));
        $this->get("http://portal.localhost/events/$event->id?tab=payment")->assertInertia(fn ($page) => $page->where('data', null));
        $this->get($url)->assertForbidden();
        $this->post("$url/hide")->assertForbidden();
        $this->delete($url)->assertForbidden();

        $this->actingAs($this->admin, 'staff')->delete($url)->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing('album/a.webp');
    }

    public function test_a_package_covers_only_the_events_it_was_sold_with(): void
    {
        $first = $this->event(plan: 'double');
        $order = $first->orders()->sole();
        $data = ['customer_id' => $first->customer_id, 'order_id' => $order->id, 'name' => 'Bertandang', 'type' => 'resepsi', 'date' => null, 'time' => null, 'venue' => null];
        $this->get("http://portal.localhost/events/create?order=$order->id")->assertOk()->assertInertia(fn ($page) => $page->where('order.left', 1));

        $this->post('http://portal.localhost/events', $data)->assertSessionHasNoErrors();
        $second = Event::query()->latest('id')->first();
        $this->assertSame([true, 'double', $order->id], [$second->active, $second->plan, $second->covered_by]);
        $this->post('http://portal.localhost/events', $data)->assertSessionHasErrors('order_id');

        $payment = $order->payments()->sole();
        $this->post("http://portal.localhost/orders/payments/$payment->id/refund", ['amount' => $payment->amount / 100, 'reason' => 'Batal'])->assertSessionHasNoErrors();
        $this->assertSame([false, false], [$first->refresh()->active, $second->refresh()->active]);

        $this->post('http://portal.localhost/events', [...$data, 'order_id' => null])->assertSessionHasNoErrors();
        $third = Event::query()->latest('id')->first();
        $this->assertFalse($third->active);
        $this->delete("http://portal.localhost/events/$third->id")->assertRedirect('http://portal.localhost/events');
    }

    public function test_customers_are_kept_found_and_blocked(): void
    {
        $event = $this->event();
        $customer = $event->customer;
        $rows = fn (string $url) => $this->get($url)->assertOk()->inertiaProps('customers.rows');
        $this->assertSame([9900, 1], [$rows('http://portal.localhost/customers')[0]['spent'], count($rows('http://portal.localhost/customers?q=012-345'))]);
        $this->get("http://portal.localhost/customers/$customer->id")->assertOk()->assertInertia(fn ($page) => $page->where('customer.spent', 9900)->has('orders', 1)->has('events', 1));

        $this->put("http://portal.localhost/customers/$customer->id", ['name' => 'Sofea', 'email' => 'sofea@contoh.my', 'phone' => '0123456789', 'locale' => 'zh', 'note' => 'VIP'])->assertSessionHasNoErrors();
        $this->delete("http://portal.localhost/customers/$customer->id")->assertSessionHasErrors('customer');
        $this->post("http://portal.localhost/customers/$customer->id/block")->assertSessionHasNoErrors();
        $this->assertCount(1, $rows('http://portal.localhost/customers?tab=blocked'));
        $this->post('http://portal.localhost/events', ['customer_id' => $customer->id, 'name' => 'X', 'type' => 'resepsi'])->assertSessionHasErrors('customer_id');
        $this->getJson('http://portal.localhost/orders/customers?q=sofea')->assertJsonCount(0);

        $this->post('http://portal.localhost/customers', ['name' => 'Baru', 'email' => 'SOFEA@contoh.my', 'locale' => 'ms'])->assertSessionHasErrors('email');
        $this->post('http://portal.localhost/customers', ['name' => 'Baru', 'phone' => '0111111111', 'locale' => 'ms'])->assertSessionHasNoErrors();
        $this->delete('http://portal.localhost/customers/'.Customer::query()->latest('id')->value('id'))->assertRedirect('http://portal.localhost/customers');
        $this->assertStringContainsString('Sofea', $this->get('http://portal.localhost/customers/export')->assertOk()->streamedContent());
        $this->assertSame(1, Order::query()->count());
    }

    public function test_staff_open_a_package_and_the_hall_display_without_an_order(): void
    {
        $customer = Customer::query()->create(['name' => 'Aina', 'phone' => '60111111111']);
        $event = $customer->events()->create(['name' => 'Aina', 'type' => 'walimatulurus', 'starts_at' => now()->addDays(5)]);
        $url = "http://portal.localhost/events/$event->id/rights";
        $have = fn () => [$event->refresh()->active, $event->plan, $event->album_days, $event->hall_display];

        $this->put($url, ['plan' => 'card', 'hall' => true])->assertSessionHasErrors('hall');
        $this->put($url, ['plan' => 'tiada', 'hall' => false])->assertSessionHasErrors('plan');
        $this->put($url, ['plan' => 'card', 'hall' => false])->assertSessionHasNoErrors();
        $this->assertSame([true, null, 0, false], $have());
        $this->assertNull($event->cardCeiling());
        $this->put($url, ['plan' => 'basic', 'hall' => true])->assertSessionHasNoErrors();
        $this->assertSame([true, 'basic', 90, true], $have());
        $this->assertDatabaseHas('audit_logs', ['event' => 'event_rights_updated', 'subject' => 'Aina']);
        $this->assertSame(0, Order::query()->count());
        $this->actingAs($customer, 'customer');
        $this->get("http://localhost/events/$event->id/screen")->assertOk()->assertSee('/screen/'.$event->refresh()->screen_token)->assertDontSee('d-sell');
        foreach (['/events', "/events/$event->id", "/events/$event->id/payments", "/events/$event->id/album"] as $page) {
            $this->get("http://localhost$page")->assertOk();
        }
        $this->actingAs($this->admin, 'staff');

        // Video ringkasan dibuka dan ditutup dengan cara yang sama.
        $this->put($url, ['plan' => 'card', 'hall' => false, 'video' => true])->assertSessionHasErrors('video');
        $this->put($url, ['plan' => 'basic', 'hall' => true, 'video' => true])->assertSessionHasNoErrors();
        $this->assertTrue($event->refresh()->recap_on);
        $this->put($url, ['plan' => 'basic', 'hall' => true, 'video' => false])->assertSessionHasNoErrors();
        $this->assertFalse($event->refresh()->recap_on);

        // Tempoh yang sudah diberi tidak berubah bersama harga dan tempoh pakej, dan kekal selepas tempahan lain dibayar atau dipulangkan.
        config(['site.plans.basic.days' => 30]);
        $this->put($url, ['plan' => 'basic', 'hall' => true])->assertSessionHasNoErrors();
        $this->assertSame(90, $have()[2]);
        $sales = app(Sales::class);
        $sales->recordPayment($order = $sales->order($customer, $event, $sales->lines(null, 'double', [])), 'cash', null, $this->admin);
        $this->assertSame([true, 'double', 120, true], $have());

        // Yang sudah dibayar tidak boleh ditarik balik di sini.
        $this->put($url, ['plan' => 'basic', 'hall' => true])->assertSessionHasErrors('plan');
        $this->put($url, ['plan' => null, 'hall' => false])->assertSessionHasErrors('plan');
        $sales->refund($order->payments()->first(), $order->total, 'Batal', $this->admin);
        $this->assertSame([true, 'basic', 90, true], $have());
        $this->put($url, ['plan' => null, 'hall' => false])->assertSessionHasNoErrors();
        $this->assertSame([false, null, 0, false], $have());

        $this->actingAs(Staff::factory()->can(['events.view', 'events.edit'])->create(), 'staff');
        $this->put($url, ['plan' => 'basic', 'hall' => false])->assertForbidden();
    }

    public function test_staff_change_everything_the_host_can_on_the_card_and_camera(): void
    {
        $event = $this->event();
        $url = "http://portal.localhost/events/$event->id";
        $event->update(['hosts' => 'Hashim', 'shots' => 10]);

        // Hanya medan yang dihantar berubah.
        $this->put("$url/card", ['locale' => 'zh', 'ends' => '16:00', 'wishes_on' => false, 'gift_bank' => 'Maybank', 'gift_account' => '1234 5678', 'programme' => [['time' => '13:00', 'what' => 'Makan'], ['time' => '11:00', 'what' => 'Akad'], ['time' => null, 'what' => 'Kosong']]])->assertSessionHasNoErrors();
        $event->refresh();
        $this->assertSame(['Hashim', 'songket', 'zh', '16:00', false, 'Maybank'], [$event->hosts, $event->card, $event->locale, $event->ends, $event->wishes_on, $event->gift_bank]);
        $this->assertSame(['Akad', 'Makan'], array_column($event->programme, 'what'));
        $this->put("$url/card", ['gift_account' => 'abc'])->assertSessionHasErrors('gift_account');

        $this->put("$url/camera", ['album_view' => 'later', 'album_at' => ''])->assertSessionHasErrors('album_at');
        $this->put("$url/camera", ['album_view' => 'later', 'album_at' => '2027-01-10T20:00', 'screen_review' => true])->assertSessionHasNoErrors();
        $event->refresh();
        $this->assertSame(['later', '2027-01-10 12:00', true, 10], [$event->album_view, $event->album_at->format('Y-m-d H:i'), $event->screen_review, $event->shots]);
        $this->put("$url/camera", ['recap_show' => false, 'voice_on' => false])->assertSessionHasNoErrors();
        $this->assertSame([false, false, 'later'], [$event->refresh()->recap_show, $event->voice_on, $event->album_view]);
        $this->put("$url/camera", ['screen_style' => 'album'])->assertSessionHasNoErrors();
        $this->put("$url/camera", ['screen_style' => 'lain'])->assertSessionHasErrors('screen_style');
        $this->assertSame('album', $event->refresh()->screen_style);
        $this->put("$url/camera", ['album_view' => 'live', 'album_at' => '2027-01-10T20:00'])->assertSessionHasNoErrors();
        $this->assertNull($event->refresh()->album_at);
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('data.camera.values.album_view', 'live')->where('data.rights.bought.plan', 'basic'));

        $this->post("$url/files/gift_qr", ['image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasErrors('image');
        $this->post("$url/files/gift_qr", ['image' => UploadedFile::fake()->image('qr.png')])->assertSessionHasNoErrors();
        $path = $event->refresh()->gift_qr;
        $this->get("$url/files/gift_qr")->assertOk();
        $this->get("$url/files/photo")->assertNotFound();
        $this->get("$url/files/slug")->assertNotFound();
        $this->delete("$url/files/gift_qr")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($path);
        $this->assertNull($event->refresh()->gift_qr);

        $plain = $this->event(plan: null);
        $this->put("http://portal.localhost/events/$plain->id/camera", ['shots' => 5])->assertNotFound();
    }

    public function test_viewing_does_not_allow_changing(): void
    {
        $event = $this->event();
        $this->actingAs(Staff::factory()->can(['events.view', 'customers.view'])->create(), 'staff');

        foreach (['http://portal.localhost/events/create', 'http://portal.localhost/events/customers?q=a', 'http://portal.localhost/customers/export'] as $url) {
            $this->get($url)->assertForbidden();
        }

        foreach (["http://portal.localhost/events/$event->id", "http://portal.localhost/events/$event->id/card", "http://portal.localhost/customers/$event->customer_id"] as $url) {
            $this->put($url)->assertForbidden();
        }

        foreach (['http://portal.localhost/events', "http://portal.localhost/events/$event->id/rsvps", 'http://portal.localhost/customers', "http://portal.localhost/customers/$event->customer_id/block"] as $url) {
            $this->post($url)->assertForbidden();
        }

        $this->put("http://portal.localhost/events/$event->id/camera")->assertForbidden();
        $this->put("http://portal.localhost/events/$event->id/rights")->assertForbidden();
        $this->post("http://portal.localhost/events/$event->id/files/photo")->assertForbidden();
        $this->delete("http://portal.localhost/events/$event->id")->assertForbidden();
        $this->delete("http://portal.localhost/customers/$event->customer_id")->assertForbidden();
    }

    public function test_staff_open_the_same_studio_for_a_customer(): void
    {
        $event = $this->event([], null);
        $this->assertTrue($event->cardFixed());
        $url = "http://portal.localhost/events/$event->id";
        $page = $this->get("$url/studio")->assertOk()->assertSee(['id="font"', 'cari-lokasi', 'name="card"', 'action="/events/'.$event->id.'/studio"'], false)->assertDontSee(['studio.', 'jemput.', 'admin.common'], true);
        $this->assertStringNotContainsString("/events/$event->id/card\"", $page->getContent());
        $this->get("$url/preview")->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertSee('id="isi-kad"', false);
        $this->get("$url/studio")->assertHeader('X-Frame-Options', 'DENY');

        $song = Song::query()->create(['title' => 'Selamat pengantin baru', 'song_category_id' => SongCategory::query()->create(['names' => ['ms' => 'Kahwin', 'en' => 'Wedding', 'zh' => '婚礼']])->id, 'path' => 'lagu/a.mp3', 'seconds' => 90, 'published' => true]);
        $values = ['card' => 'wisteria', 'name' => $event->name, 'type' => $event->type, 'locale' => 'ms', 'rsvp_on' => 1, 'wishes_on' => 1, 'map_on' => 1, 'count_on' => 1, 'gift_on' => 0, 'pin' => '3.139003, 101.686855', 'look' => json_encode(['font' => 'cinzel'])];
        // Rekaan yang dikunci bagi pelanggan masih boleh ditukar oleh staf.
        $this->postJson("$url/studio", [...$values, 'changed' => ['', 'card', 'pin']])->assertOk()->assertJson(['fixed' => false]);
        $event->refresh();
        $this->assertSame(['wisteria', '3.139003,101.686855', ['font' => 'cinzel']], [$event->card, str_replace(' ', '', $event->pin), $event->look]);
        $changes = collect(AuditLog::query()->where('event', 'event_updated')->latest('id')->first()->changes)->keyBy('field');
        $this->assertSame('font: cinzel', $changes['look']['new']);
        $this->assertSame('wisteria', $changes['card']['new']);
        $this->postJson("$url/studio/place", ['text' => '3.1390, 101.6868'])->assertOk()->assertJsonPath('place.pin', fn ($pin) => str_starts_with($pin, '3.139'));

        $wish = $event->rsvps()->create(['name' => 'Faiz', 'wish' => 'Tahniah', 'reply' => 'yes', 'pax' => 1]);
        $this->postJson("$url/studio/wish", ['id' => $wish->id, 'hide' => 1])->assertOk();
        $this->assertNotNull($wish->refresh()->wish_hidden_at);
        // Lagu tanpa lesen tidak boleh didengar, kecuali ia sudah dipakai oleh majlis ini.
        $this->get("$url/songs/$song->id")->assertNotFound();
        Storage::disk('local')->put($song->path, 'lagu');
        $event->update(['song_id' => $song->id]);
        $this->get("$url/songs/$song->id")->assertOk();

        $this->actingAs(Staff::factory()->can(['events.view'])->create(), 'staff');
        foreach (['studio', 'preview', "songs/$song->id"] as $path) {
            $this->get("$url/$path")->assertForbidden();
        }
        $this->postJson("$url/studio", $values)->assertForbidden();
    }
}
