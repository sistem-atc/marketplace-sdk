<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\MarketPlaces;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;
use SistemAtc\Marketplaces\Tiktok\DTO\Response\AffiliateSeller\FreeSampleRule;
use SistemAtc\Marketplaces\Tiktok\DTO\Response\Finance\StatementTransaction;
use SistemAtc\Marketplaces\Tiktok\DTO\Response\Finance\UnsettledTransaction;
use SistemAtc\Marketplaces\Tiktok\DTO\Response\Fulfillment\PackageDetailResponseDTO;
use SistemAtc\Marketplaces\Tiktok\DTO\Response\Order\PriceDetailResponseDTO;
use SistemAtc\Marketplaces\Tiktok\DTO\Response\Product\SizeChartSearchResponseDTO;

/*
 * Aderencia aos changelogs do TikTok Shop de nov/2026: Update Inventory com
 * modos, detail_url, LIVE_QUICK, medidas de atributo, size chart, amostra do
 * convite dirigido, promocoes do vendedor no price_detail, Smart Shipping,
 * AI Report, envio fracionado 3PL, troca de armazem (US) e Partner Campaign.
 */

beforeEach(function () {
    config(['marketplaces.tiktok.base_url' => 'https://open-api.tiktokglobalshop.com']);
});

function ttClIntegration(): FakeIntegration
{
    return new FakeIntegration(
        accessToken: 'access',
        refreshToken: 'rt',
        settings: ['app_key' => 'ak', 'app_secret' => 'as', 'shop_id' => 'shop1', 'shop_cipher' => 'cipher1'],
        active: true,
        expired: false,
    );
}

function ttClFakeOk(array $data = []): void
{
    Http::fake(['open-api.tiktokglobalshop.com/*' => Http::response(['code' => 0, 'message' => 'Success', 'data' => $data])]);
}

function ttClBody($req): array
{
    return json_decode($req->body(), true) ?? [];
}

describe('Update Inventory — modos INCREMENTAL / FULL', function () {
    it('sem modo manda o corpo de antes (so skus)', function () {
        ttClFakeOk();

        MarketPlaces::Tiktok()->products(ttClIntegration())
            ->updateStock('P1', [['id' => 'S1', 'inventory' => [['warehouse_id' => 'W1', 'quantity' => 3]]]]);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/product/202309/products/P1/stocks/update')
            && ! array_key_exists('sku_warehouse_stock_update_mode', ttClBody($req)));
    });

    it('INCREMENTAL aceita desvinculo puro, sem inventory', function () {
        ttClFakeOk();

        MarketPlaces::Tiktok()->products(ttClIntegration())->updateStock(
            'P1',
            [['id' => 'S1', 'unlink_warehouse_ids' => ['W9']]],
            'INCREMENTAL',
        );

        Http::assertSent(function ($req) {
            $body = ttClBody($req);

            return $body['sku_warehouse_stock_update_mode'] === 'INCREMENTAL'
                && $body['skus'][0]['unlink_warehouse_ids'] === ['W9'];
        });
    });

    it('devolve o envelope cru: data.errors pode vir com code 0', function () {
        ttClFakeOk(['errors' => [['code' => 12052900, 'message' => 'reserved stock', 'detail' => ['sku_id' => 'S1']]]]);

        $r = MarketPlaces::Tiktok()->products(ttClIntegration())->updateStock(
            'P1',
            [['id' => 'S1', 'inventory' => [['warehouse_id' => 'W1', 'quantity' => 1]]]],
            'INCREMENTAL',
        );

        expect($r['code'])->toBe(0)
            ->and($r['data']['errors'][0]['code'])->toBe(12052900);
    });

    it('recusa unlink fora do modo INCREMENTAL', function (?string $mode) {
        Http::fake();

        expect(fn () => MarketPlaces::Tiktok()->products(ttClIntegration())->updateStock(
            'P1',
            [['id' => 'S1', 'inventory' => [['warehouse_id' => 'W1', 'quantity' => 1]], 'unlink_warehouse_ids' => ['W2']]],
            $mode,
        ))->toThrow(InvalidArgumentException::class, 'INCREMENTAL');

        Http::assertNothingSent();
    })->with([['FULL'], [null]]);

    it('recusa o mesmo armazem em inventory e em unlink', function () {
        Http::fake();

        expect(fn () => MarketPlaces::Tiktok()->products(ttClIntegration())->updateStock(
            'P1',
            [['id' => 'S1', 'inventory' => [['warehouse_id' => 'W1', 'quantity' => 1]], 'unlink_warehouse_ids' => ['W1']]],
            'INCREMENTAL',
        ))->toThrow(InvalidArgumentException::class, 'W1');
    });

    it('recusa SKU vazio em INCREMENTAL e inventory vazio em FULL', function () {
        Http::fake();
        $products = MarketPlaces::Tiktok()->products(ttClIntegration());

        expect(fn () => $products->updateStock('P1', [['id' => 'S1', 'inventory' => []]], 'INCREMENTAL'))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn () => $products->updateStock('P1', [['id' => 'S1']], 'FULL'))
            ->toThrow(InvalidArgumentException::class);
    });

    it('recusa modo desconhecido', function () {
        Http::fake();

        expect(fn () => MarketPlaces::Tiktok()->products(ttClIntegration())->updateStock('P1', [], 'PARTIAL'))
            ->toThrow(InvalidArgumentException::class);
    });
});

describe('Get Product — detail_url e medidas', function () {
    it('pede GET_PRODUCT_DETAIL_URL em query_options e hidrata detail_url', function () {
        ttClFakeOk(['id' => 'P1', 'detail_url' => 'https://shop.tiktok.com/view/product/P1']);

        $dto = MarketPlaces::Tiktok()->products(ttClIntegration())->get('P1', ['GET_PRODUCT_DETAIL_URL']);

        expect($dto->detailUrl)->toBe('https://shop.tiktok.com/view/product/P1');
        Http::assertSent(fn ($req) => str_contains(urldecode($req->url()), 'query_options=GET_PRODUCT_DETAIL_URL'));
    });

    it('sem opcao nao manda query_options e detail_url fica null', function () {
        ttClFakeOk(['id' => 'P1']);

        $dto = MarketPlaces::Tiktok()->products(ttClIntegration())->get('P1');

        expect($dto->detailUrl)->toBeNull();
        Http::assertSent(fn ($req) => ! str_contains($req->url(), 'query_options'));
    });

    it('hidrata metric_standard_info do atributo', function () {
        ttClFakeOk(['id' => 'P1', 'product_attributes' => [[
            'id' => 'A1',
            'name' => 'Composicao',
            'values' => [['id' => 'V1', 'name' => 'Algodao']],
            'metric_standard_info' => [
                'id' => 'T1',
                'metric_value_module_infos' => [
                    ['id' => 'M1', 'value' => '60', 'unit_id' => 'U%'],
                    ['id' => 'M2', 'value' => '40'],
                ],
            ],
        ]]]);

        $attr = MarketPlaces::Tiktok()->products(ttClIntegration())->get('P1')->productAttributes[0];

        expect($attr->metricStandardInfo->id)->toBe('T1')
            ->and($attr->metricStandardInfo->metricValueModuleInfos[0]->value)->toBe('60')
            ->and($attr->metricStandardInfo->metricValueModuleInfos[0]->unitId)->toBe('U%')
            ->and($attr->metricStandardInfo->metricValueModuleInfos[1]->unitId)->toBeNull()
            ->and($attr->toArray()['metric_standard_info']['metric_value_module_infos'][1])->toBe(['id' => 'M2', 'value' => '40']);
    });
});

describe('Categorias, LIVE_QUICK e size chart', function () {
    it('getCategories manda is_live_quick como texto so quando informado', function () {
        ttClFakeOk(['categories' => []]);
        $cat = MarketPlaces::Tiktok()->category(ttClIntegration());

        $cat->getCategories('pt-BR', true);
        $cat->getCategories();

        Http::assertSent(fn ($req) => str_contains($req->url(), 'is_live_quick=true'));
        Http::assertSent(fn ($req) => ! str_contains($req->url(), 'is_live_quick'));
    });

    it('getCategoryRules usa a rota LOCAL /rules e devolve size_systems e seller_sku', function () {
        ttClFakeOk([
            'size_chart' => ['is_supported' => true, 'size_systems' => ['size_chart_size_system_us']],
            'seller_sku' => ['is_required' => true],
        ]);

        $rules = MarketPlaces::Tiktok()->category(ttClIntegration())->getCategoryRules('600001');

        expect($rules['size_chart']['size_systems'])->toBe(['size_chart_size_system_us'])
            ->and($rules['seller_sku']['is_required'])->toBeTrue();
        Http::assertSent(fn ($req) => $req->method() === 'GET'
            && str_contains($req->url(), '/product/202309/categories/600001/rules'));
    });

    it('size chart traz target_regions', function () {
        $dto = SizeChartSearchResponseDTO::fromArray(['size_chart' => [
            ['template_id' => 'SC1', 'target_regions' => ['US', 'GB']],
            ['template_id' => 'SC2'],
        ]]);

        expect($dto->sizeChart[0]->targetRegions)->toBe(['US', 'GB'])
            ->and($dto->sizeChart[1]->targetRegions)->toBeNull();
    });
});

describe('Convite dirigido — regra de amostra 202508', function () {
    it('create manda sample_fulfillment_content_type e use_product_sample_setting e NAO manda preferred_content_type', function () {
        ttClFakeOk();

        MarketPlaces::Tiktok()->affiliateSeller(ttClIntegration())->createTargetCollaboration(
            name: 'C',
            endTime: 1715654330,
            products: [['id' => 'P1', 'target_commission_rate' => 1500]],
            creatorUserOpenIds: ['OPEN1'],
            sellerContactInfo: ['email' => 'a@b.c'],
            hasFreeSample: true,
            preferredContentType: 'LIVE',
            sampleFulfillmentContentType: 'SHOPPABLE_LIVE',
            useProductSampleSetting: true,
        );

        Http::assertSent(function ($req) {
            $body = ttClBody($req);

            return $body['free_sample_rule'] === [
                'has_free_sample' => true,
                'is_sample_approval_exempt' => false,
                'sample_fulfillment_content_type' => 'SHOPPABLE_LIVE',
                'use_product_sample_setting' => true,
            ] && ! array_key_exists('preferred_content_type', $body);
        });
    });

    it('create sem os campos novos mantem o free_sample_rule de antes', function () {
        ttClFakeOk();

        MarketPlaces::Tiktok()->affiliateSeller(ttClIntegration())
            ->createTargetCollaboration('C', 1, [['id' => 'P1']], ['O1'], ['email' => 'a@b.c']);

        Http::assertSent(fn ($req) => ttClBody($req)['free_sample_rule'] === [
            'has_free_sample' => false,
            'is_sample_approval_exempt' => false,
        ]);
    });

    it('create recusa sample_fulfillment_content_type fora do enum', function () {
        Http::fake();

        expect(fn () => MarketPlaces::Tiktok()->affiliateSeller(ttClIntegration())->createTargetCollaboration(
            'C', 1, [], [], [], sampleFulfillmentContentType: 'VIDEO',
        ))->toThrow(InvalidArgumentException::class);
    });

    it('update manda use_product_sample_setting', function () {
        ttClFakeOk();

        MarketPlaces::Tiktok()->affiliateSeller(ttClIntegration())->updateTargetCollaboration(
            'TC1', 'C', 1, [['id' => 'P1']], ['O1'], ['email' => 'a@b.c'],
            useProductSampleSetting: false,
        );

        Http::assertSent(fn ($req) => str_contains($req->url(), '/affiliate_seller/202508/target_collaborations/TC1')
            && ttClBody($req)['free_sample_rule']['use_product_sample_setting'] === false);
    });

    it('FreeSampleRule hidrata os campos novos', function () {
        $r = FreeSampleRule::fromArray([
            'has_free_sample' => true,
            'is_sample_approval_exempt' => false,
            'sample_fulfillment_content_type' => 'SHOPPABLE_LIVE',
            'use_product_sample_setting' => true,
        ]);

        expect($r->sampleFulfillmentContentType)->toBe('SHOPPABLE_LIVE')
            ->and($r->useProductSampleSetting)->toBeTrue();
    });
});

describe('Price detail — promocoes bancadas pelo vendedor (US)', function () {
    it('hidrata as duas listas por item, com activity_id string', function () {
        $dto = PriceDetailResponseDTO::fromArray(['line_items' => [[
            'id' => '576461413032342720',
            'currency' => 'USD',
            'seller_funded_product_promotions' => [
                ['activity_id' => '7136104329798256386', 'discount_amount' => '2.25', 'discount_type' => 'COUPON'],
            ],
            'seller_funded_shipping_promotions' => [
                ['activity_id' => '7136104329798256387', 'discount_amount' => '1.00', 'discount_type' => 'ACTIVITY'],
            ],
        ], ['id' => 'L2']]]);

        $item = $dto->lineItems[0];
        expect($item->sellerFundedProductPromotions[0]->activityId)->toBe('7136104329798256386')
            ->and($item->sellerFundedProductPromotions[0]->discountAmount)->toBe('2.25')
            ->and($item->sellerFundedShippingPromotions[0]->discountType)->toBe('ACTIVITY')
            ->and($dto->lineItems[1]->sellerFundedProductPromotions)->toBeNull();
    });
});

describe('Finance — smart_shipping_fee_amount', function () {
    it('StatementTransaction e UnsettledTransaction carregam o campo como string', function () {
        $st = StatementTransaction::fromArray(['id' => 'T1', 'smart_shipping_fee_amount' => '1.25']);
        $un = UnsettledTransaction::fromArray(['id' => 'T2', 'smart_shipping_fee_amount' => 1.25]);

        expect($st->smartShippingFeeAmount)->toBe('1.25')
            ->and($st->toArray()['smart_shipping_fee_amount'])->toBe('1.25')
            ->and($un->smartShippingFeeAmount)->toBe('1.25');
    });
});

describe('AI Report (analytics 202611)', function () {
    it('cada metodo bate no path e verbo certos', function () {
        ttClFakeOk(['is_valid' => true]);
        $a = MarketPlaces::Tiktok()->analytics(ttClIntegration());

        $a->getAiReportCatalog();
        $a->getAiReportRules();
        $a->searchAiReportDimensionOptions(['dimension' => 'product', 'keyword' => 'whey']);
        $a->getAiReportCampaigns();
        $r = $a->validateAiReportQueryConfig(['metrics' => ['pay_amt']]);
        $a->queryAiReportData(['metrics' => ['pay_amt'], 'page_token' => 'NEXT']);

        expect($r['is_valid'])->toBeTrue();
        foreach ([
            ['GET', '/analytics/202611/ai_report/catalog'],
            ['GET', '/analytics/202611/ai_report/rules'],
            ['POST', '/analytics/202611/ai_report/dimension_options/search'],
            ['GET', '/analytics/202611/ai_report/campaigns'],
            ['POST', '/analytics/202611/ai_report/query_config/validate'],
            ['POST', '/analytics/202611/ai_report/data/query'],
        ] as [$method, $path]) {
            Http::assertSent(fn ($req) => $req->method() === $method && str_contains($req->url(), $path));
        }
        Http::assertSent(fn ($req) => str_contains($req->url(), '/data/query')
            && ttClBody($req)['page_token'] === 'NEXT');
    });
});

describe('Envio fracionado 3PL (fulfillment 202610)', function () {
    it('markPackageAsShipped manda shipping_info_list e order_line_list', function () {
        ttClFakeOk(['package_id' => '1162000000000000001']);

        $r = MarketPlaces::Tiktok()->fulfillment(ttClIntegration())->markPackageAsShipped(
            '576',
            [
                ['tracking_number' => '1Z1', 'shipping_provider_id' => 'UPS', 'note' => 'Cabeceira'],
                ['tracking_number' => '772', 'shipping_provider_id' => 'FDX', 'note' => 'Estrado'],
            ],
            [['order_line_id' => '5767675021119438849', 'sub_item_id' => '0']],
        );

        expect($r['package_id'])->toBe('1162000000000000001');
        Http::assertSent(function ($req) {
            $body = ttClBody($req);

            return $req->method() === 'POST'
                && str_contains($req->url(), '/fulfillment/202610/orders/576/packages')
                && count($body['shipping_info_list']) === 2
                && $body['order_line_list'][0]['order_line_id'] === '5767675021119438849';
        });
    });

    it('recusa mais de 5 rastreios, rastreio repetido e varios rastreios sem UMA linha', function () {
        Http::fake();
        $f = MarketPlaces::Tiktok()->fulfillment(ttClIntegration());
        $info = fn (string $t) => ['tracking_number' => $t, 'shipping_provider_id' => 'X'];

        expect(fn () => $f->markPackageAsShipped('O', array_map($info, ['1', '2', '3', '4', '5', '6']), [['order_line_id' => 'L']]))
            ->toThrow(InvalidArgumentException::class, 'de 1 a 5')
            ->and(fn () => $f->markPackageAsShipped('O', [$info('A'), $info('A')], [['order_line_id' => 'L']]))
            ->toThrow(InvalidArgumentException::class, '21011025')
            ->and(fn () => $f->markPackageAsShipped('O', [$info('A'), $info('B')]))
            ->toThrow(InvalidArgumentException::class, 'UMA linha')
            ->and(fn () => $f->updatePackageShippingInfoList('PKG', []))
            ->toThrow(InvalidArgumentException::class);

        Http::assertNothingSent();
    });

    it('updatePackageShippingInfoList manda a lista inteira na rota 202610, sem type', function () {
        ttClFakeOk();

        MarketPlaces::Tiktok()->fulfillment(ttClIntegration())->updatePackageShippingInfoList('PKG1', [
            ['tracking_number' => '1Z1', 'shipping_provider_id' => 'UPS'],
            ['tracking_number' => '1Z2', 'shipping_provider_id' => 'UPS'],
        ]);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/fulfillment/202610/packages/PKG1/shipping_info/update')
            && count(ttClBody($req)['shipping_info_list']) === 2
            && ! array_key_exists('type', ttClBody($req)));
    });

    it('Package Detail le shipping_info[] no pacote fracionado', function () {
        $dto = PackageDetailResponseDTO::fromArray([
            'package_id' => '1162000000000000001',
            'package_status' => 'FULFILLING',
            'package_sub_status' => '',
            'split_and_combine_tag' => 'SPLIT',
            'shipping_info' => [
                ['tracking_number' => '1Z1', 'shipping_provider_id' => '66', 'shipping_provider_name' => 'UPS', 'split_seller_node' => 'Headboard'],
                ['tracking_number' => '1Z2', 'shipping_provider_id' => '66', 'shipping_provider_name' => 'UPS', 'split_seller_node' => 'Bed frame'],
            ],
        ]);

        expect($dto->isSplitShipment())->toBeTrue()
            ->and($dto->parcels())->toHaveCount(2)
            ->and($dto->parcels()[1]->splitSellerNode)->toBe('Bed frame')
            ->and($dto->packageSubStatus)->toBe('');
    });

    it('Package Detail de 1 rastreio cai nos campos planos', function () {
        $dto = PackageDetailResponseDTO::fromArray([
            'package_id' => 'P', 'tracking_number' => 'BR123', 'shipping_provider_id' => '9', 'shipping_provider_name' => 'Correios',
        ]);

        expect($dto->isSplitShipment())->toBeFalse()
            ->and($dto->parcels()[0]->trackingNumber)->toBe('BR123')
            ->and($dto->parcels()[0]->shippingProviderName)->toBe('Correios')
            ->and(PackageDetailResponseDTO::fromArray(['package_id' => 'P'])->parcels())->toBe([]);
    });
});

describe('Troca de armazem antes da etiqueta (US)', function () {
    it('getEligibleShippingServices manda warehouse_id no corpo', function () {
        ttClFakeOk(['shipping_services' => []]);

        MarketPlaces::Tiktok()->fulfillment(ttClIntegration())
            ->getEligibleShippingServices('O1', ['L1'], warehouseId: '7559598297381865271');

        Http::assertSent(fn ($req) => ttClBody($req)['warehouse_id'] === '7559598297381865271');
    });

    it('createPackage (202512) manda warehouse_id e omite quando null', function () {
        ttClFakeOk(['package_id' => 'PK']);
        $f = MarketPlaces::Tiktok()->fulfillment(ttClIntegration());

        $f->createPackage('1', orderId: 'O1', warehouseId: 'W1');
        $f->createPackage('1', orderId: 'O2');

        Http::assertSent(fn ($req) => str_contains($req->url(), '/fulfillment/202512/packages')
            && (ttClBody($req)['order_id'] ?? null) === 'O1' && ttClBody($req)['warehouse_id'] === 'W1');
        Http::assertSent(fn ($req) => (ttClBody($req)['order_id'] ?? null) === 'O2'
            && ! array_key_exists('warehouse_id', ttClBody($req)));
    });

    it('createPackageV202309 usa o corpo antigo (order_line_item_ids, sem ship_type)', function () {
        ttClFakeOk(['package_id' => 'PK']);

        $dto = MarketPlaces::Tiktok()->fulfillment(ttClIntegration())->createPackageV202309(
            '2882335594258860015',
            ['32132124331234'],
            shippingServiceId: '288233559123860015',
            warehouseId: '7559598297381865271',
        );

        expect($dto->packageId)->toBe('PK');
        Http::assertSent(function ($req) {
            $body = ttClBody($req);

            return str_contains($req->url(), '/fulfillment/202309/packages')
                && $body['order_line_item_ids'] === ['32132124331234']
                && $body['warehouse_id'] === '7559598297381865271'
                && ! array_key_exists('ship_type', $body);
        });
    });
});

describe('Partner Campaign do seller (affiliate_seller 202611)', function () {
    it('os 5 endpoints batem no path e verbo certos', function () {
        ttClFakeOk(['campaigns' => []]);
        $s = MarketPlaces::Tiktok()->affiliateSeller(ttClIntegration());

        $s->searchPartnerCampaigns(['status' => 'ONLINE']);
        $s->getPartnerCampaign('CP1');
        $s->getPartnerCampaignCandidateProducts('CP1', pageToken: 'T2');
        $s->registerPartnerCampaignProducts('CP1', ['products' => [['product_id' => 'P1', 'commission_rate' => 1500]]]);
        $s->getPartnerCampaignRegisteredProducts('CP1');

        Http::assertSent(fn ($req) => $req->method() === 'GET'
            && str_contains($req->url(), '/affiliate_seller/202611/partner_campaigns?')
            && str_contains($req->url(), 'status=ONLINE'));
        Http::assertSent(fn ($req) => $req->method() === 'GET' && str_contains($req->url(), '/partner_campaigns/CP1?'));
        Http::assertSent(fn ($req) => str_contains($req->url(), '/partner_campaigns/CP1/candidate_products')
            && str_contains($req->url(), 'page_token=T2'));
        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_contains($req->url(), '/partner_campaigns/CP1/products')
            && ttClBody($req)['products'][0]['commission_rate'] === 1500);
        Http::assertSent(fn ($req) => $req->method() === 'GET' && str_contains($req->url(), '/partner_campaigns/CP1/products'));
    });

    it('omite page_token na primeira pagina', function () {
        ttClFakeOk();

        MarketPlaces::Tiktok()->affiliateSeller(ttClIntegration())->searchPartnerCampaigns();

        Http::assertSent(fn ($req) => ! str_contains($req->url(), 'page_token'));
    });
});
