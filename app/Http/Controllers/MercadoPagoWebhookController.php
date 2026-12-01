<?php

namespace App\Http\Controllers;

use App\Billing\BillingEventInbox;
use App\Billing\MercadoPagoSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class MercadoPagoWebhookController extends Controller
{
    public function __invoke(Request $request, MercadoPagoSignature $signature, BillingEventInbox $inbox)
    {
        if (! config('mercadopago.enabled')) {
            return response()->json(['message' => 'Webhook unavailable.'], 503);
        }
        if (strlen($request->getContent()) > 16384) {
            return response()->json(['message' => 'Payload too large.'], 413);
        }
        $id = $signature->resourceId($request);
        $verification = $id ? $signature->verify($request, $id) : [
            'valid' => false,
            'reason' => 'query_data_id_invalid',
            'diagnostic' => [],
        ];
        $this->logSignatureDiagnostic($request, $id, $verification);
        if (! $id || ! $verification['valid']) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }
        $validator = validator($request->json()->all(), [
            'id' => ['nullable', 'regex:/\A[a-zA-Z0-9_-]{1,100}\z/'],
            'type' => ['required', 'string', Rule::in(BillingEventInbox::TOPICS)],
            'action' => ['nullable', 'string', 'max:100', 'regex:/\A[a-zA-Z0-9_.-]+\z/'],
            'data.id' => ['required', 'regex:/\A[a-zA-Z0-9_-]{1,100}\z/'],
            'data.external_reference' => ['nullable', 'string', 'max:100', 'regex:/\A[a-zA-Z0-9_-]*\z/'],
            'application_id' => ['nullable', 'regex:/\A[0-9]{1,100}\z/'],
            'user_id' => ['nullable', 'regex:/\A[0-9]{1,100}\z/'],
            'live_mode' => ['nullable', 'boolean'],
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => 'Invalid webhook payload.'], 422);
        }
        $data = $validator->validated();
        if ((string) $data['data']['id'] !== $id) {
            return response()->json(['message' => 'Resource mismatch.'], 400);
        }
        $eventId = isset($data['id']) ? (string) $data['id'] : null;
        $identity = $eventId ?? hash('sha256', $request->header('x-request-id').$request->header('x-signature'));
        $event = $inbox->receive($data['type'], $id, $identity, $eventId, $data['action'] ?? null, [
            'application_id' => isset($data['application_id']) ? (string) $data['application_id'] : null,
            'user_id' => isset($data['user_id']) ? (string) $data['user_id'] : null,
            'live_mode' => $data['live_mode'] ?? null,
            'external_reference' => $data['data']['external_reference'] ?? null,
        ]);
        $inbox->dispatch($event);

        return response()->json(['received' => true]);
    }

    /**
     * @param  array{valid: bool, reason: string, diagnostic: array<string, mixed>}  $verification
     */
    private function logSignatureDiagnostic(Request $request, ?string $queryId, array $verification): void
    {
        if (config('mercadopago.environment') !== 'sandbox') {
            return;
        }

        $body = $request->json()->all();
        $bodyId = $this->safeString(data_get($body, 'data.id'), '/\A[a-zA-Z0-9_-]{1,100}\z/');
        $context = [
            'result' => $verification['reason'],
            'query_data_id' => $queryId,
            'body_data_id' => $bodyId,
            'query_body_id_match' => $queryId !== null && $bodyId !== null && hash_equals($queryId, $bodyId),
            'action' => $this->safeString(data_get($body, 'action'), '/\A[a-zA-Z0-9_.-]{1,100}\z/'),
            'type' => $this->safeString(data_get($body, 'type'), '/\A[a-zA-Z0-9_.-]{1,100}\z/'),
            'live_mode' => is_bool(data_get($body, 'live_mode')) ? data_get($body, 'live_mode') : null,
            'application_id' => $this->safeString(data_get($body, 'application_id'), '/\A[0-9]{1,100}\z/'),
            'user_id' => $this->safeString(data_get($body, 'user_id'), '/\A[0-9]{1,100}\z/'),
        ];

        if ($context['type'] !== 'order' && ! str_starts_with((string) $queryId, 'ORD')) {
            return;
        }

        Log::info('billing.webhook_signature_debug', array_merge($context, $verification['diagnostic']));
    }

    private function safeString(mixed $value, string $pattern): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = (string) $value;

        return preg_match($pattern, $value) === 1 ? $value : null;
    }
}
