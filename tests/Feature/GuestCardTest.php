<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Rsvp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestCardTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $customer = Customer::query()->create(['name' => 'Nadia', 'email' => 'nadia@contoh.my', 'phone' => '60123456789', 'locale' => 'ms']);
        $this->event = Event::query()->create(['customer_id' => $customer->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'starts_at' => now()->addMonth(), 'venue' => 'Dewan Bunga', 'open_max' => 3]);
        $this->event->forceFill(['active' => true])->save();
    }

    /** @return array<string, mixed> */
    private function answer(array $names, array $changes = []): array
    {
        return ['reply' => 'yes', 'people' => array_map(fn (string $name) => ['name' => $name, 'coming' => '1'], $names), 'wish' => 'Tahniah!', ...$changes];
    }

    public function test_the_card_opens_without_a_session_and_counts_views(): void
    {
        $url = "/k/{$this->event->slug}";
        $this->get($url)->assertOk()->assertSee('Dewan Bunga')->assertCookieMissing(config('session.cookie'))->assertHeader('X-Frame-Options', 'DENY');
        $this->assertSame(1, $this->event->refresh()->views);

        $this->event->forceFill(['active' => false])->save();
        $this->get($url)->assertNotFound();
        $this->get('/k/tiada')->assertNotFound();
    }

    public function test_each_family_member_is_answered_by_name(): void
    {
        $rsvp = $this->event->rsvps()->create(['name' => 'Faiz', 'max' => 5]);
        $url = "/k/{$this->event->slug}/$rsvp->token";
        $this->get($url)->assertOk()->assertSee('Faiz');

        $people = [['name' => 'Faiz', 'coming' => '1'], ['name' => 'Isteri', 'coming' => '1'], ['name' => 'Anak 1', 'coming' => '1'], ['name' => 'Anak 2', 'coming' => '0']];
        $this->post($url, ['reply' => 'yes', 'people' => $people, 'wish' => 'Tahniah'])->assertStatus(303);
        $rsvp->refresh();
        $this->assertSame(['yes', 3, ['Isteri', 'Anak 1'], 'Tahniah'], [$rsvp->reply, $rsvp->pax, $rsvp->members, $rsvp->wish]);
        $this->assertFalse($rsvp->people[3]['coming']);

        $this->post($url, $this->answer(['1', '2', '3', '4', '5', '6']))->assertStatus(422);
        $this->post($url, ['reply' => 'yes', 'people' => [['name' => 'Faiz', 'coming' => '0']]])->assertStatus(422);
        $this->assertSame(3, $rsvp->refresh()->pax);

        // Pautan peribadi keluarga majlis lain tidak dibuka di sini.
        $other = Event::query()->create(['customer_id' => $this->event->customer_id, 'name' => 'Lain', 'type' => 'resepsi', 'card' => 'melur']);
        $other->forceFill(['active' => true])->save();
        $this->get("/k/$other->slug/$rsvp->token")->assertNotFound();
    }

    public function test_the_open_link_adds_one_family_even_when_sent_twice(): void
    {
        $url = "/k/{$this->event->slug}";
        $this->post($url, $this->answer(['Geng', 'Ali'], ['kunci' => 'abc']))->assertStatus(303);
        $this->post($url, $this->answer(['Geng', 'Ali', 'Abu'], ['kunci' => 'abc']))->assertStatus(303);
        $this->assertSame(3, $this->event->rsvps()->sole()->pax);

        $this->post($url, $this->answer(['1', '2', '3', '4'], ['kunci' => 'def']))->assertStatus(422);
        $this->post($url, $this->answer(['Robot'], ['laman' => 'http://spam']))->assertStatus(303);
        $this->assertSame(1, Rsvp::query()->count());
    }

    public function test_replies_stop_at_the_guest_limit_and_after_the_event(): void
    {
        $this->event->update(['guest_limit' => 4]);
        $rsvp = $this->event->rsvps()->create(['name' => 'Faiz', 'max' => 4]);
        $url = "/k/{$this->event->slug}";
        $this->post("$url/$rsvp->token", $this->answer(['Faiz', 'A', 'B']))->assertStatus(303);
        $this->post($url, $this->answer(['Ali', 'Abu']))->assertStatus(422);
        $this->post($url, $this->answer(['Ali']))->assertStatus(303);
        $this->post("$url/$rsvp->token", $this->answer(['Faiz', 'A']))->assertStatus(303);

        $this->event->update(['starts_at' => now()->subDays(5)]);
        $this->post($url, $this->answer(['Lewat']))->assertForbidden();
        $this->event->update(['starts_at' => now()->addMonth(), 'rsvp_on' => false]);
        $this->post($url, $this->answer(['Tutup']))->assertForbidden();
    }

    public function test_guest_text_is_escaped(): void
    {
        $this->post("/k/{$this->event->slug}", $this->answer(['<script>x</script>'], ['wish' => '"><img src=x>']))->assertStatus(303);
        $this->get("/k/{$this->event->slug}")->assertOk()->assertDontSee('<script>x</script>', false)->assertDontSee('<img src=x>', false);
    }
}
