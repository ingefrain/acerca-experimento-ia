<?php

namespace Tests\Feature;

use App\Notifications\Middleware\RespectTelegramRetry;
use App\Notifications\TelegramRetryableException;
use App\Services\TelegramClient;
use App\Services\TelegramDelivery;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TelegramDeliveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['notifications.telegram.enabled' => true, 'notifications.telegram.bot_token' => '123:FAKE',
            'notifications.telegram.chat_id' => '-456', 'notifications.telegram.allowed_chat_ids' => ['-456'],
            'notifications.telegram.cache_store' => 'array', 'notifications.telegram.per_minute' => 5]);
        Http::preventStrayRequests();
    }

    public static function responses(): array
    {
        return [
            'accepted' => [200, ['ok' => true, 'result' => ['message_id' => 10, 'chat' => ['id' => -456]]], 'accepted', null],
            'missing id' => [200, ['ok' => true], 'uncertain', null],
            'other recipient' => [200, ['ok' => true, 'result' => ['message_id' => 10, 'chat' => ['id' => 789]]], 'uncertain', null],
            'invalid id' => [200, ['ok' => true, 'result' => ['message_id' => '10', 'chat' => ['id' => -456]]], 'uncertain', null],
            'invalid json' => [200, '{not-json', 'uncertain', null],
            'redirect' => [302, '', 'uncertain', null],
            'ambiguous server error' => [502, 'upstream error secret', 'uncertain', null],
            'explicit server rejection' => [503, ['ok' => false, 'error_code' => 503, 'description' => 'secret'], 'retryable_failure', 60],
            'rate limit' => [429, ['ok' => false, 'error_code' => 429, 'parameters' => ['retry_after' => 125]], 'retryable_failure', 125],
            'invalid retry' => [429, ['ok' => false, 'error_code' => 429], 'permanent_failure', null],
            'forbidden' => [403, ['ok' => false, 'error_code' => 403, 'description' => 'secret'], 'permanent_failure', null],
            'ok string' => [200, ['ok' => 'true'], 'uncertain', null],
        ];
    }

    #[DataProvider('responses')]
    public function test_provider_classification(int $http, mixed $body, string $status, ?int $retry): void
    {
        Http::fake(['api.telegram.org/*' => Http::response($body, $http)]);
        $result = app(TelegramClient::class)->send('ACERCA · Prueba simulada');
        $this->assertSame($status, $result->status);
        $this->assertSame($retry, $result->retryAfter);
        $this->assertFalse($result->evidence()['recipient_delivery_confirmed']);
        $this->assertStringNotContainsString('secret', json_encode($result->evidence()));
        Http::assertSentCount(1);
    }

    public function test_timeouts_are_uncertain_but_proven_connect_failure_can_retry(): void
    {
        $errno = 28;
        Http::fake(function () use (&$errno) {
            throw new ConnectionException('secret token', 0, new ConnectException('secret', new Request('POST', 'https://example.test'), null, ['errno' => $errno]));
        });
        $this->assertSame('uncertain', app(TelegramClient::class)->send('Test')->status);
        $errno = 7;
        $this->assertSame('retryable_failure', app(TelegramClient::class)->send('Test')->status);
    }

    public function test_invalid_configuration_and_disabled_channel_never_connect(): void
    {
        Http::fake();
        config(['notifications.telegram.allowed_chat_ids' => ['999']]);
        $this->assertSame('configuration_invalid', app(TelegramClient::class)->send('Test')->code);
        config(['notifications.telegram.enabled' => false]);
        $this->assertSame('disabled', app(TelegramDelivery::class)->send('event', 'Test')->status);
        Http::assertNothingSent();
    }

    public function test_accepted_and_inflight_claims_prevent_duplicate_transmission(): void
    {
        Http::fake(function () {
            $this->assertSame('deduplicated', app(TelegramDelivery::class)->send('same-event', 'Test')->status);
            return Http::response(['ok' => true, 'result' => ['message_id' => 10, 'chat' => ['id' => -456]]]);
        });
        $this->assertSame('accepted', app(TelegramDelivery::class)->send('same-event', 'Test')->status);
        $this->assertSame('deduplicated', app(TelegramDelivery::class)->send('same-event', 'Test')->status);
        Http::assertSentCount(1);
    }

    public function test_uncertain_claim_is_kept_even_after_time_passes(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response('bad gateway', 502)]);
        $this->assertSame('uncertain', app(TelegramDelivery::class)->send('event', 'Test')->status);
        $this->travel(2)->days();
        $this->assertSame('deduplicated', app(TelegramDelivery::class)->send('event', 'Test')->status);
        Http::assertSentCount(1);
    }

    public function test_safe_retry_respects_provider_delay_and_rate_limit(): void
    {
        $this->freezeTime();
        Http::fakeSequence()->push(['ok' => false, 'error_code' => 429, 'parameters' => ['retry_after' => 120]], 429)
            ->push(['ok' => true, 'result' => ['message_id' => 10, 'chat' => ['id' => -456]]]);
        $this->assertSame(120, app(TelegramDelivery::class)->send('event', 'Test')->retryAfter);
        $this->assertSame('retry_not_due', app(TelegramDelivery::class)->send('event', 'Test')->code);
        $this->travel(121)->seconds();
        $this->assertSame('accepted', app(TelegramDelivery::class)->send('event', 'Test')->status);
        config(['notifications.telegram.per_minute' => 1]);
        $this->assertSame('local_rate_limited', app(TelegramDelivery::class)->send('different-event', 'Test')->code);
        Http::assertSentCount(2);
    }

    public function test_missing_state_storage_and_corrupt_claim_fail_closed(): void
    {
        Http::fake();
        config(['notifications.telegram.cache_store' => 'missing']);
        $this->assertSame('durable_database_cache_required', app(TelegramDelivery::class)->send('event', 'Test')->code);
        config(['notifications.telegram.cache_store' => 'array']);
        $recipient = hash('sha256', 'acerca|123:FAKE|-456');
        Cache::store('array')->forever('telegram:delivery:'.hash('sha256', $recipient.'|event'), 'corrupt');
        $this->assertSame('uncertain', app(TelegramDelivery::class)->send('event', 'Test')->status);
        Http::assertNothingSent();
    }

    public function test_queue_middleware_releases_only_known_safe_retries(): void
    {
        $job = new class {
            public ?int $delay = null;
            public function release(int $delay): void { $this->delay = $delay; }
        };
        (new RespectTelegramRetry)->handle($job, fn () => throw new TelegramRetryableException(125));
        $this->assertSame(125, $job->delay);
    }
}
