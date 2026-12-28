<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\FloorPlan;
use App\Models\Order;
use App\Models\Rsvp;
use App\Models\Staff;
use App\Support\Sales;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->event(['name' => 'Semalam', 'starts_at' => '2027-01-08 03:00:00']);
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
        $save = fn (array $items, array $seats) => $this->put("http://localhost/events/$event->id/tables", ['items' => $items, 'seats' => $seats]);
        $save([$this->table('m1', 8)], [$faiz->id => 'm1', $geng->id => 'm1'])->assertSessionHasErrors('seats');
        $this->assertNull($event->refresh()->floor);

        $save([$this->table('m1', 10, ['reserved' => true])], [$faiz->id => 'm1', $geng->id => 'tiada', $rosnah->id => 'm1'])->assertSessionHasNoErrors();
        $this->assertSame(['m1', null, null], [$faiz->refresh()->seat_table, $geng->refresh()->seat_table, $rosnah->refresh()->seat_table]);
        $this->assertTrue($event->refresh()->floor[0]['reserved']);
        $this->get("http://portal.localhost/events/$event->id?tab=rsvp")->assertInertia(fn ($page) => $page->where('data.totals', ['yes' => 10, 'maybe' => 0, 'no' => 1, 'wait' => 0, 'unseated' => 6]));

        // Keluarga yang bertambah mesti dipilih mejanya semula, dan meja yang dibuang mengosongkan tempat.
        $this->put("http://portal.localhost/events/$event->id/rsvps/$faiz->id", ['name' => 'Faiz', 'reply' => 'yes', 'pax' => 9, 'members' => []])->assertSessionHasNoErrors();
        $this->assertNull($faiz->refresh()->seat_table);

        $other = $this->event(['name' => 'Lain']);
        $this->put("http://portal.localhost/events/$other->id/rsvps/$faiz->id", ['name' => 'X', 'reply' => 'yes', 'pax' => 1, 'members' => []])->assertNotFound();
        $this->delete("http://portal.localhost/events/$event->id/rsvps/$faiz->id")->assertSessionHasNoErrors();
        $save(FloorPlan::query()->first()->items, [])->assertSessionHasNoErrors();
    }

    public function test_staff_and_the_customer_change_the_same_floor_plan(): void
    {
        $event = $this->event(['floor' => [$this->table('m1', 10, ['colour' => 'teal'])]]);
        $rsvp = $event->rsvps()->create(['name' => 'Faiz', 'reply' => 'yes', 'pax' => 2, 'seat_table' => 'm1', 'seat_order' => 0]);
        $url = "http://portal.localhost/events/$event->id";
        $stamp = $this->get("$url?tab=seating")->assertInertia(fn ($page) => $page->where('data.items.0.colour', 'teal')->where('data.parties.0.order', 0))->viewData('page')['props']['data']['stamp'];
        $before = ['stamp' => $stamp, 'moved' => true, 'seats' => [$rsvp->id => 'm1']];

        $this->put("$url/seating", ['items' => [$this->table('m1', 10), $this->table('m2', 8, ['x' => 400])], 'seats' => [$rsvp->id => 'm2'], 'before' => $before])->assertSessionHasNoErrors();
        $this->assertSame('m2', $rsvp->refresh()->seat_table);
        $this->assertDatabaseHas('audit_logs', ['event' => 'event_seating_updated', 'subject' => $event->name]);

        // Halaman pelanggan yang dibuka sebelum itu tidak menulis semula perubahan staf.
        $this->actingAs($event->customer, 'customer')->put("http://localhost/events/$event->id/tables", ['items' => [], 'seats' => [], 'before' => $before])->assertSessionHasErrors('seats');
        $this->assertCount(2, $event->refresh()->floor);

        $this->actingAs(Staff::factory()->can(['events.view'])->create(), 'staff');
        $this->get("$url?tab=seating")->assertOk();
        $this->put("$url/seating", ['items' => [], 'seats' => []])->assertForbidden();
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

        $this->delete("http://portal.localhost/events/$event->id")->assertForbidden();
        $this->delete("http://portal.localhost/customers/$event->customer_id")->assertForbidden();
    }
}
