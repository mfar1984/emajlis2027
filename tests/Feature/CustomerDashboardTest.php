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
        $this->get('/events')->assertOk();

        foreach ([$this->event(), $this->event(['plan' => null, 'album_days' => 0]), $this->event(['active' => false, 'plan' => null])] as $event) {
            foreach (['', '/card', '/preview', '/guests', '/guests/list.csv', '/tables', '/album', '/more', '/payments'] as $page) {
                $this->get("/events/$event->id$page")->assertOk();
            }
        }

        $this->get('/account')->assertOk();
        auth('customer')->user()->update(['locale' => 'zh']);
        $this->get("/zh/events/{$this->event()->id}/tables")->assertOk()->assertInertia(fn ($page) => $page->where('text.halls.shapes.half', '半月桌')->etc());
    }

    public function test_other_customers_and_visitors_cannot_open_an_event(): void
    {
        $event = $this->event();
        $rsvp = $event->rsvps()->create(['name' => 'Faiz']);
        $mine = $event->id;
        $this->actingAs($this->customer('lain@contoh.my'), 'customer');

        foreach (['', '/card', '/preview', '/guests', '/guests/list.csv', '/tables', '/tables/print', '/album', '/more', '/payments', '/camera'] as $page) {
            $this->get("/events/$mine$page")->assertNotFound();
        }

        $this->post("/events/$mine/card", $this->card())->assertNotFound();
        $this->put("/events/$mine/tables", ['items' => [], 'seats' => []])->assertNotFound();
        $this->put("/events/$mine/guests/$rsvp->id", $this->guest())->assertNotFound();
        $this->delete("/events/$mine/guests/$rsvp->id")->assertNotFound();
        $this->post("/events/$mine/camera", ['plan' => 'basic'])->assertNotFound();

        // Tetamu majlis lain tidak boleh dicapai melalui majlis sendiri.
        $own = Event::query()->create(['customer_id' => auth('customer')->id(), 'name' => 'Lain', 'type' => 'resepsi']);
        $this->put("/events/$own->id/guests/$rsvp->id", $this->guest())->assertNotFound();
        $this->delete("/events/$own->id/guests/$rsvp->id")->assertNotFound();
        $this->assertModelExists($rsvp);

        auth('customer')->logout();
        $this->get("/events/$mine")->assertRedirect('/login');
    }

    public function test_card_changes_are_saved_and_limited_to_what_was_paid(): void
    {
        $event = $this->event();
        $this->postJson("/events/$event->id/card", $this->card(['card' => 'melur']))->assertOk()->assertJsonStructure(['summary' => ['design', 'names', 'when', 'programme', 'song', 'show']]);
        $event->refresh();
        $this->assertSame(['melur', '2027-02-20 03:00', false], [$event->card, $event->starts_at->format('Y-m-d H:i'), $event->gift_on]);
        $this->assertSame([['time' => '11:30', 'what' => 'Ketibaan'], ['time' => '13:00', 'what' => 'Makan']], $event->programme);

        $this->postJson("/events/$event->id/card", $this->card(['card' => 'tiada', 'name' => '', 'gift_account' => 'abc', 'song_id' => 99]))->assertJsonValidationErrors(['card', 'name', 'gift_account', 'song_id']);
        $this->postJson("/events/$event->id/card", $this->card(['photo' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')]))->assertJsonValidationErrors('photo');

        $this->postJson("/events/$event->id/card", $this->card(['photo' => UploadedFile::fake()->image('kami.jpg')]))->assertOk()->assertJson(['photo' => true]);
        $photo = $event->refresh()->photo;
        Storage::disk('local')->assertExists($photo);
        $this->get("/k/$event->slug/file/photo")->assertOk();
        $this->postJson("/events/$event->id/card", $this->card(['photo_remove' => 1]))->assertJson(['photo' => false]);
        Storage::disk('local')->assertMissing($photo);
    }

    public function test_guests_are_kept_by_name_and_downloaded_safely(): void
    {
        $event = $this->event();
        $this->post("/events/$event->id/guests", $this->guest(['reply' => 'yes', 'people' => [['name' => 'Nurul', 'coming' => '1'], ['name' => '=1+1', 'coming' => '1'], ['name' => 'Sara'], ['name' => ' ']]]))->assertSessionHasNoErrors();
        $rsvp = $event->rsvps()->sole();
        $this->assertSame([3, 6, '60123456789', ['Nurul', '=1+1']], [$rsvp->pax, $rsvp->max, $rsvp->phone, $rsvp->members]);
        $this->assertSame(4, count($rsvp->people));

        $csv = $this->get("/events/$event->id/guests/list.csv")->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertSame(5, substr_count(trim($csv), "\n") + 1);

        $this->put("/events/$event->id/guests/$rsvp->id", $this->guest(['max' => 1, 'people' => [['name' => 'Nurul']]]))->assertSessionHasErrors('people');
        $this->put("/events/$event->id/guests/$rsvp->id", $this->guest(['name' => '', 'max' => 99]))->assertSessionHasErrors(['name', 'max']);

        $this->post("/events/$event->id/guests/limits", ['guest_limit' => 2, 'open_max' => 4])->assertSessionHasErrors('guest_limit');
        $this->post("/events/$event->id/guests/limits", ['guest_limit' => 300, 'open_max' => 2])->assertSessionHasNoErrors();
        $this->assertSame([300, 2], [$event->refresh()->guest_limit, $event->open_max]);

        $to = $this->post("/events/$event->id/guests/$rsvp->id/send")->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/60123456789?text=', $to);
        $this->assertStringContainsString($rsvp->token, urldecode($to));
        $this->assertNotNull($rsvp->refresh()->sent_at);

        $this->delete("/events/$event->id/guests/$rsvp->id")->assertSessionHasNoErrors();
        $this->assertModelMissing($rsvp);
    }

    public function test_a_large_hall_with_tags_and_half_moon_tables_is_saved(): void
    {
        $event = $this->event(values: ['guest_limit' => 600]);
        $rsvp = $event->rsvps()->create(['name' => 'Faiz', 'reply' => 'yes', 'pax' => 4]);
        $this->get("/events/$event->id/tables")->assertInertia(fn ($page) => $page->component('Seating')->where('data.expected', 600)->where('data.tableSeats', null)->has('data.floor.half_seats'));

        // Lebih banyak daripada had lama 200, dan lebih luas daripada kanvas lama.
        $items = array_map(fn (int $n) => $this->table("m$n", ['x' => 120 * ($n % 20) + 100, 'y' => 130 * intdiv($n, 20) + 100]), range(1, 400));
        $items[0] = $this->table('m1', ['shape' => 'half', 'seats' => 6, 'turn' => 270, 'tag' => 'Rakan sekolah']);
        $items[1]['tag'] = '';
        $this->put("/events/$event->id/tables", ['items' => $items, 'seats' => [$rsvp->id => 'm1'], 'expected' => 4000, 'table_seats' => 10])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertSame([400, 'half', 'Rakan sekolah', 4000, 10], [count($event->floor), $event->floor[0]['shape'], $event->floor[0]['tag'], $event->expected, $event->table_seats]);
        $this->assertArrayNotHasKey('tag', $event->floor[1]);
        $this->assertSame('M1, Rakan sekolah', Seating::label($event, $rsvp->refresh()));
        $this->get("/events/$event->id/guests")->assertSee('M1, Rakan sekolah');
        $this->assertStringContainsString('M1, Rakan sekolah', $this->get("/events/$event->id/guests/list.csv")->streamedContent());
        $this->get("/events/$event->id/tables/print")->assertOk()->assertInertia(fn ($page) => $page->component('Print')->where('data.items.0.tag', 'Rakan sekolah'));

        $this->put("/events/$event->id/tables", ['items' => [$this->table('m1', ['tag' => str_repeat('a', 41), 'turn' => 45])], 'seats' => []])->assertSessionHasErrors(['items.0.tag', 'items.0.turn']);
        $this->assertCount(400, $event->refresh()->floor);
    }

    public function test_the_floor_plan_is_free_without_the_camera(): void
    {
        $event = $this->event(['plan' => null]);
        $rsvp = $event->rsvps()->create(['name' => 'Faiz', 'reply' => 'yes', 'pax' => 2]);
        $this->get("/events/$event->id/tables")->assertOk()->assertInertia(fn ($page) => $page->component('Seating')->where('locked', false));
        $this->put("/events/$event->id/tables", ['items' => [$this->table('m1')], 'seats' => [$rsvp->id => 'm1']])->assertSessionHasNoErrors();
        $this->assertSame('m1', $rsvp->refresh()->seat_table);
        $this->get("/events/$event->id/tables/print")->assertOk();
        $this->get("/events/$event->id/guests")->assertSee('M1');
        $this->get("/events/$event->id")->assertSee("/events/$event->id/tables");
    }

    public function test_tables_and_markers_take_any_name_and_a_colour(): void
    {
        $event = $this->event();
        $save = fn (array ...$items) => $this->put("/events/$event->id/tables", ['items' => $items, 'seats' => []]);
        $marker = fn (array $changes) => ['id' => 'k1', 'kind' => 'marker', 'what' => 'pelamin', 'x' => 200, 'y' => 60, 'turn' => 0, ...$changes];

        $save($this->table('m1', ['label' => 'Keluarga pengantin lelaki', 'colour' => 'teal']), $this->table('m2', ['x' => 400, 'colour' => null]), $marker(['name' => 'Singgahsana Nisa']), $marker(['id' => 'k2', 'what' => 'other', 'name' => '']))->assertSessionHasNoErrors();
        $floor = $event->refresh()->floor;
        $this->assertSame(['Keluarga pengantin lelaki', 'teal', 'Singgahsana Nisa', 'other'], [$floor[0]['label'], $floor[0]['colour'], $floor[2]['name'], $floor[3]['what']]);
        $this->assertArrayNotHasKey('colour', $floor[1]);
        $this->assertArrayNotHasKey('name', $floor[3]);

        $save($this->table('m1', ['label' => str_repeat('a', 41), 'colour' => 'red;']), $marker(['name' => str_repeat('a', 41)]))->assertSessionHasErrors(['items.0.label', 'items.0.colour', 'items.1.name']);
    }

    public function test_families_keep_their_order_around_the_table(): void
    {
        $event = $this->event();
        [$a, $b, $c] = array_map(fn (string $name) => $event->rsvps()->create(['name' => $name, 'reply' => 'yes', 'pax' => 2])->id, ['A', 'B', 'C']);
        $save = fn (array $seats, array $order, array $more = []) => $this->put("/events/$event->id/tables", ['items' => [$this->table('m1'), $this->table('m2', ['x' => 400])], 'seats' => $seats, 'order' => $order, ...$more]);
        $order = fn () => $event->rsvps()->orderBy('id')->pluck('seat_order')->all();

        $save([$a => 'm1', $b => 'm1', $c => null], [$a => 1, $b => 0, $c => 4])->assertSessionHasNoErrors();
        $this->assertSame([1, 0, null], $order());

        // Dipindahkan ke meja lain. Giliran yang tidak disentuh di sini kekal seperti yang disimpan oleh orang lain.
        $event->rsvps()->whereKey($b)->update(['seat_order' => 3]);
        $stamp = $this->get("/events/$event->id/tables")->viewData('page')['props']['data']['stamp'];
        $save([$a => 'm2', $b => 'm1', $c => null], [$a => 0, $b => 0, $c => null], ['before' => ['stamp' => $stamp, 'moved' => false, 'seats' => [$a => 'm1', $b => 'm1', $c => null], 'order' => [$a => 1, $b => 0, $c => null]]])->assertSessionHasNoErrors();
        $this->assertSame([0, 3, null], $order());
        $this->assertSame('m2', $event->rsvps()->find($a)->seat_table);

        $save([$a => 'm1'], [$a => -1])->assertSessionHasErrors("order.$a");
    }

    public function test_camera_is_added_once_with_the_card_price_taken_off(): void
    {
        config(['services.chip.simulate' => true, 'site.card_credit' => true]);
        $event = $this->event(['plan' => null, 'active' => true]);
        $order = Order::query()->create(['customer_id' => $this->customer->id, 'event_id' => $event->id, 'status' => Order::PAID, 'total' => 2500]);
        $order->items()->create(['kind' => 'card', 'item' => 'mawar-senja', 'name' => 'Mawar senja', 'price' => 2500, 'list_price' => 2500]);

        $this->get("/events/$event->id/camera")->assertOk();
        $this->post("/events/$event->id/camera", ['plan' => 'tiada'])->assertSessionHasErrors('plan');
        $this->post("/events/$event->id/camera", ['plan' => 'basic'])->assertRedirect();
        $this->post("/events/$event->id/camera", ['plan' => 'basic'])->assertRedirect();

        $pending = Order::query()->where('status', Order::PENDING)->sole();
        $this->assertSame(config('site.plans.basic.price') * 100 - $event->refresh()->cardPaid(), $pending->total);

        $withCamera = $this->event();
        $this->post("/events/$withCamera->id/camera", ['plan' => 'basic'])->assertForbidden();
    }

    public function test_account_changes_need_the_current_password_when_they_open_the_account(): void
    {
        $data = ['name' => 'Nadia Rosli', 'email' => 'nadia@contoh.my', 'phone' => '0198765432', 'locale' => 'ms'];
        $this->post('/account', $data)->assertSessionHasNoErrors();
        $this->assertSame(['Nadia Rosli', '60198765432'], [$this->customer->refresh()->name, $this->customer->phone]);

        $this->post('/account', [...$data, 'email' => 'baru@contoh.my'])->assertSessionHasErrors('password');
        $this->post('/account', [...$data, 'new_password' => 'kata-baharu', 'password' => 'salah'])->assertSessionHasErrors('password');
        $this->post('/account', [...$data, 'new_password' => 'kata-baharu', 'password' => 'rahsia-besar'])->assertSessionHasNoErrors();
        $this->assertTrue(password_verify('kata-baharu', $this->customer->refresh()->password));
    }

    /**
     * Setiap laluan diuji daripada senarai laluan (kumpulan bahasa lain memakai fail laluan yang sama), jadi laluan baharu yang terlupa dikunci akan gagal di sini.
     */
    public function test_every_event_route_is_closed_to_visitors_and_other_customers(): void
    {
        $theirs = Event::query()->create(['customer_id' => Customer::query()->create(['name' => 'Lain', 'email' => 'mangsa@contoh.my', 'phone' => '60111111111', 'locale' => 'ms'])->id, 'name' => 'Majlis Rahsia', 'type' => 'resepsi', 'card' => 'melur']);
        $theirs->forceFill(['active' => true, 'plan' => 'basic'])->save();
        $rsvp = $theirs->rsvps()->create(['name' => 'Keluarga Rahsia', 'max' => 4]);
        $photo = $theirs->media()->create(['kind' => 'photo', 'disk' => 'local', 'path' => 'majlis/rahsia.jpg', 'mime' => 'image/jpeg', 'size' => 1]);
        $helper = $theirs->helpers()->create(['name' => 'Pasangan', 'role' => 'all']);
        $thief = Customer::query()->create(['name' => 'Pencuri', 'email' => 'pencuri@contoh.my', 'phone' => '60122222222', 'locale' => 'ms']);
        $own = Event::query()->create(['customer_id' => $thief->id, 'name' => 'Sendiri', 'type' => 'resepsi', 'card' => 'melur']);
        $own->forceFill(['active' => true, 'plan' => 'basic'])->save();
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'events/{event}') && str_starts_with((string) $route->getName(), 'main.'));
        $this->assertGreaterThan(25, $routes->count());
        auth('customer')->logout();
        $call = fn ($route, Event $event) => $this->call($route->methods()[0], '/'.str_replace(['{event}', '{rsvp}', '{media}', '{helper}'], [$event->id, $rsvp->id, $photo->id, $helper->id], $route->uri()));

        foreach ($routes as $route) {
            $this->assertStringContainsString('/login', (string) $call($route, $theirs)->headers->get('Location'), $route->uri());
        }

        $this->actingAs($thief, 'customer');

        foreach ($routes as $route) {
            $this->assertSame(404, $call($route, $theirs)->status(), $route->uri());

            if (preg_match('/{(rsvp|media|helper)}/', $route->uri())) {
                $this->assertSame(404, $call($route, $own)->status(), $route->uri());
            }
        }

        $this->assertSame(['Keluarga Rahsia', null], [$rsvp->refresh()->name, $rsvp->sent_at]);
        $this->assertModelExists($photo);
        $this->assertModelExists($helper);
    }
}
