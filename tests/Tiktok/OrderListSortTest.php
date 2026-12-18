<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\MarketPlaces;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;

beforeEach(function () {
    config(['marketplaces.tiktok.base_url' => 'https://open-api.tiktokglobalshop.com']);
    Http::preventStrayRequests();
    Http::fake(['open-api.tiktokglobalshop.com/*' => Http::response(['code' => 0, 'data' => ['orders' => []]], 200)]);
});

function ttSortIntegration(): FakeIntegration
{
    return new FakeIntegration(
        accessToken: 'ACCESS',
        refreshToken: 'RT',
        settings: ['app_key' => 'ak', 'app_secret' => 'as', 'shop_id' => 'shop1', 'shop_cipher' => 'cipher1'],
        active: true,
        expired: false,
    );
}

/** @return array<string, string> */
function ttSentQuery(): array
{
    $query = [];
    Http::assertSent(function (Request $req) use (&$query): bool {
        parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $query);

        return str_contains($req->url(), '/orders/search');
    });

    return $query;
}

it('ordena pelo campo da janela, do mais antigo para o mais novo', function () {
    MarketPlaces::Tiktok()->orders(ttSortIntegration())->getOrderList(
        timeGe: 1_700_000_000,
        timeLt: 1_700_003_600,
        sortField: 'update_time',
    );

    $query = ttSentQuery();
    expect($query['sort_field'])->toBe('update_time')
        ->and($query['sort_order'])->toBe('ASC');
});

it('aceita ordem decrescente quando pedida', function () {
    MarketPlaces::Tiktok()->orders(ttSortIntegration())->getOrderList(
        timeGe: 1_700_000_000,
        timeLt: 1_700_003_600,
        sortOrder: 'desc',
    );

    $query = ttSentQuery();
    expect($query['sort_field'])->toBe('create_time')
        ->and($query['sort_order'])->toBe('DESC');
});
