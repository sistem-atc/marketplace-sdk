<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\Magalu\Support\HttpClientFactory;
use SistemAtc\Marketplaces\Magalu\Endpoints\Promotion\PromotionMethods;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;

function magaluPromotionIntegration(): FakeIntegration
{
    return new FakeIntegration(
        accessToken: 'jwt-promotion',
        refreshToken: 'rt-fake',
        settings: ['client_id' => 'cli', 'client_secret' => 'sec', 'tenant_id' => 'tenant-promotion'],
        active: true,
        expired: false,
    );
}

function magaluPromotionClient(): PromotionMethods
{
    $integration = magaluPromotionIntegration();

    return new PromotionMethods(HttpClientFactory::make($integration), $integration);
}

/**
 * Confere verbo, URL completa (path + query parseada), Bearer, X-Tenant-Id e body JSON.
 *
 * @param array<string, mixed> $query
 * @param array<mixed>|null $body null = nao confere body
 */
function magaluPromotionSent(string $method, string $url, array $query = [], ?array $body = null, array $headers = []): void
{
    Http::assertSent(function (Request $req) use ($method, $url, $query, $body, $headers): bool {
        $parts = parse_url($req->url());
        $actualUrl = $parts['scheme'].'://'.$parts['host'].($parts['path'] ?? '');
        // parse_str() troca '.' por '_' (seller.id → seller_id); parse manual preserva a chave.
        $actualQuery = [];
        foreach (array_filter(explode('&', $parts['query'] ?? '')) as $pair) {
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            $actualQuery[urldecode($k)] = urldecode($v);
        }

        if ($req->method() !== $method || $actualUrl !== $url) return false;
        if ($actualQuery != $query) return false;
        if (! $req->hasHeader('Authorization', 'Bearer jwt-promotion')) return false;
        if (! $req->hasHeader('X-Tenant-Id', 'tenant-promotion')) return false;
        foreach ($headers as $k => $v) {
            if (! $req->hasHeader($k, $v)) return false;
        }
        if ($body !== null && json_decode($req->body(), true) !== $body) return false;

        return true;
    });
}

beforeEach(function () {
    config([
        'marketplaces.magalu.api_base' => 'https://api.magalu.com',
        'marketplaces.magalu.services_base' => 'https://services.magalu.com',
        'marketplaces.magalu.token_url' => 'https://autoseg-idp.luizalabs.com/oauth/token',
    ]);
    Http::fake(fn (Request $req) => str_contains($req->url(), '/attachments/')
        ? Http::response('BIN', 200, ['Content-Type' => 'image/png'])
        : Http::response(['ok' => true, 'results' => []]));
});

describe('PromotionMethods', function () {
    it('list: GET /seller/v1/promotions com filtros e paginacao', function () {
        $resp = magaluPromotionClient()->list(['type' => 'percentage_discount', 'origin' => 'channel'], limit: 20, offset: 40, sort: 'created_at:asc');

        expect($resp)->toBeArray()->toHaveKey('ok');
        magaluPromotionSent('GET', 'https://api.magalu.com/seller/v1/promotions', ['type' => 'percentage_discount', 'origin' => 'channel', '_limit' => '20', '_offset' => '40', '_sort' => 'created_at:asc'], null);
    });

    it('get: GET /seller/v1/promotions/{id}', function () {
        $resp = magaluPromotionClient()->get('promo-1');

        expect($resp)->toBeArray()->toHaveKey('ok');
        magaluPromotionSent('GET', 'https://api.magalu.com/seller/v1/promotions/promo-1', [], null);
    });

    it('apply: POST /seller/v1/promotions/{id}/apply', function () {
        $resp = magaluPromotionClient()->apply('promo-1');

        expect($resp)->toBeArray()->toHaveKey('ok');
        magaluPromotionSent('POST', 'https://api.magalu.com/seller/v1/promotions/promo-1/apply', [], null);
    });

    it('listSkus: GET /seller/v1/promotions/{id}/skus', function () {
        $resp = magaluPromotionClient()->listSkus('promo-1', limit: 5, offset: 10, sort: 'created_at:desc');

        expect($resp)->toBeArray()->toHaveKey('ok');
        magaluPromotionSent('GET', 'https://api.magalu.com/seller/v1/promotions/promo-1/skus', ['_limit' => '5', '_offset' => '10', '_sort' => 'created_at:desc'], null);
    });

    it('getSku: GET /seller/v1/promotions/{id}/skus/{sku}', function () {
        $resp = magaluPromotionClient()->getSku('promo-1', 'SKU 1');

        expect($resp)->toBeArray()->toHaveKey('ok');
        magaluPromotionSent('GET', 'https://api.magalu.com/seller/v1/promotions/promo-1/skus/SKU%201', [], null);
    });

    it('updateSku: PUT com preco promocional e limite (PATCH saiu em set/2026)', function () {
        $resp = magaluPromotionClient()->updateSku('promo-1', 'SKU1', channelId: 'ch-1', promotionalPrice: 4990, inventoryLimit: 10);

        expect($resp)->toBeArray()->toHaveKey('ok');
        magaluPromotionSent('PUT', 'https://api.magalu.com/seller/v1/promotions/promo-1/skus/SKU1', [], ['channel' => ['id' => 'ch-1'], 'price' => ['promotional' => ['value' => 4990, 'currency' => 'BRL', 'normalizer' => 100]], 'inventory' => ['limit' => 10]]);
    });

    it('removeSku: DELETE /seller/v1/promotions/{id}/skus/{sku}', function () {
        $resp = magaluPromotionClient()->removeSku('promo-1', 'SKU1');

        expect($resp)->toBeArray()->toHaveKey('ok');
        magaluPromotionSent('DELETE', 'https://api.magalu.com/seller/v1/promotions/promo-1/skus/SKU1', [], null);
    });

    it('subscribe: POST subscriptions com channel e limit', function () {
        $resp = magaluPromotionClient()->subscribe('promo-1', channelId: 'ch-1', limit: 100);

        expect($resp)->toBeArray()->toHaveKey('ok');
        magaluPromotionSent('POST', 'https://api.magalu.com/seller/v1/promotions/promo-1/subscriptions', [], ['channel' => ['id' => 'ch-1'], 'limit' => 100]);
    });

    it('unsubscribe: DELETE subscriptions', function () {
        $resp = magaluPromotionClient()->unsubscribe('promo-1');

        expect($resp)->toBeArray()->toHaveKey('ok');
        magaluPromotionSent('DELETE', 'https://api.magalu.com/seller/v1/promotions/promo-1/subscriptions', [], null);
    });

    it('unsubscribe/removeSku: mandam o motivo no body quando informado', function () {
        magaluPromotionClient()->unsubscribe('promo-1', reasonCode: 'OUT_OF_STOCK', reasonDescription: 'Sem estoque');
        magaluPromotionClient()->removeSku('promo-1', 'SKU1', reasonCode: 'PRICE');

        magaluPromotionSent('DELETE', 'https://api.magalu.com/seller/v1/promotions/promo-1/subscriptions', [], ['reason' => ['code' => 'OUT_OF_STOCK', 'description' => 'Sem estoque']]);
        magaluPromotionSent('DELETE', 'https://api.magalu.com/seller/v1/promotions/promo-1/skus/SKU1', [], ['reason' => ['code' => 'PRICE']]);
    });

    it('list: status repetido na query (?status=a&status=b), nunca status[0]=', function () {
        magaluPromotionClient()->list(['status' => ['active', 'pending'], 'type' => 'coupon_discount'], limit: 10);

        Http::assertSent(function (Request $req): bool {
            $q = (string) parse_url($req->url(), PHP_URL_QUERY);

            return $req->method() === 'GET'
                && str_starts_with($req->url(), 'https://api.magalu.com/seller/v1/promotions?')
                && $q === 'status=active&status=pending&type=coupon_discount&_limit=10&_offset=0'
                && $req->hasHeader('X-Tenant-Id', 'tenant-promotion');
        });
    });

    it('list: status como string unica vai como parametro simples', function () {
        magaluPromotionClient()->list(['status' => 'finished']);

        magaluPromotionSent('GET', 'https://api.magalu.com/seller/v1/promotions', ['status' => 'finished', '_limit' => '50', '_offset' => '0'], null);
    });

    it('create: POST /seller/v1/promotions com o body inteiro', function () {
        $data = [
            'name' => 'Black',
            'channel' => ['id' => 'ch-1', 'name' => 'Magalu'],
            'type' => ['id' => 'percentage_discount', 'description' => 'Desconto'],
            'validity' => ['starts_at' => '2026-12-10T00:00:00Z', 'ends_at' => '2026-12-20T00:00:00Z'],
            'scope' => ['type' => 'sku'],
            'benefits' => ['type' => 'percentage_discount', 'investment' => ['seller' => ['value' => 10]]],
        ];
        magaluPromotionClient()->create($data);

        magaluPromotionSent('POST', 'https://api.magalu.com/seller/v1/promotions', [], $data);
    });

    it('performance: GET /seller/v1/promotions/{id}/performance', function () {
        magaluPromotionClient()->performance('promo-1');

        magaluPromotionSent('GET', 'https://api.magalu.com/seller/v1/promotions/promo-1/performance', [], null);
    });

    it('listBySku: GET /seller/v1/skus/{sku}/promotions paginado', function () {
        magaluPromotionClient()->listBySku('SKU 1', limit: 5, offset: 0, sort: 'updated_at:desc');

        magaluPromotionSent('GET', 'https://api.magalu.com/seller/v1/skus/SKU%201/promotions', ['_limit' => '5', '_offset' => '0', '_sort' => 'updated_at:desc'], null);
    });
});
