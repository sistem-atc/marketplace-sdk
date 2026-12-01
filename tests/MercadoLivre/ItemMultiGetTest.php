<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\MarketPlaces;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;

function mlItemIntegration(): FakeIntegration
{
    return new FakeIntegration(
        accessToken: 'ml-bearer',
        refreshToken: 'rt',
        settings: ['client_id' => 'cli', 'client_secret' => 'sec'],
        active: true,
        expired: false,
    );
}

beforeEach(function () {
    config(['marketplaces.mercadolivre.api_base' => 'https://api.mercadolibre.com']);
    Http::preventStrayRequests();
});

it('multiGet usa /items/bulk com atributos prefixados em body. (max 20 ids)', function () {
    Http::fake([
        'api.mercadolibre.com/items/bulk*' => Http::response([
            ['id' => 'MLB1', 'status_code' => 200, 'body' => ['id' => 'MLB1', 'seller_custom_field' => '14']],
            ['id' => 'MLB2', 'status_code' => 404],
        ], 200),
    ]);

    $resp = MarketPlaces::MercadoLivre()->items(mlItemIntegration())
        ->multiGet(['MLB1', 'MLB2'], ['id', 'seller_custom_field']);

    expect($resp)->toHaveCount(2)
        ->and($resp[0]->code)->toBe(200)
        ->and($resp[0]->body?->sellerCustomField)->toBe('14')
        ->and($resp[1]->code)->toBe(404)
        ->and($resp[1]->body)->toBeNull();

    Http::assertSent(function ($req) {
        return str_contains($req->url(), '/items/bulk?')
            && str_contains($req->url(), 'ids=MLB1%2CMLB2')
            && str_contains($req->url(), 'attributes=id%2Cstatus_code%2Cbody.id%2Cbody.seller_custom_field');
    });
});

it('usersMultiGet usa /users/bulk e devolve {code, body}', function () {
    Http::fake([
        'api.mercadolibre.com/users/bulk*' => Http::response([
            ['id' => '1', 'status_code' => 200, 'body' => ['id' => 1, 'nickname' => 'X']],
        ], 200),
    ]);

    $resp = MarketPlaces::MercadoLivre()->sites(mlItemIntegration())->usersMultiGet([1]);

    expect($resp[0]['code'])->toBe(200)->and($resp[0]['body']['nickname'])->toBe('X');
    Http::assertSent(fn ($req) => str_contains($req->url(), '/users/bulk?'));
});

it('multiGet retorna [] sem ids', function () {
    expect(MarketPlaces::MercadoLivre()->items(mlItemIntegration())->multiGet([]))->toBe([]);
});
