<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BlockedAddress;
use App\Models\MailRecord;
use App\Models\Staff;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Firewall;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LogController extends Controller
{
    private const EMAILS = 'emails';

    /** Tapisan setiap tab => awalan nama peristiwa. "look" ialah rekod yang bertanda merah. */
    private const KINDS = [
        AuditLog::SECURITY => [
            'look' => [],
            'attacks' => ['attack_', 'address_'],
            'signin' => ['login', 'logout', 'two_factor_', 'password_', 'invitation_', 'link_'],
            'access' => ['integration_', 'webhook_', 'settings_', 'role_', 'staff_', 'administrator_', 'payment_tested', 'logs_'],
        ],
        AuditLog::ACTIVITY => [
            'sales' => ['order', 'transactions_', 'promotion_', 'webhook_'],
            'events' => ['event_', 'customer', 'ticket_'],
            'catalogue' => ['card_', 'song_', 'package_', 'addon_', 'filters_', 'hall_'],
            'settings' => ['settings_', 'staff_', 'role_'],
        ],
    ];

    public function index(Request $request): Response
    {
        if ($request->query('tab') === self::EMAILS) {
            return Inertia::render('Mails', [
                'status' => $this->mailStatus($request),
                'search' => $this->search($request),
                'failed' => MailRecord::query()->where('status', '!=', MailRecord::SENT)->where('created_at', '>=', now()->subDay())->count(),
                'mails' => Paging::of($this->mails($request)->paginate(50)->withQueryString(), fn (MailRecord $mail) => $mail->row()),
            ]);
        }

        $logs = $this->query($request)->paginate(50)->withQueryString();

        return Inertia::render('Logs', [
            'tab' => $this->channel($request),
            'kind' => $this->kind($request),
            'kinds' => array_keys(self::KINDS[$this->channel($request)]),
            'search' => $this->search($request),
            'look' => AuditLog::query()->where('channel', AuditLog::SECURITY)->where('status', 'bad')->where('created_at', '>=', now()->subDay())->count(),
            'blocked' => BlockedAddress::query()->current()->pluck('address'),
            'mine' => Firewall::address($request->ip()),
            'staffId' => $request->integer('staff') ?: null,
            'staff' => Staff::query()->orderBy('name')->get(['id', 'name']),
            'logs' => collect($logs->items())->map(self::row(...)),
            'total' => $logs->total(),
            'from' => $logs->firstItem(),
            'to' => $logs->lastItem(),
            'previous' => $logs->previousPageUrl(),
            'next' => $logs->nextPageUrl(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        if ($request->query('tab') === self::EMAILS) {
            Audit::security('logs_exported', self::EMAILS);

            return Csv::download('log-emails', ['time', 'email_type', 'to', 'result', 'reply', 'staff'], $this->mails($request)->lazy(500)->map(fn (MailRecord $mail) => [
                Csv::time($mail->created_at), $mail->kind, $mail->email, $mail->status, $mail->detail, $mail->staff?->name,
            ]));
        }

        $channel = $this->channel($request);
        $query = $this->query($request);
        Audit::security('logs_exported', $channel);

        return Csv::download("log-$channel", ['time', 'staff', 'event', 'subject', 'result', 'changes', 'ip', 'device'], $query->lazy(500)->map(fn (AuditLog $log) => [
            Csv::time($log->created_at), $log->actor, $log->event, $log->subject, $log->status,
            $log->changes ? json_encode($log->changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
            $log->ip, $log->device,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(AuditLog $log): array
    {
        return [
            'id' => $log->id,
            'event' => $log->event,
            'status' => $log->status,
            'actor' => $log->actor,
            'subject' => $log->subject,
            'changes' => $log->changes ?? [],
            'ip' => $log->ip,
            'address' => Firewall::address($log->ip),
            'device' => $log->device,
            'at' => $log->created_at->toIso8601String(),
        ];
    }

    /**
     * @return Builder<MailRecord>
     */
    private function mails(Request $request): Builder
    {
        return MailRecord::query()->with('staff')
            ->when($this->mailStatus($request), fn (Builder $query) => $query->where('status', '!=', MailRecord::SENT))
            ->when($this->search($request), fn (Builder $query, string $search) => $query->where('email', 'like', "%$search%"))
            ->orderByDesc('id');
    }

    /** "failed" termasuk e-mel yang tidak dihantar kerana SMTP belum disambungkan. */
    private function mailStatus(Request $request): ?string
    {
        return $request->query('status') === MailRecord::FAILED ? MailRecord::FAILED : null;
    }

    private function channel(Request $request): string
    {
        return $request->query('tab') === AuditLog::SECURITY ? AuditLog::SECURITY : AuditLog::ACTIVITY;
    }

    /**
     * @return Builder<AuditLog>
     */
    private function query(Request $request): Builder
    {
        return AuditLog::query()
            ->where('channel', $this->channel($request))
            ->when($request->integer('staff'), fn (Builder $query, int $staff) => $query->where('staff_id', $staff))
            ->when($this->kind($request), fn (Builder $query, string $kind) => $kind === 'look'
                ? $query->where('status', 'bad')
                : $query->where(fn (Builder $query) => $this->startingWith($query, self::KINDS[$this->channel($request)][$kind])))
            ->when($this->search($request), function (Builder $query, string $search) {
                // Ayat dalam log diterjemah semasa dipaparkan, jadi ia dicari dalam terjemahan dan bukan dalam jadual.
                $events = array_keys(array_filter((array) trans('admin.logs.events'), fn (string $text) => str_contains(Str::lower($text), Str::lower($search))));
                $query->where(fn (Builder $query) => $query->whereAny(['actor', 'subject', 'ip', 'device'], 'like', "%$search%")->orWhereIn('event', $events));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    private function kind(Request $request): ?string
    {
        $kind = $request->query('kind');

        return is_string($kind) && isset(self::KINDS[$this->channel($request)][$kind]) ? $kind : null;
    }

    private function search(Request $request): string
    {
        return Str::limit(trim($request->string('q')->toString()), 80, '');
    }

    /**
     * @param  Builder<AuditLog>  $query
     * @param  array<int, string>  $starts
     */
    private function startingWith(Builder $query, array $starts): void
    {
        foreach ($starts as $start) {
            $query->orWhereLike('event', "$start%");
        }
    }
}
