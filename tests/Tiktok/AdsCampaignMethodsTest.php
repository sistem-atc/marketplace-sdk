<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\MarketPlaces;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;
use SistemAtc\Marketplaces\Tiktok\Ads\Exceptions\TiktokAdsRequestException;

function makeTiktokAdsCampaignIntegration(): FakeIntegration
{
    return new FakeIntegration(
        accessToken: 'ads-long-lived-token',
        refreshToken: null,
        settings: ['advertiser_ids' => ['7000001']],
        active: true,
        expired: false,
    );
}

describe('MarketPlaces::Tiktok()->adsCampaigns()', function () {
    it('campaigns pede os campos de status e pagina ate a ultima pagina', function () {
        Http::fakeSequence('business-api.tiktok.com/open_api/v1.3/campaign/get/*')
            ->push(['code' => 0, 'message' => 'OK', 'data' => [
                'list' => [['campaign_id' => '1879054760808497', 'campaign_name' => 'Dia da Marca', 'operation_status' => 'ENABLE']],
                'page_info' => ['total_page' => 2],
            ]])
            ->push(['code' => 0, 'message' => 'OK', 'data' => [
                'list' => [['campaign_id' => '1870167818187825', 'campaign_name' => 'conversao', 'operation_status' => 'DISABLE']],
                'page_info' => ['total_page' => 2],
            ]]);

        $rows = MarketPlaces::Tiktok()->adsCampaigns(makeTiktokAdsCampaignIntegration())->campaigns('7000001');

        expect($rows)->toHaveCount(2)
            ->and($rows[0]['operation_status'])->toBe('ENABLE')
            ->and($rows[1]['operation_status'])->toBe('DISABLE');

        Http::assertSent(fn ($req) => str_contains($req->url(), '/open_api/v1.3/campaign/get/')
            && $req->header('Access-Token')[0] === 'ads-long-lived-token'
            && str_contains(urldecode($req->url()), '"operation_status"')
            && str_contains($req->url(), 'page_size=100'));
    });

    it('gmvMaxCampaigns manda o filtro obrigatorio de tipo de promocao', function () {
        Http::fake([
            'business-api.tiktok.com/open_api/v1.3/gmv_max/campaign/get/*' => Http::response(['code' => 0, 'message' => 'OK', 'data' => [
                'list' => [['campaign_id' => '1868436348617873', 'campaign_name' => 'Whey Core 70%', 'operation_status' => 'ENABLE']],
                'page_info' => ['total_page' => 1],
            ]]),
        ]);

        $rows = MarketPlaces::Tiktok()->adsCampaigns(makeTiktokAdsCampaignIntegration())->gmvMaxCampaigns('7000001');

        expect($rows)->toHaveCount(1)->and($rows[0]['campaign_name'])->toBe('Whey Core 70%');

        Http::assertSent(fn ($req) => str_contains($req->url(), '/gmv_max/campaign/get/')
            && str_contains(urldecode($req->url()), 'filtering={"gmv_max_promotion_types":["PRODUCT_GMV_MAX","LIVE_GMV_MAX"]}'));
    });

    it('sem o escopo de campanha a API devolve erro no corpo e vira excecao', function () {
        Http::fake([
            'business-api.tiktok.com/*' => Http::response(['code' => 40001, 'message' => 'Permission error: The access token lacks the required scope', 'data' => []]),
        ]);

        MarketPlaces::Tiktok()->adsCampaigns(makeTiktokAdsCampaignIntegration())->campaigns('7000001');
    })->throws(TiktokAdsRequestException::class, 'lacks the required scope');
});
