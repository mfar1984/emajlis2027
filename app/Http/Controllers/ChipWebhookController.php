<?php

namespace App\Http\Controllers;

use App\Models\WebhookCall;
use App\Support\Chip;
use App\Support\ChipWebhook;
use App\Support\Firewall;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class ChipWebhookController extends Controller
{
    /**
     * CHIP menghantar semula panggilan sehingga ia menerima jawapan 2xx, dan panggilan yang sama boleh tiba berkali-kali.
     */
    public function __invoke(Request $request, Chip $chip, ChipWebhook $webhook, Firewall $firewall): Response
    {
        $body = $request->getContent();

        if (! $chip->signed($body, $request->header('X-Signature'))) {
            Log::warning('CHIP webhook: tandatangan tidak sah.');
            $firewall->record($request, Firewall::WEBHOOK);

            return response('', 401);
        }

        $payload = json_decode($body, true);
        abort_unless(is_array($payload), 400);

        $call = WebhookCall::query()->createOrFirst(['fingerprint' => hash('sha256', $body)], [
            'event' => substr((string) ($payload['event_type'] ?? 'unknown'), 0, 60),
            'reference' => substr((string) ($payload['related_to']['id'] ?? $payload['id'] ?? ''), 0, 80) ?: null,
            'status' => WebhookCall::FAILED,
            'attempts' => 0,
            'payload' => $payload,
        ]);

        $webhook->run($call);

        return response('', $call->status === WebhookCall::FAILED ? 500 : 200);
    }
}
