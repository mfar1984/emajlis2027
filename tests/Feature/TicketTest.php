<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Staff;
use App\Models\Ticket;
use App\Notifications\Receipt;
use App\Notifications\TicketReceived;
use App\Notifications\TicketReply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        File::delete(config('admin.settings_file'));
        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function data(array $changes = []): array
    {
        return ['kind' => 'support', 'name' => 'Sofea', 'email' => 'Sofea@Contoh.my', 'phone' => '012-345 6789', 'subject' => 'Tukar tarikh', 'body' => 'Majlis kami ditunda.', ...$changes];
    }

    private function ticket(array $changes = []): Ticket
    {
        $this->post('/tickets', $this->data($changes))->assertRedirect(url('/tickets').'?sent=1');

        return Ticket::query()->latest('id')->first();
    }

    private function staff(string ...$can): Staff
    {
        $staff = $can ? Staff::factory()->can($can)->create() : Staff::factory()->administrator()->create();
        $this->actingAs($staff, 'staff');

        return $staff;
    }

    public function test_the_form_opens_in_every_language_and_works_without_a_session(): void
    {
        $this->get('/tickets')->assertOk()->assertSee('Hantar tiket')->assertCookieMissing(config('session.cookie'));
        $this->get('/en/tickets?for=corporate')->assertOk()->assertSee('Send a ticket');
        $this->get('/zh/tickets')->assertOk()->assertSee('提交工单');
    }

    public function test_a_visitor_sends_a_ticket_and_only_the_email_gets_the_private_link(): void
    {
        $customer = Customer::query()->create(['name' => 'Sofea', 'email' => 'sofea@contoh.my', 'locale' => 'ms']);
        $ticket = $this->ticket();

        $this->assertSame(['sofea@contoh.my', '60123456789', Ticket::NEW, $customer->id, 'ms'], array_values($ticket->only(['email', 'phone', 'status', 'customer_id', 'locale'])));
        $this->get('/tickets?sent=1')->assertSee('telah dihantar')->assertDontSee($ticket->token);
        Notification::assertSentTo($ticket, TicketReceived::class, function (TicketReceived $mail) use ($ticket) {
            $text = (string) $mail->toMail($ticket)->render();

            return str_contains($text, $ticket->token) && ! str_contains($text, 'ditunda') && ! str_contains($text, 'Tukar tarikh');
        });

        // Butang yang ditekan dua kali.
        $this->ticket();
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_mistakes_are_shown_and_the_text_is_kept(): void
    {
        $this->post('/en/tickets', $this->data(['email' => 'bukan-emel', 'phone' => '12', 'body' => '<b>Halo</b>']))->assertStatus(422)
            ->assertSee('Enter a valid email so we can reply.')->assertSee('This number is not complete.')->assertSee('&lt;b&gt;Halo&lt;/b&gt;', false);
        $this->post('/tickets', ['name' => ['x'], 'phone' => ['y'], 'body' => ['z']])->assertStatus(422);
        $this->post('/tickets', $this->data(['laman' => 'https://iklan.contoh']))->assertRedirect();
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_the_form_is_throttled(): void
    {
        foreach (range(1, 6) as $n) {
            $this->post('/tickets', $this->data(['subject' => "Soalan $n"]))->assertRedirect();
        }

        $this->post('/tickets', $this->data(['subject' => 'Lagi']))->assertTooManyRequests();
    }

    public function test_staff_and_customer_answer_each_other(): void
    {
        $ticket = $this->ticket(['subject' => 'Date']);
        $ticket->update(['locale' => 'en']);
        $staff = $this->staff();

        $this->post("http://portal.localhost/tickets/$ticket->id/reply", ['body' => "Baik.\n\nTarikh sudah ditukar."])->assertSessionHasNoErrors();
        $this->assertSame(Ticket::REPLIED, $ticket->refresh()->status);
        $this->assertNotNull($ticket->messages()->latest('id')->first()->emailed_at);
        Notification::assertSentTo($ticket, TicketReply::class, fn (TicketReply $mail, array $channels, object $to, ?string $locale) => $locale === 'en' && $mail->toMail($ticket)->introLines === ['Baik.', 'Tarikh sudah ditukar.']);

        $this->get("/en/tickets/$ticket->token")->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('Tarikh sudah ditukar.')->assertDontSee($staff->name);
        $this->get('/tickets/salah')->assertNotFound();
        $this->post("/en/tickets/$ticket->token", ['body' => ''])->assertStatus(422)->assertSee('Write your message');

        $this->post("http://portal.localhost/tickets/$ticket->id/resolve");
        $this->assertSame(Ticket::RESOLVED, $ticket->refresh()->status);
        $this->post("/en/tickets/$ticket->token", ['body' => 'Satu lagi soalan'])->assertRedirect();
        $this->assertSame([Ticket::NEW, 3], [$ticket->refresh()->status, $ticket->messages()->count()]);

        $this->post("http://portal.localhost/tickets/$ticket->id/resolve");
        $this->post("http://portal.localhost/tickets/$ticket->id/resolve");
        $this->assertSame(Ticket::NEW, $ticket->refresh()->status);
        $this->assertSame(['ticket_replied', 'ticket_resolved', 'ticket_resolved', 'ticket_reopened'], AuditLog::query()->where('event', 'like', 'ticket%')->orderBy('id')->pluck('event')->all());
    }

    public function test_a_reply_is_kept_when_the_email_cannot_be_sent(): void
    {
        $ticket = $this->ticket();
        $this->staff();
        Notification::shouldReceive('send')->andThrow(new RuntimeException('smtp'));

        $this->post("http://portal.localhost/tickets/$ticket->id/reply", ['body' => 'Baik'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull($ticket->messages()->latest('id')->first()->emailed_at);
        $this->assertSame(Ticket::REPLIED, $ticket->refresh()->status);
    }

    public function test_the_inbox_keeps_the_longest_wait_on_top_and_corporate_apart(): void
    {
        $this->travelTo(now()->subDay());
        $this->ticket(['subject' => 'Lama']);
        $this->travelBack();
        $this->ticket(['subject' => 'Baharu', 'body' => 'QR meja terpotong']);
        $this->ticket(['subject' => 'Sebut harga', 'kind' => 'corporate']);
        $this->staff();
        $subjects = fn (string $url) => collect($this->get($url)->assertOk()->inertiaProps('tickets.rows'))->pluck('subject')->all();

        $this->assertSame(['Lama', 'Baharu'], $subjects('http://portal.localhost/tickets'));
        $this->assertSame(['Sebut harga'], $subjects('http://portal.localhost/tickets?tab=corporate'));
        $this->assertSame(['Baharu'], $subjects('http://portal.localhost/tickets?q=terpotong'));
        $this->assertSame(['Baharu'], $subjects('http://portal.localhost/tickets?q='.urlencode(Ticket::query()->where('subject', 'Baharu')->sole()->number)));
        $this->get('http://portal.localhost/tickets')->assertInertia(fn (AssertableInertia $page) => $page->where('counts', ['new' => 2, 'replied' => 0, 'resolved' => 0, 'corporate' => 1]));
        $this->get('http://portal.localhost')->assertInertia(fn (AssertableInertia $page) => $page->where('tickets.new', 3));
    }

    public function test_staff_record_a_ticket_for_a_customer(): void
    {
        $customer = Customer::query()->create(['name' => 'Farid', 'phone' => '0123334444', 'locale' => 'zh']);
        $this->staff();
        $new = ['kind' => 'support', 'subject' => 'Resit', 'body' => 'Perlukan resit rasmi'];

        $this->post('http://portal.localhost/tickets', [...$new, 'customer_id' => $customer->id])->assertSessionHasNoErrors();
        $ticket = Ticket::query()->sole();
        $this->assertSame(['Farid', '60123334444', 'zh', $customer->id], array_values($ticket->only(['name', 'phone', 'locale', 'customer_id'])));
        $this->assertStringContainsString('/zh/tickets/', $ticket->url());
        $this->get("http://portal.localhost/tickets/$ticket->id")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('messages', 1)->where('customer.name', 'Farid'));
        $this->get("http://portal.localhost/customers/$customer->id")->assertInertia(fn (AssertableInertia $page) => $page->has('tickets', 1));

        $this->post('http://portal.localhost/tickets', [...$new, 'name' => 'Aina', 'locale' => 'ms'])->assertSessionHasErrors('email');
        $this->delete("http://portal.localhost/tickets/$ticket->id")->assertRedirect('http://portal.localhost/tickets');
        $this->assertDatabaseCount('ticket_messages', 0);
    }

    public function test_ticket_permissions_are_checked(): void
    {
        $ticket = $this->ticket();
        $this->staff('tickets.view');
        $this->get("http://portal.localhost/tickets/$ticket->id")->assertOk();
        $this->post("http://portal.localhost/tickets/$ticket->id/reply", ['body' => 'x'])->assertForbidden();
        $this->post("http://portal.localhost/tickets/$ticket->id/resolve")->assertForbidden();
        $this->post('http://portal.localhost/tickets', [])->assertForbidden();
        $this->delete("http://portal.localhost/tickets/$ticket->id")->assertForbidden();
        $this->staff('orders.view');
        $this->get('http://portal.localhost/tickets')->assertForbidden();
    }

    public function test_receipts_use_the_language_of_the_customer(): void
    {
        $customer = Customer::query()->create(['name' => 'Mei Ling', 'email' => 'mei@contoh.my', 'locale' => 'zh']);
        $event = $customer->events()->create(['name' => 'Wei Jie & Mei Ling', 'type' => 'resepsi']);
        $order = $customer->orders()->create(['event_id' => $event->id, 'total' => 0]);
        $customer->notify(new Receipt($order));
        Notification::assertSentTo($customer, Receipt::class, fn (Receipt $mail, array $channels, object $to, ?string $locale) => $locale === 'zh');
    }
}
