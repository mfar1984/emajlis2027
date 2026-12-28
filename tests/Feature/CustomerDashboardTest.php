<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Support\Seating;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->customer = $this->customer('nadia@contoh.my');
        $this->actingAs($this->customer, 'customer');
    }

    private function customer(string $email): Customer
    {
        $customer = new Customer(['name' => 'Nadia', 'email' => $email, 'phone' => '60123456789', 'locale' => 'ms']);
        $customer->forceFill(['password' => 'rahsia-besar'])->save();

        return $customer;
    }

    private function event(array $rights = [], array $values = []): Event
    {
        $event = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'starts_at' => now()->addMonth(), 'venue' => 'Dewan', ...$values]);
        $event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90, ...$rights])->save();

        return $event;
    }

    /** @return array<string, mixed> */
    private function guest(array $changes = []): array
    {
        return ['name' => 'Faiz', 'phone' => '012-345 6789', 'max' => 6, 'reply' => 'wait', 'lead' => '1', 'people' => [], ...$changes];
    }

    /** @return array<string, mixed> */
    private function table(string $id, array $changes = []): array
    {
        return ['id' => $id, 'kind' => 'table', 'shape' => 'round', 'label' => strtoupper($id), 'seats' => 10, 'role' => 'guest', 'x' => 100, 'y' => 100, 'turn' => 0, ...$changes];
    }

    /** @return array<string, mixed> */
    private function card(array $changes = []): array
    {
        return ['card' => 'mawar-senja', 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'hosts' => 'Encik Rosli', 'locale' => 'ms', 'date' => '2027-02-20', 'time' => '11:00', 'ends' => '16:00', 'venue' => 'Dewan', 'address' => null,
            'programme' => [['time' => '13:00', 'what' => 'Makan'], ['time' => '11:30', 'what' => 'Ketibaan'], ['time' => '', 'what' => '']], 'song_id' => null, 'rsvp_on' => 1, 'wishes_on' => 1, 'map_on' => 1, 'count_on' => 1, 'gift_on' => 0, ...$changes];
    }

    public function test_every_page_opens_with_and_without_the_camera(): void
    {
        $this->get('/majlis')->assertOk();

        foreach ([$this->event(), $this->event(['plan' => null, 'album_days' => 0]), $this->event(['active' => false, 'plan' => null])] as $event) {
            foreach (['', '/kad', '/pratonton', '/tetamu', '/tetamu/senarai.csv', '/meja', '/album', '/lagi', '/bayaran'] as $page) {
                $this->get("/majlis/$event->id$page")->assertOk();
            }
        }

        $this->get('/akaun')->assertOk();
        $this->get('/en/akaun')->assertOk();
        $this->get("/zh/majlis/{$this->event()->id}/meja")->assertOk()->assertInertia(fn ($page) => $page->where('text.halls.shapes.half', '半月桌')->etc());
    }

    public function test_other_customers_and_visitors_cannot_open_an_event(): void
    {
        $event = $this->event();
        $rsvp = $event->rsvps()->create(['name' => 'Faiz']);
        $mine = $event->id;
        $this->actingAs($this->customer('lain@contoh.my'), 'customer');

        foreach (['', '/kad', '/pratonton', '/tetamu', '/tetamu/senarai.csv', '/meja', '/meja/cetak', '/album', '/lagi', '/bayaran', '/kamera'] as $page) {
            $this->get("/majlis/$mine$page")->assertNotFound();
        }

        $this->post("/majlis/$mine/kad", $this->card())->assertNotFound();
        $this->put("/majlis/$mine/meja", ['items' => [], 'seats' => []])->assertNotFound();
        $this->put("/majlis/$mine/tetamu/$rsvp->id", $this->guest())->assertNotFound();
        $this->delete("/majlis/$mine/tetamu/$rsvp->id")->assertNotFound();
        $this->post("/majlis/$mine/kamera", ['plan' => 'basic'])->assertNotFound();

        // Tetamu majlis lain tidak boleh dicapai melalui majlis sendiri.
        $own = Event::query()->create(['customer_id' => auth('customer')->id(), 'name' => 'Lain', 'type' => 'resepsi']);
        $this->put("/majlis/$own->id/tetamu/$rsvp->id", $this->guest())->assertNotFound();
        $this->delete("/majlis/$own->id/tetamu/$rsvp->id")->assertNotFound();
        $this->assertModelExists($rsvp);

        auth('customer')->logout();
        $this->get("/majlis/$mine")->assertRedirect('/log-masuk');
    }

    public function test_card_changes_are_saved_and_limited_to_what_was_paid(): void
    {
        $event = $this->event();
        $this->postJson("/majlis/$event->id/kad", $this->card(['card' => 'melur']))->assertOk()->assertJsonStructure(['summary' => ['design', 'names', 'when', 'programme', 'song', 'show']]);
        $event->refresh();
        $this->assertSame(['melur', '2027-02-20 03:00', false], [$event->card, $event->starts_at->format('Y-m-d H:i'), $event->gift_on]);
        $this->assertSame([['time' => '11:30', 'what' => 'Ketibaan'], ['time' => '13:00', 'what' => 'Makan']], $event->programme);

        $this->postJson("/majlis/$event->id/kad", $this->card(['card' => 'tiada', 'name' => '', 'gift_account' => 'abc', 'song_id' => 99]))->assertJsonValidationErrors(['card', 'name', 'gift_account', 'song_id']);
        $this->postJson("/majlis/$event->id/kad", $this->card(['photo' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')]))->assertJsonValidationErrors('photo');

        $this->postJson("/majlis/$event->id/kad", $this->card(['photo' => UploadedFile::fake()->image('kami.jpg')]))->assertOk()->assertJson(['photo' => true]);
        $photo = $event->refresh()->photo;
        Storage::disk('local')->assertExists($photo);
        $this->get("/k/$event->slug/fail/gambar")->assertOk();
        $this->postJson("/majlis/$event->id/kad", $this->card(['photo_remove' => 1]))->assertJson(['photo' => false]);
        Storage::disk('local')->assertMissing($photo);
    }

    public function test_guests_are_kept_by_name_and_downloaded_safely(): void
    {
        $event = $this->event();
        $this->post("/majlis/$event->id/tetamu", $this->guest(['reply' => 'yes', 'people' => [['name' => 'Nurul', 'coming' => '1'], ['name' => '=1+1', 'coming' => '1'], ['name' => 'Sara'], ['name' => ' ']]]))->assertSessionHasNoErrors();
        $rsvp = $event->rsvps()->sole();
        $this->assertSame([3, 6, '60123456789', ['Nurul', '=1+1']], [$rsvp->pax, $rsvp->max, $rsvp->phone, $rsvp->members]);
        $this->assertSame(4, count($rsvp->people));

        $csv = $this->get("/majlis/$event->id/tetamu/senarai.csv")->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertSame(5, substr_count(trim($csv), "\n") + 1);

        $this->put("/majlis/$event->id/tetamu/$rsvp->id", $this->guest(['max' => 1, 'people' => [['name' => 'Nurul']]]))->assertSessionHasErrors('people');
        $this->put("/majlis/$event->id/tetamu/$rsvp->id", $this->guest(['name' => '', 'max' => 99]))->assertSessionHasErrors(['name', 'max']);

        $this->post("/majlis/$event->id/tetamu/had", ['guest_limit' => 2, 'open_max' => 4])->assertSessionHasErrors('guest_limit');
        $this->post("/majlis/$event->id/tetamu/had", ['guest_limit' => 300, 'open_max' => 2])->assertSessionHasNoErrors();
        $this->assertSame([300, 2], [$event->refresh()->guest_limit, $event->open_max]);

        $to = $this->post("/majlis/$event->id/tetamu/$rsvp->id/hantar")->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/60123456789?text=', $to);
        $this->assertStringContainsString($rsvp->token, urldecode($to));
        $this->assertNotNull($rsvp->refresh()->sent_at);

        $this->delete("/majlis/$event->id/tetamu/$rsvp->id")->assertSessionHasNoErrors();
        $this->assertModelMissing($rsvp);
    }

    public function test_a_large_hall_with_tags_and_half_moon_tables_is_saved(): void
    {
        $event = $this->event(values: ['guest_limit' => 600]);
        $rsvp = $event->rsvps()->create(['name' => 'Faiz', 'reply' => 'yes', 'pax' => 4]);
        $this->get("/majlis/$event->id/meja")->assertInertia(fn ($page) => $page->component('Seating')->where('data.expected', 600)->where('data.tableSeats', null)->has('data.floor.half_seats'));

        // Lebih banyak daripada had lama 200, dan lebih luas daripada kanvas lama.
        $items = array_map(fn (int $n) => $this->table("m$n", ['x' => 120 * ($n % 20) + 100, 'y' => 130 * intdiv($n, 20) + 100]), range(1, 400));
        $items[0] = $this->table('m1', ['shape' => 'half', 'seats' => 6, 'turn' => 270, 'tag' => 'Rakan sekolah']);
        $items[1]['tag'] = '';
        $this->put("/majlis/$event->id/meja", ['items' => $items, 'seats' => [$rsvp->id => 'm1'], 'expected' => 4000, 'table_seats' => 10])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertSame([400, 'half', 'Rakan sekolah', 4000, 10], [count($event->floor), $event->floor[0]['shape'], $event->floor[0]['tag'], $event->expected, $event->table_seats]);
        $this->assertArrayNotHasKey('tag', $event->floor[1]);
        $this->assertSame('M1, Rakan sekolah', Seating::label($event, $rsvp->refresh()));
        $this->get("/majlis/$event->id/tetamu")->assertSee('M1, Rakan sekolah');
        $this->assertStringContainsString('M1, Rakan sekolah', $this->get("/majlis/$event->id/tetamu/senarai.csv")->streamedContent());
        $this->get("/majlis/$event->id/meja/cetak")->assertOk()->assertInertia(fn ($page) => $page->component('Print')->where('data.items.0.tag', 'Rakan sekolah'));

        $this->put("/majlis/$event->id/meja", ['items' => [$this->table('m1', ['tag' => str_repeat('a', 41), 'turn' => 45])], 'seats' => []])->assertSessionHasErrors(['items.0.tag', 'items.0.turn']);
        $this->assertCount(400, $event->refresh()->floor);
    }

    public function test_seating_comes_only_with_the_camera(): void
    {
        $event = $this->event(['plan' => null]);
        $this->put("/majlis/$event->id/meja", ['items' => [], 'seats' => []])->assertForbidden();
        $this->get("/majlis/$event->id/meja/cetak")->assertNotFound();
    }

    public function test_camera_is_added_once_with_the_card_price_taken_off(): void
    {
        config(['services.chip.simulate' => true, 'site.card_credit' => true]);
        $event = $this->event(['plan' => null, 'active' => true]);
        $order = Order::query()->create(['customer_id' => $this->customer->id, 'event_id' => $event->id, 'status' => Order::PAID, 'total' => 2500]);
        $order->items()->create(['kind' => 'card', 'item' => 'mawar-senja', 'name' => 'Mawar senja', 'price' => 2500, 'list_price' => 2500]);

        $this->get("/majlis/$event->id/kamera")->assertOk();
        $this->post("/majlis/$event->id/kamera", ['plan' => 'tiada'])->assertSessionHasErrors('plan');
        $this->post("/majlis/$event->id/kamera", ['plan' => 'basic'])->assertRedirect();
        $this->post("/majlis/$event->id/kamera", ['plan' => 'basic'])->assertRedirect();

        $pending = Order::query()->where('status', Order::PENDING)->sole();
        $this->assertSame(config('site.plans.basic.price') * 100 - $event->refresh()->cardPaid(), $pending->total);

        $withCamera = $this->event();
        $this->post("/majlis/$withCamera->id/kamera", ['plan' => 'basic'])->assertForbidden();
    }

    public function test_account_changes_need_the_current_password_when_they_open_the_account(): void
    {
        $data = ['name' => 'Nadia Rosli', 'email' => 'nadia@contoh.my', 'phone' => '0198765432', 'locale' => 'ms'];
        $this->post('/akaun', $data)->assertSessionHasNoErrors();
        $this->assertSame(['Nadia Rosli', '60198765432'], [$this->customer->refresh()->name, $this->customer->phone]);

        $this->post('/akaun', [...$data, 'email' => 'baru@contoh.my'])->assertSessionHasErrors('password');
        $this->post('/akaun', [...$data, 'new_password' => 'kata-baharu', 'password' => 'salah'])->assertSessionHasErrors('password');
        $this->post('/akaun', [...$data, 'new_password' => 'kata-baharu', 'password' => 'rahsia-besar'])->assertSessionHasNoErrors();
        $this->assertTrue(password_verify('kata-baharu', $this->customer->refresh()->password));
    }

    /**
     * Setiap laluan diuji daripada senarai laluan, jadi laluan baharu yang terlupa dikunci akan gagal di sini.
     */
    public function test_every_event_route_is_closed_to_visitors_and_other_customers(): void
    {
        $theirs = Event::query()->create(['customer_id' => Customer::query()->create(['name' => 'Lain', 'email' => 'mangsa@contoh.my', 'phone' => '60111111111', 'locale' => 'ms'])->id, 'name' => 'Majlis Rahsia', 'type' => 'resepsi', 'card' => 'melur']);
        $theirs->forceFill(['active' => true, 'plan' => 'basic'])->save();
        $rsvp = $theirs->rsvps()->create(['name' => 'Keluarga Rahsia', 'max' => 4]);
        $photo = $theirs->media()->create(['kind' => 'photo', 'disk' => 'local', 'path' => 'majlis/rahsia.jpg', 'mime' => 'image/jpeg', 'size' => 1]);
        $thief = Customer::query()->create(['name' => 'Pencuri', 'email' => 'pencuri@contoh.my', 'phone' => '60122222222', 'locale' => 'ms']);
        $own = Event::query()->create(['customer_id' => $thief->id, 'name' => 'Sendiri', 'type' => 'resepsi', 'card' => 'melur']);
        $own->forceFill(['active' => true, 'plan' => 'basic'])->save();
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'majlis/{event}'));
        $this->assertGreaterThan(50, $routes->count());
        auth('customer')->logout();
        $call = fn ($route, Event $event) => $this->call($route->methods()[0], '/'.str_replace(['{event}', '{rsvp}', '{media}'], [$event->id, $rsvp->id, $photo->id], $route->uri()));

        foreach ($routes as $route) {
            $this->assertStringContainsString('log-masuk', (string) $call($route, $theirs)->headers->get('Location'), $route->uri());
        }

        $this->actingAs($thief, 'customer');

        foreach ($routes as $route) {
            $this->assertSame(404, $call($route, $theirs)->status(), $route->uri());

            if (preg_match('/{(rsvp|media)}/', $route->uri())) {
                $this->assertSame(404, $call($route, $own)->status(), $route->uri());
            }
        }

        $this->assertSame(['Keluarga Rahsia', null], [$rsvp->refresh()->name, $rsvp->sent_at]);
        $this->assertModelExists($photo);
    }
}
