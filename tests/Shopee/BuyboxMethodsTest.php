<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\MarketPlaces;
use SistemAtc\Marketplaces\Shopee\Endpoints\BusinessInsights\BusinessInsightsMethods;
use SistemAtc\Marketplaces\Shopee\Endpoints\Buybox\BuyboxMethods;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;

/**
 * Buybox / Hot Listing (anuncio 1572, so' BR). Todas as chamadas sao POST,
 * inclusive as de leitura.
 */
function buyboxTestIntegration(): FakeIntegration
{
    return new FakeIntegration(
        accessToken: 'shopee-token',
        refreshToken: 'rt',
        settings: ['partner_id' => 2030136, 'partner_key' => 'fake-key', 'shop_id' => 999999],
        active: true,
        expired: false,
    );
}

function buyboxTestAssertPost(string $path, ?callable $extra = null): void
{
    Http::assertSent(function (Request $req) use ($path, $extra) {
        $url = $req->url();

        return $req->method() === 'POST'
            && str_contains($url, $path)
            && str_contains($url, 'partner_id=2030136')
            && str_contains($url, 'shop_id=999999')
            && str_contains($url, 'sign=')
            && ($extra === null || $extra($req));
    });
}

beforeEach(function () {
    config(['marketplaces.shopee.base_url' => 'https://partner.shopeemobile.com']);
    Http::preventStrayRequests();
});

describe('BuyboxMethods', function () {
    it('fica exposto pela fachada', function () {
        expect(MarketPlaces::Shopee()->buybox(buyboxTestIntegration()))->toBeInstanceOf(BuyboxMethods::class)
            ->and(MarketPlaces::Shopee()->businessInsights(buyboxTestIntegration()))->toBeInstanceOf(BusinessInsightsMethods::class);
    });

    it('getBuyboxModelsByShopId POST offset/limit com limit no teto de 250', function () {
        Http::fake(['*/api/v2/buybox/get_buybox_models_by_shop_id*' => Http::response(['error' => '', 'response' => [
            'model_list' => [['model_id' => 11, 'is_eligible' => true, 'model_toggle_on_status' => false]],
            'page_info' => ['offset' => 0, 'limit' => 250, 'total_count' => 1],
        ]])]);

        $out = MarketPlaces::Shopee()->buybox(buyboxTestIntegration())->getBuyboxModelsByShopId(0, 999);

        expect($out['model_list'][0]['model_id'])->toBe(11);
        buyboxTestAssertPost('/api/v2/buybox/get_buybox_models_by_shop_id', fn ($req) => $req->data() === ['offset' => 0, 'limit' => 250]);
    });

    it('getBuyboxModelsByModelId e getBuyboxModelPerformance mandam model_id_list como array de int', function () {
        Http::fake([
            '*/api/v2/buybox/get_buybox_models_by_model_id*' => Http::response(['error' => '', 'response' => ['model_list' => []]]),
            '*/api/v2/buybox/get_buybox_model_performance*' => Http::response(['error' => '', 'response' => ['performance_list' => [['model_id' => 5, 'past_7_days_sold_count' => 3]]]]),
        ]);
        $c = MarketPlaces::Shopee()->buybox(buyboxTestIntegration());

        $c->getBuyboxModelsByModelId([5, '6']);
        $perf = $c->getBuyboxModelPerformance([5]);

        expect($perf['performance_list'][0]['past_7_days_sold_count'])->toBe(3);
        buyboxTestAssertPost('/api/v2/buybox/get_buybox_models_by_model_id', fn ($req) => $req->data() === ['model_id_list' => [5, 6]]);
        buyboxTestAssertPost('/api/v2/buybox/get_buybox_model_performance', fn ($req) => $req->data() === ['model_id_list' => [5]]);
    });

    it('getBuyboxShopPerformance POST sem parametros', function () {
        Http::fake(['*/api/v2/buybox/get_buybox_shop_performance*' => Http::response(['error' => '', 'response' => ['total_sold_count' => 42, 'sales' => 1234.5]])]);

        $out = MarketPlaces::Shopee()->buybox(buyboxTestIntegration())->getBuyboxShopPerformance();

        expect($out['total_sold_count'])->toBe(42);
        buyboxTestAssertPost('/api/v2/buybox/get_buybox_shop_performance');
    });

    it('updateBuyboxModelEnrollment manda model_id + model_toggle_on_status', function () {
        Http::fake(['*/api/v2/buybox/update_buybox_model_enrollment*' => Http::response(['error' => '', 'response' => ['model_id' => 9, 'model_toggle_on_status' => true]])]);

        $out = MarketPlaces::Shopee()->buybox(buyboxTestIntegration())->updateBuyboxModelEnrollment(9, true);

        expect($out['model_toggle_on_status'])->toBeTrue();
        buyboxTestAssertPost('/api/v2/buybox/update_buybox_model_enrollment', fn ($req) => $req->data() === ['model_id' => 9, 'model_toggle_on_status' => true]);
    });
});

describe('BusinessInsightsMethods', function () {
    it('getMarketingHotListing POST com period e product_id_list em CSV; devolve a resposta inteira (envelope code/msg/result)', function () {
        Http::fake(['*/api/v2/business_insights/get_marketing_hot_listing*' => Http::response([
            'code' => 0,
            'msg' => 'ok',
            'result' => [['order_type' => 'paid', 'key_metrics' => ['key_metrics' => ['sales' => 10.5]]]],
        ])]);

        $out = MarketPlaces::Shopee()->businessInsights(buyboxTestIntegration())
            ->getMarketingHotListing(1764547200, 1765152000, 'past7days', [111, 222]);

        expect($out['code'])->toBe(0)
            ->and($out['result'][0]['order_type'])->toBe('paid');
        buyboxTestAssertPost('/api/v2/business_insights/get_marketing_hot_listing', fn ($req) => $req->data() === [
            'start_time' => 1764547200,
            'end_time' => 1765152000,
            'period' => 'past7days',
            'product_id_list' => '111,222',
        ]);
    });

    it('getMarketingHotListing omite product_id_list quando nao informado', function () {
        Http::fake(['*/api/v2/business_insights/get_marketing_hot_listing*' => Http::response(['code' => 0, 'msg' => 'ok', 'result' => []])]);

        MarketPlaces::Shopee()->businessInsights(buyboxTestIntegration())->getMarketingHotListing(1, 2, 'yesterday');

        Http::assertSent(fn ($req) => ! array_key_exists('product_id_list', $req->data()));
    });
});
