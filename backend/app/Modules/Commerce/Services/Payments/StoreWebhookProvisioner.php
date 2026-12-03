<?php

namespace App\Modules\Commerce\Services\Payments;

use App\Modules\Commerce\Enums\WebhookStatus;
use App\Modules\Commerce\Models\StorePaymentGateway;
use App\Modules\Integrations\Enums\GatewayMode;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Integrations\Services\Testing\GatewayConnectionTester;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Decision #213 (client): the vendor enters only the API keys; the store's webhook is
 * created with the store's OWN keys once their connection check passes.
 *
 *  - Stripe: list `webhook_endpoints` and match our URL; an endpoint we know (same id, the
 *    signing secret stored) is reused, any other one for our URL is deleted and recreated
 *    (Stripe returns the `secret` only on create). The secret is stored as the row's
 *    encrypted `webhook_secret` credential. Test and live keys each get their own endpoint.
 *  - PayPal: list the app's webhooks and match our URL (reused as is), else create one; its
 *    id is the row's `webhook_id` credential (used for signature verification).
 *  - On key / mode change or when the gateway is switched off, the old endpoint is deleted
 *    with the keys that created it (best effort).
 *
 * A failure (restricted key without webhook permission, unreachable API, PayPal refusing a
 * non-https URL) marks the row `failed` with the reason; orders still complete through the
 * server-side confirmation on return (PaymentService::confirm / handleReturn), so the order
 * flow never depends only on the webhook.
 */
class StoreWebhookProvisioner
{
    /**
     * Credential the provisioner manages per gateway (hidden from the vendor form).
     *
     * @var array<string, string>
     */
    public const MANAGED_CREDENTIAL = [
        'stripe' => 'webhook_secret',
        'paypal' => 'webhook_id',
    ];

    /**
     * Events the order and refund flow reads (StripePaymentIntentDriver /
     * StripeCheckoutDriver::refundEvents, PaypalCheckoutDriver).
     *
     * @var array<string, list<string>>
     */
    public const EVENTS = [
        'stripe' => [
            'payment_intent.succeeded', 'payment_intent.payment_failed', 'payment_intent.canceled',
            'charge.refunded', 'charge.refund.updated', 'refund.created', 'refund.updated', 'refund.failed',
        ],
        'paypal' => [
            'CHECKOUT.ORDER.APPROVED', 'CHECKOUT.ORDER.VOIDED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED',
            'PAYMENT.CAPTURE.DECLINED', 'PAYMENT.CAPTURE.REFUNDED', 'PAYMENT.REFUND.COMPLETED', 'PAYMENT.REFUND.FAILED',
            'PAYMENT.REFUND.CANCELLED', 'PAYMENT.REFUND.PENDING',
        ],
    ];

    public static function manages(PaymentGatewayCode $code, string $credential): bool
    {
        return (self::MANAGED_CREDENTIAL[$code->value] ?? null) === $credential;
    }

    public static function supports(PaymentGatewayCode $code): bool
    {
        return array_key_exists($code->value, self::MANAGED_CREDENTIAL);
    }

    /**
     * Create or reuse the webhook of the row's own keys and store its secret / id.
     */
    public function sync(StorePaymentGateway $row, string $url): void
    {
        if (! self::supports($row->code) || ! $row->use_own) {
            return;
        }

        $credentials = $row->credentials ?? [];

        try {
            [$endpointId, $credential] = match ($row->code) {
                PaymentGatewayCode::Stripe => $this->stripe($row, $credentials, $url),
                default => $this->paypal($row, $credentials, $url),
            };
        } catch (RuntimeException|ConnectionException $exception) {
            $row->forceFill([
                'webhook_status' => WebhookStatus::Failed,
                'webhook_error' => mb_substr($exception->getMessage(), 0, 500),
            ])->save();

            return;
        }

        $credentials[self::MANAGED_CREDENTIAL[$row->code->value]] = $credential;
        $row->forceFill([
            'credentials' => $credentials,
            'webhook_endpoint_id' => $endpointId,
            'webhook_mode' => $row->mode,
            'webhook_status' => WebhookStatus::Connected,
            'webhook_error' => null,
        ])->save();
    }

    /**
     * Delete the endpoint created with these (old) keys and forget it on the row.
     *
     * @param  array<string, string>  $credentials  the keys that created it
     */
    public function remove(StorePaymentGateway $row, array $credentials, ?GatewayMode $mode = null): void
    {
        if ($row->webhook_endpoint_id === null || ! self::supports($row->code)) {
            return;
        }

        try {
            match ($row->code) {
                PaymentGatewayCode::Stripe => $this->stripeHttp($credentials)->delete('/v1/webhook_endpoints/'.$row->webhook_endpoint_id),
                default => $this->paypalHttp($credentials, $mode ?? $row->webhook_mode ?? $row->mode)->delete('/v1/notifications/webhooks/'.$row->webhook_endpoint_id),
            };
        } catch (RuntimeException|ConnectionException) {
            // Best effort: an endpoint we cannot delete only receives events we ignore.
        }

        $managed = self::MANAGED_CREDENTIAL[$row->code->value];
        $stored = $row->credentials ?? [];
        unset($stored[$managed]);

        $row->forceFill([
            'credentials' => $stored === [] ? null : $stored,
            'webhook_endpoint_id' => null,
            'webhook_mode' => null,
            'webhook_status' => null,
            'webhook_error' => null,
        ]);
    }

    /**
     * @param  array<string, string>  $credentials
     * @return array{0: string, 1: string} endpoint id, signing secret
     */
    private function stripe(StorePaymentGateway $row, array $credentials, string $url): array
    {
        $http = $this->stripeHttp($credentials);
        $existing = collect($this->ensure($http->get('/v1/webhook_endpoints', ['limit' => 100]))->json('data') ?? [])
            ->filter(static fn ($endpoint): bool => is_array($endpoint) && ($endpoint['url'] ?? null) === $url);
        $known = $existing->first(static fn (array $endpoint): bool => $endpoint['id'] === $row->webhook_endpoint_id);

        if ($known !== null && filled($credentials['webhook_secret'] ?? null)) {
            return [(string) $known['id'], (string) $credentials['webhook_secret']];
        }

        // The secret of an endpoint is only returned on create: recreate ours.
        foreach ($existing as $endpoint) {
            $this->ensure($http->delete('/v1/webhook_endpoints/'.$endpoint['id']));
        }

        // Our previous endpoint points at another URL (store host changed): it goes too.
        if ($row->webhook_endpoint_id !== null && $known === null && $existing->doesntContain('id', $row->webhook_endpoint_id)) {
            $http->delete('/v1/webhook_endpoints/'.$row->webhook_endpoint_id);
        }

        $created = $this->ensure($http->asForm()->post('/v1/webhook_endpoints', [
            'url' => $url,
            'enabled_events' => self::EVENTS['stripe'],
            'description' => (string) config('app.name').' storefront orders',
            'metadata' => ['source' => 'nogrgr-store-gateway', 'mode' => $row->mode->value],
        ]));

        $id = $created->json('id');
        $secret = $created->json('secret');

        if (! is_string($id) || ! is_string($secret) || $secret === '') {
            throw new RuntimeException('Stripe did not return the webhook signing secret.');
        }

        return [$id, $secret];
    }

    /**
     * @param  array<string, string>  $credentials
     * @return array{0: string, 1: string} webhook id (twice: endpoint id and the webhook_id credential)
     */
    private function paypal(StorePaymentGateway $row, array $credentials, string $url): array
    {
        $http = $this->paypalHttp($credentials, $row->mode);
        $existing = collect($this->ensure($http->get('/v1/notifications/webhooks'))->json('webhooks') ?? [])
            ->first(static fn ($webhook): bool => is_array($webhook) && ($webhook['url'] ?? null) === $url);

        if (is_array($existing) && is_string($existing['id'] ?? null)) {
            return [$existing['id'], $existing['id']];
        }

        $created = $this->ensure($http->post('/v1/notifications/webhooks', [
            'url' => $url,
            'event_types' => array_map(static fn (string $name): array => ['name' => $name], self::EVENTS['paypal']),
        ]));
        $id = $created->json('id');

        if (! is_string($id) || $id === '') {
            throw new RuntimeException('PayPal did not return the webhook id.');
        }

        return [$id, $id];
    }

    /**
     * @param  array<string, string>  $credentials
     */
    private function stripeHttp(array $credentials): PendingRequest
    {
        $secret = $credentials['secret_key'] ?? null;

        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('Stripe secret key missing.');
        }

        return Http::timeout(GatewayConnectionTester::TIMEOUT_SECONDS)->acceptJson()->baseUrl('https://api.stripe.com')->withToken($secret);
    }

    /**
     * @param  array<string, string>  $credentials
     */
    private function paypalHttp(array $credentials, GatewayMode $mode): PendingRequest
    {
        $base = GatewayConnectionTester::BASE_URLS['paypal'][$mode->value];
        $token = $this->ensure(Http::timeout(GatewayConnectionTester::TIMEOUT_SECONDS)->acceptJson()->baseUrl($base)
            ->withBasicAuth((string) ($credentials['client_id'] ?? ''), (string) ($credentials['client_secret'] ?? ''))
            ->asForm()->post('/v1/oauth2/token', ['grant_type' => 'client_credentials']))->json('access_token');

        if (! is_string($token)) {
            throw new RuntimeException('PayPal did not return an access token.');
        }

        return Http::timeout(GatewayConnectionTester::TIMEOUT_SECONDS)->acceptJson()->asJson()->baseUrl($base)->withToken($token);
    }

    private function ensure(Response $response): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $message = $response->json('error.message') ?? $response->json('message') ?? $response->json('error_description');

        throw new RuntimeException(is_string($message) ? $message : 'HTTP '.$response->status());
    }
}
