<?php

namespace Tests\Feature;

use App\Http\Middleware\OwnEvent;
use App\Models\Customer;
use App\Models\Event;
use App\Models\EventActivity;
use App\Models\EventHelper;
use App\Models\Media;
use App\Models\Order;
use App\Models\Rsvp;
use App\Notifications\HelperInvite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use ReflectionClassConstant;
use Tests\TestCase;

/**
 * Urus bersama: jemputan, had setiap peranan, dan akses yang tamat apabila pembantu dibuang.
 */
class HelperTest extends TestCase
{
    use RefreshDatabase;

    private Customer $owner;

    private Customer $partner;

    private Event $event;

    private Rsvp $rsvp;

    private Media $photo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        config(['services.chip.simulate' => true]);
        $this->owner = $this->customer('Sofea', 'sofea@contoh.my');
        $this->partner = $this->customer('Danial', 'danial@contoh.my');
        $this->event = Event::query()->create(['customer_id' => $this->owner->id, 'name' => 'Danial & Sofea', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'starts_at' => now()->addMonth(), 'venue' => 'Dewan',
            'programme' => [['time' => '11:00', 'what' => 'Ketibaan']]]);
        $this->event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90, 'hall_display' => true, 'recap_on' => true])->save();
        $this->rsvp = $this->event->rsvps()->create(['name' => 'Keluarga Faiz', 'phone' => '60123456789', 'max' => 4, 'reply' => 'yes', 'pax' => 2]);
        Storage::disk('local')->put('majlis/a.jpg', 'gambar');
        $this->photo = $this->event->media()->create(['kind' => 'photo', 'disk' => 'local', 'path' => 'majlis/a.jpg', 'mime' => 'image/jpeg', 'size' => 1]);
    }

    private function customer(string $name, string $email): Customer
    {
        $customer = new Customer(['name' => $name, 'email' => $email, 'phone' => '60123456789', 'locale' => 'ms']);
        $customer->forceFill(['password' => 'rahsia-besar'])->save();

        return $customer;
    }

    /** Pelayar yang berasingan bagi setiap orang. */
    private function as(Customer $customer): static
    {
        $this->flushSession();

        return $this->actingAs($customer, 'customer');
    }

    private function helper(string $role): EventHelper
    {
        $helper = $this->event->helpers()->make(['name' => 'Danial', 'role' => $role]);
        $helper->forceFill(['customer_id' => $this->partner->id, 'joined_at' => now()])->save();

        return $helper;
    }

    private function invite(string $role = 'all', array $more = []): EventHelper
    {
        $this->as($this->owner)->post("/events/{$this->event->id}/helpers", ['name' => 'Danial', 'role' => $role, ...$more])->assertSessionHasNoErrors();

        return $this->event->helpers()->latest('id')->first();
    }

    private function path(EventHelper $helper): string
    {
        return "/invitations/$helper->token";
    }

    public function test_an_invitation_link_lets_a_new_person_register_and_join_once(): void
    {
        $helper = $this->invite('guests');
        $path = $this->path($helper);
        $this->get("/events/{$this->event->id}/helpers")->assertOk()->assertSee(rawurlencode("http://localhost$path"));
        $this->get($path)->assertOk()->assertSee(__('bantu.own'));
        $this->post($path)->assertRedirect($path);
        auth('customer')->logout();

        $this->get($path)->assertOk()->assertSee('Sofea')->assertDontSee('Keluarga Faiz')->assertSessionHas('url.intended', url($path));
        $this->post($path)->assertRedirect('/login');
        $this->get($path);
        $this->post('/register', ['name' => 'Rohana', 'email' => 'rohana@contoh.my', 'phone' => '0123456789', 'password' => 'rahsia-besar'])->assertRedirect($path);
        $this->get("/events/{$this->event->id}")->assertNotFound();
        $this->get($path)->assertOk()->assertSee('rohana@contoh.my');
        $this->post($path)->assertRedirect("/events/{$this->event->id}");
        $this->get("/events/{$this->event->id}/guests")->assertOk()->assertSee('Keluarga Faiz');
        $this->get('/events')->assertOk()->assertSee('Danial &amp; Sofea', false);

        $helper->refresh();
        $this->assertSame([null, 'rohana@contoh.my'], [$helper->token, $helper->customer->email]);

        // Pautan yang sama tidak boleh dipakai oleh orang kedua.
        $this->as($this->partner)->get($path)->assertNotFound()->assertDontSee('Danial &amp; Sofea', false);
        $this->post($path)->assertRedirect($path);
        $this->get("/events/{$this->event->id}")->assertNotFound();
    }

    public function test_expired_renewed_and_cancelled_links_do_not_open(): void
    {
        $helper = $this->invite();
        $old = $this->path($helper);
        $this->travel(8)->days();
        $this->get("/events/{$this->event->id}/helpers")->assertOk()->assertSee(__('bantu.expired'))->assertDontSee($helper->token);
        $this->as($this->partner)->get($old)->assertNotFound();
        $this->post($old)->assertRedirect($old);

        $this->as($this->owner)->post("/events/{$this->event->id}/helpers/$helper->id/link")->assertSessionHasNoErrors();
        $new = $this->path($helper->refresh());
        $this->as($this->partner)->get($old)->assertNotFound();
        $this->get($new)->assertOk();

        $this->as($this->owner)->delete("/events/{$this->event->id}/helpers/$helper->id")->assertSessionHasNoErrors();
        $this->as($this->partner)->get($new)->assertNotFound();
        $this->post($new);
        $this->get("/events/{$this->event->id}")->assertNotFound();
    }

    public function test_one_person_joins_an_event_once(): void
    {
        $this->helper('view');
        $second = $this->invite('all');
        $this->as($this->partner)->get($this->path($second))->assertRedirect("/events/{$this->event->id}");
        $this->post($this->path($second));
        $this->assertSame(1, $this->partner->helping()->count());
        $this->assertSame('view', $this->partner->helping()->sole()->role);
        $this->assertNotNull($second->refresh()->token);
    }

    /**
     * Setiap laluan majlis disemak dengan setiap peranan. Laluan baharu yang tidak disenaraikan di sini menggagalkan ujian ini jika ia terbuka.
     */
    public function test_each_role_opens_only_what_it_was_given(): void
    {
        $look = ['GET ', 'GET more', 'GET preview', 'GET guests', 'GET guests/list.csv', 'GET tables', 'GET tables/print', 'POST leave'];
        $guests = ['POST guests', 'POST guests/limits', 'PUT guests/{rsvp}', 'DELETE guests/{rsvp}', 'POST guests/{rsvp}/send', 'PUT tables'];
        $album = ['GET album', 'GET album/all.zip', 'GET album/{media}', 'GET qr-cards', 'GET try-camera'];
        $rest = ['GET card', 'POST card', 'POST details', 'POST card/place', 'POST card/wish', 'POST album', 'POST album/hours', 'POST album/{media}', 'POST album/{media}/turn', 'DELETE album/{media}', 'GET screen', 'POST screen', 'GET screen/items', 'POST screen/items', 'GET screen/try', 'GET screen/design', 'POST screen/design', 'GET screen/files/{file}', 'GET screen/draw', 'POST screen/draw', 'GET video', 'POST video', 'GET video/photos/{media}'];
        $open = ['all' => [...$look, ...$guests, ...$album, ...$rest], 'guests' => [...$look, ...$guests], 'view' => [...$look, ...$album]];
        $closed = ['GET payments', 'GET camera', 'POST camera', 'POST screen/buy', 'POST screen/link', 'POST video/buy', 'GET helpers', 'POST helpers', 'PUT helpers/{helper}', 'DELETE helpers/{helper}', 'POST helpers/{helper}/link'];

        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'events/{event}') && str_starts_with((string) $route->getName(), 'main.'));
        $names = $routes->map(fn ($route) => $route->methods()[0].' '.ltrim(substr($route->uri(), strlen('events/{event}')), '/'));
        $this->assertEqualsCanonicalizing([...$open['all'], ...$closed], $names->values()->all());

        foreach ($open as $role => $allowed) {
            foreach ($names as $name) {
                EventHelper::query()->delete();
                $helper = $this->helper($role);
                $rsvp = $this->event->rsvps()->create(['name' => 'Sementara', 'phone' => '60123456789']);
                $photo = $this->event->media()->create(['kind' => 'photo', 'disk' => 'local', 'path' => 'majlis/a.jpg', 'mime' => 'image/jpeg', 'size' => 1]);
                Storage::disk('local')->put('majlis/a.jpg', "\xFF\xD8gambar");
                [$method, $page] = explode(' ', $name);
                Storage::disk('local')->put('skrin/logo.png', 'logo');
                $this->event->forceFill(['screen_decor' => ['logos' => [['path' => 'skrin/logo.png', 'x' => 50, 'y' => 50, 'size' => 10, 'plate' => false]]]])->save();
                // Butiran hanya wujud bagi acara kamera sahaja, yang sebaliknya tiada kad atau tetamu.
                $this->event->update(['camera_only' => $page === 'details']);
                $this->as($this->partner);
                $status = $this->call($method, rtrim("/events/{$this->event->id}/".str_replace(['{rsvp}', '{media}', '{helper}', '{file}'], [$rsvp->id, $photo->id, $helper->id, 'logo'], $page), '/'))->getStatusCode();
                in_array($name, $allowed, true) ? $this->assertContains($status, [200, 302], "$role $name") : $this->assertSame(403, $status, "$role $name");
            }
        }

        $this->assertSame(0, Order::query()->count());
    }

    public function test_pages_do_not_offer_what_a_helper_cannot_do(): void
    {
        $id = $this->event->id;
        $helper = $this->helper('view');
        Order::query()->create(['customer_id' => $this->owner->id, 'event_id' => $id, 'total' => 9900]);
        $token = Order::query()->sole()->token;
        $this->as($this->partner);

        foreach (['all', 'guests', 'view'] as $role) {
            $helper->update(['role' => $role]);

            foreach (['', '/more', '/guests'] as $page) {
                $this->get("/events/$id$page")->assertOk()->assertDontSee("/events/$id/payments")->assertDontSee("/events/$id/helpers")->assertDontSee($token);
            }
        }

        $this->get("/events/$id/guests")->assertDontSee(__('urus.guest.add'))->assertDontSee('x-ref="borang"', false);
        $this->get("/events/$id/album")->assertDontSee(__('album.settings'))->assertDontSee(__('album.delete'));
        $this->get("/events/$id/tables")->assertInertia(fn ($page) => $page->where('locked', true)->etc());
        $this->get("/events/$id")->assertDontSee("/events/$id/card")->assertDontSee(__('urus.steps'));

        $helper->update(['role' => 'guests']);
        $this->get("/events/$id")->assertDontSee("/events/$id/album")->assertDontSee("/events/$id/screen");
        $this->get("/events/$id/tables")->assertInertia(fn ($page) => $page->where('locked', false)->etc());

        // Majlis yang belum dibayar: pautan bayaran pemilik tidak ditunjukkan kepada pembantu.
        $this->event->forceFill(['active' => false, 'plan' => null, 'hall_display' => false])->save();
        $helper->update(['role' => 'all']);

        foreach (['/events', "/events/$id", "/events/$id/more", "/events/$id/card", "/events/$id/tables", "/events/$id/album", "/events/$id/screen"] as $page) {
            $this->get($page)->assertOk()->assertDontSee($token)->assertDontSee("/events/$id/camera");
        }
    }

    public function test_removing_or_leaving_ends_access_at_once(): void
    {
        $id = $this->event->id;
        $helper = $this->helper('all');
        $pages = ['', '/card', '/preview', '/guests', '/guests/list.csv', '/tables', '/album', "/album/{$this->photo->id}", '/album/all.zip', '/screen', '/screen/items'];
        $this->event->forceFill(['screen_token' => 'abcd-efgh-jkmn'])->save();
        $this->as($this->partner);

        foreach ($pages as $page) {
            $this->assertSame(200, $this->get("/events/$id$page")->getStatusCode(), $page);
        }

        $this->as($this->owner)->from("/events/$id/helpers")->delete("/events/$id/helpers/$helper->id")->assertSessionHasNoErrors();
        $this->get("/events/$id/helpers")->assertSee(__('bantu.screen', ['name' => 'Danial']));
        $this->as($this->partner);

        foreach ($pages as $page) {
            $this->get("/events/$id$page")->assertNotFound();
        }

        $this->put("/events/$id/guests/{$this->rsvp->id}", ['name' => 'Diubah'])->assertNotFound();
        $this->assertSame('Keluarga Faiz', $this->rsvp->refresh()->name);

        $this->helper('guests');
        $this->post("/events/$id/leave")->assertRedirect('/events');
        $this->get("/events/$id")->assertNotFound();
        $this->as($this->owner)->post("/events/$id/leave")->assertNotFound();
    }

    public function test_the_owner_is_told_when_someone_who_knew_the_screen_link_loses_access(): void
    {
        $id = $this->event->id;
        $this->event->forceFill(['screen_token' => 'abcd-efgh-jkmn'])->save();
        $warning = __('bantu.screen', ['name' => 'Danial']);

        // Diturunkan peranannya dahulu, kemudian berhenti sendiri.
        $helper = $this->helper('all');
        $this->as($this->partner)->get("/events/$id/screen")->assertOk()->assertDontSee("/events/$id/screen/link");
        $this->as($this->owner)->put("/events/$id/helpers/$helper->id", ['role' => 'view']);
        $this->get("/events/$id/helpers")->assertSee($warning);
        $this->get("/events/$id/screen")->assertSee($warning)->assertSee("/events/$id/screen/link");
        $this->post("/events/$id/screen/link");
        $this->get("/events/$id/helpers")->assertDontSee($warning);

        $helper->refresh()->update(['role' => 'all']);
        $this->as($this->partner)->post("/events/$id/leave");
        $this->as($this->owner)->get("/events/$id/helpers")->assertSee($warning);
        $this->event->refresh()->forceFill(['screen_known_by' => null])->save();

        // Yang tidak pernah boleh membuka skrin tidak menimbulkan amaran.
        $guests = $this->helper('guests');
        $this->delete("/events/$id/helpers/$guests->id");
        $this->assertNull($this->event->refresh()->screen_known_by);
    }

    public function test_a_smaller_role_applies_at_once(): void
    {
        $id = $this->event->id;
        $helper = $this->helper('all');
        $this->as($this->owner)->put("/events/$id/helpers/$helper->id", ['role' => 'pemilik'])->assertSessionHasErrors('role');
        $this->put("/events/$id/helpers/$helper->id", ['role' => 'view'])->assertSessionHasNoErrors();
        $this->as($this->partner)->delete("/events/$id/guests/{$this->rsvp->id}")->assertForbidden();
        $this->assertModelExists($this->rsvp);
    }

    public function test_helping_one_event_opens_no_other_event(): void
    {
        $helper = $this->helper('all');
        $other = Event::query()->create(['customer_id' => $this->owner->id, 'name' => 'Lain', 'type' => 'resepsi']);
        $theirs = $other->rsvps()->create(['name' => 'Rahsia']);
        $this->as($this->partner)->get("/events/$other->id")->assertNotFound();
        $this->get("/events/$other->id/guests")->assertNotFound();
        $this->delete("/events/{$this->event->id}/guests/$theirs->id")->assertNotFound();
        $this->get('/events')->assertDontSee('Lain</b>', false);

        // Pemilik majlis lain tidak boleh mengubah pembantu majlis ini.
        $own = Event::query()->create(['customer_id' => $this->partner->id, 'name' => 'Sendiri', 'type' => 'resepsi']);
        $this->delete("/events/$own->id/helpers/$helper->id")->assertNotFound();
        $this->put("/events/$own->id/helpers/$helper->id", ['role' => 'view'])->assertNotFound();
        $this->assertSame('all', $helper->refresh()->role);
    }

    public function test_the_owner_sees_who_changed_what(): void
    {
        $id = $this->event->id;
        $this->as($this->owner)->delete("/events/$id/guests/{$this->event->rsvps()->create(['name' => 'Awal'])->id}");
        $this->assertSame(0, EventActivity::query()->count());

        $this->helper('all');
        $this->as($this->partner);
        $card = ['card' => 'mawar-senja', 'name' => 'Danial & Sofea', 'type' => 'walimatulurus', 'locale' => 'ms', 'rsvp_on' => 1, 'wishes_on' => 1, 'map_on' => 1, 'count_on' => 1, 'gift_on' => 0];
        $this->postJson("/events/$id/card", [...$card, 'venue' => 'Dewan Baharu', 'changed' => ['venue']])->assertOk();
        $this->postJson("/events/$id/card", [...$card, 'venue' => 'Dewan Baharu 2', 'changed' => ['venue']])->assertOk();
        $this->postJson("/events/$id/card", [...$card, 'gift_account' => '1234', 'changed' => ['gift_account']])->assertOk();
        $this->postJson("/events/$id/card", [...$card, 'name' => '', 'changed' => ['name']])->assertUnprocessable();
        $this->post("/events/$id/guests", ['name' => '', 'max' => 4, 'reply' => 'wait'])->assertSessionHasErrors('name');
        $this->post("/events/$id/guests", ['name' => 'Mak Teh', 'max' => 4, 'reply' => 'wait'])->assertSessionHasNoErrors();
        $this->delete("/events/$id/guests/{$this->rsvp->id}");

        $this->assertSame([['card', null], ['gift', null], ['guest_new', 'Mak Teh'], ['guest_gone', 'Keluarga Faiz']], EventActivity::query()->oldest('id')->get()->map(fn ($row) => [$row->what, $row->subject])->all());
        $this->as($this->owner)->get("/events/$id/helpers")->assertSee('Danial menambah Mak Teh')->assertSee('Danial mengubah akaun hadiah wang');

        foreach ((new ReflectionClassConstant(OwnEvent::class, 'ACTIVITY'))->getValue() as $what) {
            $this->assertNotSame("bantu.did.$what", __("bantu.did.$what"));
        }
    }

    public function test_two_people_editing_the_card_keep_each_others_changes(): void
    {
        $this->helper('all');
        $id = $this->event->id;
        $form = ['card' => 'mawar-senja', 'name' => 'Danial & Sofea', 'type' => 'walimatulurus', 'locale' => 'ms', 'date' => null, 'venue' => 'Dewan', 'programme' => [], 'rsvp_on' => 1, 'wishes_on' => 1, 'map_on' => 1, 'count_on' => 1, 'gift_on' => 0];
        $this->as($this->owner)->postJson("/events/$id/card", [...$form, 'venue' => 'Dewan Seri', 'changed' => ['', 'venue']])->assertOk();
        $this->as($this->partner)->postJson("/events/$id/card", [...$form, 'hosts' => 'Encik Rosli', 'changed' => ['', 'hosts']])->assertOk();
        $this->event->refresh();
        $this->assertSame(['Dewan Seri', 'Encik Rosli', 1], [$this->event->venue, $this->event->hosts, count($this->event->programme)]);
        $this->assertNotNull($this->event->starts_at);

        // Seorang mengubah masa, seorang lagi mengubah tarikh daripada borang lama.
        $this->postJson("/events/$id/card", [...$form, 'date' => $this->event->localStart()->toDateString(), 'time' => '20:30', 'changed' => ['time']])->assertOk();
        $this->postJson("/events/$id/card", [...$form, 'date' => '2027-05-01', 'time' => '11:00', 'changed' => ['date', 'programme', 'customer_id', 'active']])->assertOk();
        $this->event->refresh();
        $this->assertSame(['2027-05-01 20:30', [], $this->owner->id, true], [$this->event->localStart()->format('Y-m-d H:i'), $this->event->programme, $this->event->customer_id, $this->event->active]);
    }

    public function test_two_people_arranging_tables_do_not_overwrite_each_other(): void
    {
        $url = "/events/{$this->event->id}/tables";
        $table = fn (string $id) => ['id' => $id, 'kind' => 'table', 'shape' => 'round', 'label' => strtoupper($id), 'seats' => 10, 'role' => 'guest', 'x' => 100, 'y' => 100, 'turn' => 0];
        $second = $this->event->rsvps()->create(['name' => 'Jiran', 'reply' => 'yes', 'pax' => 2]);
        [$a, $b] = [$this->rsvp->id, $second->id];
        $this->event->update(['floor' => [$table('m1'), $table('m2')]]);
        $stamp = fn () => $this->get($url)->viewData('page')['props']['data']['stamp'];
        $this->helper('guests');
        $this->as($this->owner);
        $before = ['stamp' => $stamp(), 'moved' => false, 'places' => $this->together([$a => null, $b => null])];

        // Kedua-duanya membuka pelan yang sama. Seorang mendudukkan A, seorang lagi mendudukkan B.
        $this->put($url, ['items' => [$table('m1'), $table('m2')], 'places' => $this->together([$a => 'm1', $b => null]), 'before' => $before])->assertSessionHasNoErrors();
        $this->as($this->partner)->put($url, ['items' => [$table('m1'), $table('m2')], 'places' => $this->together([$a => null, $b => 'm2']), 'before' => $before])->assertSessionHasNoErrors();
        $this->assertSame(['m1', 'm2'], [$this->rsvp->refresh()->firstTable(), $second->refresh()->firstTable()]);

        // Tetamu yang ditambah dan didudukkan selepas halaman dibuka kekal di mejanya, dan kiraan yang tidak disentuh tidak ditulis semula.
        $late = $this->event->rsvps()->create(['name' => 'Lewat', 'reply' => 'yes', 'pax' => 1, 'places' => [['m2', 5]]]);
        $this->event->update(['expected' => 700, 'table_seats' => 8]);
        $this->put($url, ['items' => [$table('m1'), $table('m2')], 'places' => $this->together([$a => null, $b => null]), 'expected' => 500, 'table_seats' => 10, 'before' => [...$before, 'expected' => 500, 'table_seats' => 8]])->assertSessionHasNoErrors();
        $this->assertSame(['m2', 700, 10], [$late->refresh()->firstTable(), $this->event->refresh()->expected, $this->event->table_seats]);

        // Meja yang dipilih sudah dibuang oleh orang lain.
        $this->put($url, ['items' => [$table('m1'), $table('m2')], 'places' => $this->together([$a => 'm9', $b => null]), 'before' => $before])->assertSessionHasErrors('seats');
        $this->assertSame('m1', $this->rsvp->refresh()->firstTable());

        // Pelan yang sudah diubah oleh orang lain tidak ditulis semula.
        $this->put($url, ['items' => [$table('m1'), $table('m2'), $table('m3')], 'places' => $this->together([$a => 'm1', $b => 'm2']), 'before' => [...$before, 'moved' => true]])->assertSessionHasNoErrors();
        $this->put($url, ['items' => [$table('m1')], 'places' => [], 'before' => [...$before, 'moved' => true]])->assertSessionHasErrors('seats');
        $this->assertCount(3, $this->event->refresh()->floor);
    }

    public function test_invitations_are_emailed_and_limited(): void
    {
        Notification::fake();
        $helper = $this->invite('view', ['email' => 'mak@contoh.my']);
        Notification::assertSentTo($helper, HelperInvite::class, fn (HelperInvite $mail) => str_contains((string) $mail->toMail($helper)->render(), $helper->url()));

        $url = "/events/{$this->event->id}/helpers";
        $this->post($url, ['name' => 'A', 'role' => 'admin'])->assertSessionHasErrors('role');
        $this->post($url, ['name' => 'A', 'role' => 'all', 'email' => 'bukan'])->assertSessionHasErrors('email');

        while ($this->event->helpers()->count() < EventHelper::MOST) {
            $this->event->helpers()->create(['name' => 'A', 'role' => 'view']);
        }

        $this->post($url, ['name' => 'A', 'role' => 'all'])->assertSessionHasErrors('name');
    }

    public function test_a_saved_change_does_not_fail_when_the_activity_cannot_be_written(): void
    {
        $this->helper('all');
        Schema::drop('event_activities');
        $this->as($this->partner)->delete("/events/{$this->event->id}/guests/{$this->rsvp->id}")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertModelMissing($this->rsvp);
    }

    public function test_deleting_the_event_or_the_helpers_account_cleans_up(): void
    {
        $this->helper('all');
        $this->partner->delete();
        $this->assertSame(0, EventHelper::query()->count());
        $this->invite();
        $this->event->rsvps()->delete();
        $this->event->media()->delete();
        $this->event->delete();
        $this->assertSame([0, 0], [EventHelper::query()->count(), EventActivity::query()->count()]);
    }
}
