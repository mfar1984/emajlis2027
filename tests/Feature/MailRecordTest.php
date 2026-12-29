<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\MailRecord;
use App\Models\Order;
use App\Models\Staff;
use App\Models\Ticket;
use App\Notifications\AlbumEnding;
use App\Notifications\CustomerLink;
use App\Notifications\HelperInvite;
use App\Notifications\OrderLinks;
use App\Notifications\Receipt;
use App\Notifications\SecurityAlert;
use App\Notifications\StaffLink;
use App\Notifications\TicketReceived;
use App\Notifications\TicketReply;
use App\Notifications\VerifyEmail;
use App\Support\Post;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MailRecordTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'http://portal.localhost';

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->customer = Customer::query()->create(['name' => 'Nadia', 'email' => 'nadia@example.com', 'locale' => 'ms']);
    }

    private function staff(string ...$can): Staff
    {
        return Staff::factory()->can($can)->create();
    }

    private function brokenServer(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'username' => 'a', 'password' => 'rahsia-smtp', 'timeout' => 2]]);
        Mail::purge('smtp');
    }

    public function test_every_email_is_really_built_sent_at_once_and_recorded(): void
    {
        Queue::fake();
        $event = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'starts_at' => now()->addMonth()]);
        $event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90])->save();
        $order = Order::query()->create(['customer_id' => $this->customer->id, 'event_id' => $event->id, 'total' => 9900]);
        $ticket = Ticket::query()->create(['customer_id' => $this->customer->id, 'name' => 'Nadia', 'email' => 'nadia@example.com', 'locale' => 'ms', 'subject' => 'Soalan']);
        $helper = $event->helpers()->make(['name' => 'Hakim', 'email' => 'hakim@example.com', 'role' => 'all']);
        $helper->renew();
        $staff = $this->staff('tickets.view');

        $all = [
            [$this->customer, new VerifyEmail],
            [$this->customer, new Receipt($order)],
            [$this->customer, new CustomerLink('https://contoh.my/x', 24)],
            [$this->customer, new OrderLinks(Order::query()->get())],
            [$this->customer, new AlbumEnding($event, CarbonImmutable::now()->addYear(), false)],
            [$this->customer, new AlbumEnding($event, CarbonImmutable::now()->addYear(), true)],
            [$helper, new HelperInvite],
            [$ticket, new TicketReceived],
            [$ticket, new TicketReply($ticket->answer('Terima kasih.', $staff))],
            [$staff, new StaffLink('https://contoh.my/x', true)],
            [$staff, new SecurityAlert('key_changed', ['service' => 'smtp', 'staff' => 'Ali', 'ip' => '1.2.3.4'], '/logs')],
        ];

        foreach (array_keys(config('site.locales')) as $locale) {
            $this->customer->update(['locale' => $locale]);

            foreach ($all as [$to, $message]) {
                $this->assertTrue(Post::send($to, $message), $message::class.' '.$locale);
            }
        }

        $count = count($all) * count(config('site.locales'));
        $this->assertCount($count, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertSame($count, MailRecord::query()->where('status', MailRecord::SENT)->count());
        Queue::assertNothingPushed();

        foreach (MailRecord::query()->distinct()->pluck('kind') as $kind) {
            foreach (['en', 'ms'] as $locale) {
                $this->assertTrue(app('translator')->hasForLocale("admin.mails.kinds.$kind", $locale), "$kind $locale");
            }
        }
    }

    public function test_staff_send_the_confirmation_link_and_marking_by_hand_sends_nothing(): void
    {
        Notification::fake();
        $url = self::HOST."/customers/{$this->customer->id}";

        $this->actingAs($this->staff('customers.view'), 'staff')->post("$url/send-verification")->assertForbidden();

        $this->actingAs($this->staff('customers.view', 'customers.edit'), 'staff')->post("$url/send-verification")->assertSessionHasNoErrors();
        Notification::assertSentToTimes($this->customer, VerifyEmail::class, 1);
        $this->assertNull($this->customer->refresh()->email_verified_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'customer_verification_sent', 'subject' => 'Nadia']);
        $this->get($url)->assertInertia(fn ($page) => $page->has('mails', 1)->where('mails.0.kind', 'verify_email')->where('mails.0.status', 'sent')->etc());

        $this->post("$url/verify", ['email' => 'nadia@example.com'])->assertSessionHasNoErrors();
        $this->post("$url/send-verification")->assertSessionHasErrors('mail');
        Notification::assertSentToTimes($this->customer, VerifyEmail::class, 1);
    }

    public function test_a_failed_email_is_reported_and_listed_without_the_password(): void
    {
        $this->brokenServer();
        $url = self::HOST."/customers/{$this->customer->id}";
        $this->actingAs($this->staff('customers.view', 'customers.edit', 'logs.view', 'special.export'), 'staff');

        $this->post("$url/send-verification")->assertSessionHasErrors('mail');
        $this->post("$url/link")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['event' => 'customer_verification_sent']);

        $record = MailRecord::query()->where('kind', 'verify_email')->sole();
        $this->assertSame([MailRecord::FAILED, 'port', $this->customer->id], [$record->status, $record->reason, $record->customer_id]);
        $this->assertStringNotContainsString('rahsia-smtp', $record->detail);

        MailRecord::query()->create(['kind' => 'receipt', 'email' => 'lain@example.com', 'status' => MailRecord::SENT]);
        $this->get(self::HOST.'/logs?tab=emails')->assertInertia(fn ($page) => $page->component('Mails')->where('failed', 2)->has('mails.rows', 3)->etc());
        $this->get(self::HOST.'/logs?tab=emails&status=failed')->assertInertia(fn ($page) => $page->has('mails.rows', 2)->etc());
        $this->get(self::HOST.'/logs?tab=emails&q=lain')->assertInertia(fn ($page) => $page->has('mails.rows', 1)->etc());
        $this->assertStringContainsString('lain@example.com', $this->get(self::HOST.'/logs/export?tab=emails')->assertOk()->streamedContent());

        $this->actingAs($this->staff('customers.view'), 'staff')->get(self::HOST.'/logs?tab=emails')->assertForbidden();
    }

    public function test_old_records_are_pruned(): void
    {
        Post::record('receipt', 'nadia@example.com', MailRecord::SENT);
        $this->travel(91)->days();
        Post::record('receipt', 'nadia@example.com', MailRecord::SENT);
        $this->artisan('model:prune')->assertSuccessful();
        $this->assertSame(1, MailRecord::query()->count());
    }
}
