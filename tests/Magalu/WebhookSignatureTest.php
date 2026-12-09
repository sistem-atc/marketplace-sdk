<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\Magalu\Endpoints\Webhooks\WebhookMethods;
use SistemAtc\Marketplaces\Magalu\Support\HttpClientFactory;
use SistemAtc\Marketplaces\Magalu\Support\WebhookSignature;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;

// Vetor montado com a receita da doc (HMAC-SHA256 de "{timestamp}.{body}").
const MAGALU_WH_BODY = '{"topic":"orders_delivery","data":{"status":"shipped"}}';
const MAGALU_WH_TS = '1765281600';

function magaluWhSig(string $secret, string $body = MAGALU_WH_BODY, string $ts = MAGALU_WH_TS): string
{
    return 'sha256='.hash_hmac('sha256', $ts.'.'.$body, $secret);
}

it('verify: aceita a assinatura do secret atual', function () {
    expect(WebhookSignature::verify(MAGALU_WH_BODY, magaluWhSig('whsec_novo'), MAGALU_WH_TS, 'whsec_novo', now: (int) MAGALU_WH_TS))->toBeTrue();
});

it('verify: na rotacao (2 assinaturas no header) aceita qualquer um dos secrets', function () {
    $header = magaluWhSig('whsec_novo').', '.magaluWhSig('whsec_velho');

    expect(WebhookSignature::verify(MAGALU_WH_BODY, $header, MAGALU_WH_TS, 'whsec_velho', now: (int) MAGALU_WH_TS))->toBeTrue()
        ->and(WebhookSignature::verify(MAGALU_WH_BODY, $header, MAGALU_WH_TS, ['whsec_outro', 'whsec_novo'], now: (int) MAGALU_WH_TS))->toBeTrue();
});

it('verify: recusa corpo alterado, secret errado, timestamp trocado e header vazio', function () {
    $sig = magaluWhSig('whsec_novo');

    expect(WebhookSignature::verify(MAGALU_WH_BODY.' ', $sig, MAGALU_WH_TS, 'whsec_novo', now: (int) MAGALU_WH_TS))->toBeFalse()
        ->and(WebhookSignature::verify(MAGALU_WH_BODY, $sig, MAGALU_WH_TS, 'whsec_errado', now: (int) MAGALU_WH_TS))->toBeFalse()
        ->and(WebhookSignature::verify(MAGALU_WH_BODY, $sig, '1765281601', 'whsec_novo', now: (int) MAGALU_WH_TS))->toBeFalse()
        ->and(WebhookSignature::verify(MAGALU_WH_BODY, '', MAGALU_WH_TS, 'whsec_novo', now: (int) MAGALU_WH_TS))->toBeFalse();
});

it('verify: anti-replay recusa timestamp fora da tolerancia; null desliga', function () {
    $sig = magaluWhSig('whsec_novo');
    $tarde = (int) MAGALU_WH_TS + 301;

    expect(WebhookSignature::verify(MAGALU_WH_BODY, $sig, MAGALU_WH_TS, 'whsec_novo', now: $tarde))->toBeFalse()
        ->and(WebhookSignature::verify(MAGALU_WH_BODY, $sig, MAGALU_WH_TS, 'whsec_novo', toleranceSeconds: null, now: $tarde))->toBeTrue();
});

it('secretsFromSignup: extrai parameters.secret por subscription', function () {
    $resp = ['subscriptions' => [
        ['id' => 'sub-1', 'parameters' => ['url' => 'https://x', 'secret' => 'whsec_a'], 'topic' => 'sac_ticket'],
        ['id' => 'sub-2', 'parameters' => ['url' => 'https://x'], 'topic' => 'orders_delivery'],
    ]];

    expect(WebhookSignature::secretsFromSignup($resp))->toBe(['sub-1' => 'whsec_a']);
});

it('signup v1: exige HTTPS antes de chamar; v0 aceita HTTP', function () {
    config(['marketplaces.magalu.api_base' => 'https://api.magalu.com', 'marketplaces.magalu.token_url' => 'https://idp/token']);
    Http::fake(['*' => Http::response(['subscriptions' => []])]);
    $integration = new FakeIntegration(accessToken: 'jwt', refreshToken: 'rt', settings: ['client_id' => 'c', 'client_secret' => 's', 'tenant_id' => 't'], active: true, expired: false);
    $wh = new WebhookMethods(HttpClientFactory::make($integration), $integration);

    expect(fn () => $wh->signup('http://inseguro.example/wh', 'orders_delivery'))->toThrow(InvalidArgumentException::class, 'HTTPS');
    Http::assertNothingSent();

    $wh->signup('https://bunker.example/wh', 'orders_delivery');
    $wh->signupV0('http://legado.example/wh');
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'https://api.magalu.com/v1/onboarding/signup' && $r['webhook'] === 'https://bunker.example/wh' && $r['topic_id'] === 'orders_delivery');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.magalu.com/v0/onboarding/signup');
});
