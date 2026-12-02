<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\Shopee\DTO\Response\Order\FbsRequestListResponseDTO;
use SistemAtc\Marketplaces\Shopee\DTO\Response\Order\InvoiceData;
use SistemAtc\Marketplaces\Shopee\DTO\Response\Order\OrderResponseDTO;
use SistemAtc\Marketplaces\Shopee\DTO\Response\Payment\EscrowDetailResponseDTO;
use SistemAtc\Marketplaces\Shopee\DTO\Response\Product\Model;
use SistemAtc\Marketplaces\Shopee\Endpoints\Ams\AmsMethods;
use SistemAtc\Marketplaces\Shopee\Endpoints\Logistics\LogisticsMethods;
use SistemAtc\Marketplaces\Shopee\Endpoints\Order\OrderMethods;
use SistemAtc\Marketplaces\Shopee\Endpoints\Payment\PaymentMethods;
use SistemAtc\Marketplaces\Shopee\Endpoints\Product\ProductMethods;
use SistemAtc\Marketplaces\Shopee\Endpoints\Return\ReturnMethods;
use SistemAtc\Marketplaces\Shopee\Exceptions\ShopeeRequestException;
use SistemAtc\Marketplaces\Shopee\Support\HttpClientFactory;
use SistemAtc\Marketplaces\Shopee\Support\Uint64;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;

/**
 * Mudancas da Open Platform anunciadas entre jul e dez/2026 (foco BR).
 * Cada bloco cita o ID do anuncio em open.shopee.com/announcements/{ID}.
 */
function apiChanges2026Integration(): FakeIntegration
{
    return new FakeIntegration(
        accessToken: 'shopee-token',
        refreshToken: 'rt',
        settings: ['partner_id' => 2030136, 'partner_key' => 'fake-key', 'shop_id' => 999999],
        active: true,
        expired: false,
    );
}

/**
 * @template T of object
 *
 * @param  class-string<T>  $class
 * @return T
 */
function apiChanges2026Client(string $class): object
{
    $integration = apiChanges2026Integration();

    return new $class(HttpClientFactory::make($integration), $integration);
}

/** uint64 maximo — nao cabe em int do PHP. */
const API_CHANGES_2026_UINT64_MAX = '18446744073709551615';

beforeEach(function () {
    config(['marketplaces.shopee.base_url' => 'https://partner.shopeemobile.com']);
    Http::preventStrayRequests();
});

describe('get_order_detail (1446, 1455, 1521, 1603)', function () {
    it('hidrata invoice_data.status/pending_reason, affiliate_sample_type, elegibilidade de cancelamento e qtds por linha', function () {
        $dto = OrderResponseDTO::fromArray([
            'order_sn' => '2612010ABC',
            'shipping_carrier' => 'Logística do vendedor',
            'can_full_cancel_order' => true,
            'can_partial_cancel_order' => true,
            'buyer_preference_for_partial_cancellation' => 0,
            'affiliate_sample_type' => 1,
            'invoice_data' => [
                'access_key' => str_repeat('3', 44),
                'status' => 'pending',
                'pending_reason' => 'Rejeicao 539: Duplicidade de NF-e',
            ],
            'item_list' => [[
                'item_id' => 1,
                'model_id' => 2,
                'model_quantity_purchased' => 3,
                'active_qty' => 2,
                'cancel_requested_qty' => 0,
                'cancelled_qty' => 1,
                'return_requested_qty' => 0,
                'returned_qty' => 0,
            ]],
            'package_list' => [[
                'package_number' => 'PKG1',
                'shipping_carrier' => 'Logística do vendedor - 3994',
            ]],
        ]);

        expect($dto->invoiceData->status)->toBe('pending')
            ->and($dto->invoiceData->pendingReason)->toContain('539')
            ->and($dto->invoiceData->isPending())->toBeTrue()
            ->and($dto->affiliateSampleType)->toBe(1)
            ->and($dto->canFullCancelOrder)->toBeTrue()
            ->and($dto->canPartialCancelOrder)->toBeTrue()
            ->and($dto->buyerPreferenceForPartialCancellation)->toBe(0)
            ->and($dto->itemList[0]->activeQty)->toBe(2)
            ->and($dto->itemList[0]->cancelledQty)->toBe(1)
            // Raiz sem service_code; o do pacote continua completo (1446).
            ->and($dto->shippingCarrier)->toBe('Logística do vendedor')
            ->and($dto->packageList[0]->shippingCarrier)->toBe('Logística do vendedor - 3994');
    });

    it('roundtrip lossless com os campos novos (o ERP grava o toArray() como raw)', function () {
        $payload = [
            'order_sn' => 'X1',
            'affiliate_sample_type' => 1,
            'invoice_data' => ['number' => '10', 'status' => 'valid', 'pending_reason' => ''],
        ];

        expect(OrderResponseDTO::fromArray($payload)->toArray())->toEqual($payload);
    });

    it('InvoiceData::isPending so com status pending', function () {
        expect(InvoiceData::fromArray(['status' => 'valid'])->isPending())->toBeFalse()
            ->and(InvoiceData::fromArray([])->isPending())->toBeFalse()
            ->and(InvoiceData::fromArray(['status' => 'PENDING'])->isPending())->toBeTrue();
    });

    it('o default de response_optional_fields continua pedindo package_list e invoice_data', function () {
        Http::fake(['*/api/v2/order/get_order_detail*' => Http::response(['error' => '', 'response' => ['order_list' => []]])]);

        apiChanges2026Client(OrderMethods::class)->getOrderDetail(['X1']);

        Http::assertSent(function (Request $req) {
            parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $q);
            $fields = explode(',', $q['response_optional_fields'] ?? '');

            return in_array('package_list', $fields, true) && in_array('invoice_data', $fields, true);
        });
    });
});

describe('get_package_detail (1521, 1603)', function () {
    it('repassa invoice_pending e os campos de cancelamento parcial', function () {
        Http::fake(['*/api/v2/order/get_package_detail*' => Http::response(['error' => '', 'response' => ['package_list' => [[
            'package_number' => 'PKG1',
            'invoice_pending' => ['status' => 'pending', 'pending_reason' => 'SEFAZ'],
            'can_full_cancel_order' => true,
            'can_partial_cancel_order' => false,
            'buyer_preference_for_partial_cancellation' => 1,
        ]]]])]);

        $out = apiChanges2026Client(OrderMethods::class)->getPackageDetail(['PKG1']);
        $pkg = $out['response']['package_list'][0];

        expect($pkg['invoice_pending']['status'])->toBe('pending')
            ->and($pkg['can_partial_cancel_order'])->toBeFalse()
            ->and($pkg['buyer_preference_for_partial_cancellation'])->toBe(1);
    });
});

describe('cancelamento parcial (1603)', function () {
    it('getEstimateCancelValue POST com order_sn + partial_cancel_item_list e devolve cancel_value_price', function () {
        Http::fake(['*/api/v2/order/get_estimate_cancel_value*' => Http::response(['error' => '', 'response' => ['cancel_value_price' => '59.90']])]);

        $items = [['item_id' => 1, 'model_id' => 2, 'order_item_id' => 1, 'promotion_group_id' => 0, 'model_quantity' => 1]];
        $out = apiChanges2026Client(OrderMethods::class)->getEstimateCancelValue('ORD1', $items);

        expect($out['response']['cancel_value_price'])->toBe('59.90');
        Http::assertSent(fn (Request $req) => $req->method() === 'POST'
            && str_contains($req->url(), '/api/v2/order/get_estimate_cancel_value')
            && $req->data() === ['order_sn' => 'ORD1', 'partial_cancel_item_list' => $items]);
    });
});

describe('ship_order bloqueado por NF pendente (1521)', function () {
    it('shipOrder vira ShopeeRequestException com isPendingInvoice()', function () {
        Http::fake(['*/api/v2/logistics/ship_order*' => Http::response([
            'error' => 'error_pending_invoice',
            'message' => 'Pending shipment: Please upload the invoice or verify the details of the document already submitted, which is currently flagged as invalid by SEFAZ.',
            'request_id' => 'r1',
        ])]);

        try {
            apiChanges2026Client(LogisticsMethods::class)->shipOrder('ORD1', 'PKG1');
            $this->fail('deveria lancar');
        } catch (ShopeeRequestException $e) {
            expect($e->isPendingInvoice())->toBeTrue()
                ->and($e->shopeeError())->toBe('error_pending_invoice');
        }
    });

    it('reconhece tambem o codigo da doc (logistics.lack_of_invoice_data) e nao confunde outros erros', function () {
        expect(ShopeeRequestException::isPendingInvoiceError('logistics.lack_of_invoice_data'))->toBeTrue()
            ->and(ShopeeRequestException::isPendingInvoiceError('error_pending_invoice'))->toBeTrue()
            ->and(ShopeeRequestException::isPendingInvoiceError('logistics.ship_order_not_ready_to_ship'))->toBeFalse()
            ->and(ShopeeRequestException::isPendingInvoiceError(null))->toBeFalse();
    });

    it('batchShipOrder devolve o fail_error por linha sem excecao', function () {
        Http::fake(['*/api/v2/logistics/batch_ship_order*' => Http::response(['error' => '', 'response' => ['result_list' => [
            ['order_sn' => 'A', 'package_number' => 'P1', 'fail_error' => 'error_pending_invoice', 'fail_message' => 'Pending shipment'],
            ['order_sn' => 'B', 'package_number' => 'P2', 'fail_error' => '', 'fail_message' => ''],
        ]]])]);

        $out = apiChanges2026Client(LogisticsMethods::class)->batchShipOrder([['order_sn' => 'A'], ['order_sn' => 'B']], dropoff: []);
        $rows = $out['response']['result_list'];

        expect(ShopeeRequestException::isPendingInvoiceError($rows[0]['fail_error']))->toBeTrue()
            ->and(ShopeeRequestException::isPendingInvoiceError($rows[1]['fail_error']))->toBeFalse();
    });
});

describe('documento de envio por job (1587)', function () {
    it('createShippingDocumentJob aceita booking_sn e o tipo de etiqueta comum', function () {
        Http::fake(['*/api/v2/logistics/create_shipping_document_job*' => Http::response(['error' => '', 'response' => [
            'job_id' => 'J9', 'success_id_list' => ['BK1'], 'fail_list' => [],
        ]])]);

        $out = apiChanges2026Client(LogisticsMethods::class)->createShippingDocumentJob('THERMAL_AIR_WAYBILL', bookingSnList: ['BK1']);

        expect($out['response']['job_id'])->toBe('J9');
        Http::assertSent(fn (Request $req) => $req->data() === ['shipping_document_type' => 'THERMAL_AIR_WAYBILL', 'booking_sn' => ['BK1']]);
    });

    it('fluxo completo create -> status READY -> download por package_number', function () {
        Http::fake([
            '*/api/v2/logistics/create_shipping_document_job*' => Http::response(['error' => '', 'response' => ['job_id' => 'J1', 'success_id_list' => ['PKG1'], 'fail_list' => []]]),
            '*/api/v2/logistics/get_shipping_document_job_status*' => Http::response(['error' => '', 'response' => ['job_id' => 'J1', 'job_name' => 'awb.pdf', 'job_status' => 'READY']]),
            '*/api/v2/logistics/download_shipping_document_job*' => Http::response('%PDF-1.7 etiqueta', 200, ['Content-Type' => 'application/pdf']),
        ]);
        $c = apiChanges2026Client(LogisticsMethods::class);

        $job = $c->createShippingDocumentJob('THERMAL_AIR_WAYBILL', ['PKG1']);
        $status = $c->getShippingDocumentJobStatus($job['response']['job_id']);
        $pdf = $c->downloadShippingDocumentJob($job['response']['job_id']);

        expect($status['response']['job_status'])->toBe('READY')
            ->and($pdf)->toStartWith('%PDF');
    });

    it('download antes do READY vira excecao (logistics.download_later)', function () {
        Http::fake(['*/api/v2/logistics/download_shipping_document_job*' => Http::response(['error' => 'logistics.download_later', 'message' => 'Processing, please download later.'], 200, ['Content-Type' => 'application/json'])]);

        expect(fn () => apiChanges2026Client(LogisticsMethods::class)->downloadShippingDocumentJob('J1'))
            ->toThrow(ShopeeRequestException::class);
    });

    it('os 3 metodos do fluxo antigo estao marcados @deprecated apontando os novos', function () {
        foreach ([
            'createShippingDocument' => 'createShippingDocumentJob',
            'getShippingDocumentResult' => 'getShippingDocumentJobStatus',
            'downloadShippingDocument' => 'downloadShippingDocumentJob',
        ] as $old => $new) {
            $doc = (string) (new ReflectionMethod(LogisticsMethods::class, $old))->getDocComment();
            expect($doc)->toContain('@deprecated')->toContain($new);
        }
    });
});

describe('NF-e FBS BR (1625, 1629 — vigente 30/11/2026)', function () {
    it('generateFbsInvoices manda batch_download.cnpj formatado, document_status 3 e document_type novo', function () {
        Http::fake(['*/api/v2/order/generate_fbs_invoices*' => Http::response(['result_list' => [['request_id' => 77]]])]);

        apiChanges2026Client(OrderMethods::class)->generateFbsInvoices(
            start: 20261130,
            end: 20261130,
            documentType: 9,
            fileType: 1,
            documentStatus: 3,
            cnpj: '12345678000195',
        );

        Http::assertSent(fn (Request $req) => $req->data() === ['batch_download' => [
            'start' => 20261130,
            'end' => 20261130,
            'document_type' => 9,
            'file_type' => 1,
            'document_status' => 3,
            'cnpj' => '12.345.678/0001-95',
        ]]);
    });

    it('sem cnpj a chamada sai como antes (retrocompat da assinatura)', function () {
        Http::fake(['*/api/v2/order/generate_fbs_invoices*' => Http::response(['result_list' => []])]);

        apiChanges2026Client(OrderMethods::class)->generateFbsInvoices(20261130, 20261130);

        Http::assertSent(fn (Request $req) => ! array_key_exists('cnpj', $req->data()['batch_download']));
    });

    it('formatCnpj aceita digitos ou mascara e devolve o formato da Shopee', function () {
        expect(OrderMethods::formatCnpj('12345678000195'))->toBe('12.345.678/0001-95')
            ->and(OrderMethods::formatCnpj('12.345.678/0001-95'))->toBe('12.345.678/0001-95')
            ->and(OrderMethods::formatCnpj(' 12.345.678/0001-95 '))->toBe('12.345.678/0001-95')
            // Formato invalido vai como veio: a Shopee responde o erro.
            ->and(OrderMethods::formatCnpj('123'))->toBe('123');
    });

    it('get_fbs_invoices_result: file_name no padrao {CNPJ}FULLInvoiceXML{index}.zip e fail_error do generate', function () {
        $dto = FbsRequestListResponseDTO::fromArray(['result_list' => [
            ['request_id' => 1, 'status' => 'AVAILABLE', 'file_name' => '12345678000195FULLInvoiceXML1.zip'],
            ['request_id' => 2, 'fail_error' => 'error_param', 'fail_message' => 'cnpj is required'],
        ]]);

        expect($dto->resultList[0]->fileName)->toBe('12345678000195FULLInvoiceXML1.zip')
            ->and($dto->resultList[1]->failError)->toBe('error_param')
            ->and($dto->resultList[1]->failMessage)->toBe('cnpj is required');
    });
});

describe('escrow (1450, 1511, 1575)', function () {
    it('hidrata pay_per_sale, voucher_from_external_party e ads_voucher_discount', function () {
        $dto = EscrowDetailResponseDTO::fromArray([
            'order_sn' => 'X1',
            'buyer_payment_info' => ['ads_voucher_discount' => 5.5],
            'order_income' => [
                'escrow_amount' => 80.0,
                'pay_per_sale' => 3.21,
                'voucher_from_external_party' => 0,
            ],
        ]);

        expect($dto->orderIncome->payPerSale)->toBe(3.21)
            ->and($dto->orderIncome->voucherFromExternalParty)->toBe(0.0)
            ->and($dto->buyerPaymentInfo->adsVoucherDiscount)->toBe(5.5)
            // O ERP itera o toArray() do order_income pra achar taxa nova.
            ->and($dto->orderIncome->toArray())->toHaveKey('pay_per_sale');
    });

    it('activity_id/promotion_id uint64 acima de PHP_INT_MAX chegam como string exata pela API', function () {
        $big = API_CHANGES_2026_UINT64_MAX;
        Http::fake(['*/api/v2/payment/get_escrow_detail*' => Http::response(
            '{"error":"","response":{"order_sn":"X1","order_income":{"items":[{"item_id":1,"activity_id":'.$big.',"promotion_list":[{"promotion_id":'.$big.',"promotion_type":"bundle_deal"},{"promotion_id":123,"promotion_type":"discount"}]}]}}}',
            200,
            ['Content-Type' => 'application/json'],
        )]);

        $dto = apiChanges2026Client(PaymentMethods::class)->getEscrowDetail('X1');
        $item = $dto->orderIncome->items[0];

        expect($item->activityId)->toBe($big)
            ->and($item->promotionList[0]->promotionId)->toBe($big)
            // Valor que cabe continua int (retrocompativel).
            ->and($item->promotionList[1]->promotionId)->toBe(123);
    });

    it('getEscrowDetailBatch (array cru) tambem preserva o uint64', function () {
        $big = API_CHANGES_2026_UINT64_MAX;
        Http::fake(['*/api/v2/payment/get_escrow_detail_batch*' => Http::response(
            '{"error":"","response":[{"escrow_detail":{"order_sn":"X1","order_income":{"pay_per_sale":1.5,"items":[{"activity_id":'.$big.'}]}}}]}',
            200,
            ['Content-Type' => 'application/json'],
        )]);

        $out = apiChanges2026Client(PaymentMethods::class)->getEscrowDetailBatch(['X1']);

        expect($out[0]['escrow_detail']['order_income']['items'][0]['activity_id'])->toBe($big)
            ->and($out[0]['escrow_detail']['order_income']['pay_per_sale'])->toBe(1.5);
    });
});

describe('Uint64', function () {
    it('normaliza: int fica int, string que cabe vira int, acima de PHP_INT_MAX fica string', function () {
        expect(Uint64::normalize(42))->toBe(42)
            ->and(Uint64::normalize('42'))->toBe(42)
            ->and(Uint64::normalize((string) PHP_INT_MAX))->toBe(PHP_INT_MAX)
            ->and(Uint64::normalize('9223372036854775808'))->toBe('9223372036854775808')
            ->and(Uint64::normalize(API_CHANGES_2026_UINT64_MAX))->toBe(API_CHANGES_2026_UINT64_MAX)
            ->and(Uint64::normalize(null))->toBeNull()
            ->and(Uint64::normalize(''))->toBeNull()
            ->and(Uint64::normalize('0'))->toBe(0);
    });

    it('promotion_id do get_model_list hidrata como string quando estoura e o roundtrip preserva', function () {
        $payload = ['model_id' => 1, 'promotion_id' => API_CHANGES_2026_UINT64_MAX];
        $model = Model::fromArray($payload);

        expect($model->promotionId)->toBe(API_CHANGES_2026_UINT64_MAX)
            ->and($model->toArray())->toEqual($payload);
    });
});

describe('produto (1511, 1528, 1572)', function () {
    it('Model traz ssp_id/cssp_id do vinculo com Produto Padrao Shopee', function () {
        $m = Model::fromArray(['model_id' => 1, 'ssp_id' => 555, 'cssp_id' => 666]);

        expect($m->sspId)->toBe(555)->and($m->csspId)->toBe(666);
    });

    it('getItemPromotion preserva promotion_id uint64 como string', function () {
        $big = API_CHANGES_2026_UINT64_MAX;
        Http::fake(['*/api/v2/product/get_item_promotion*' => Http::response(
            '{"error":"","response":{"success_list":[{"item_id":1,"promotion":[{"promotion_id":'.$big.',"promotion_type":"Discount Promotions"}]}]}}',
            200,
            ['Content-Type' => 'application/json'],
        )]);

        $out = apiChanges2026Client(ProductMethods::class)->getItemPromotion([1]);

        expect($out['success_list'][0]['promotion'][0]['promotion_id'])->toBe($big);
    });

    it('searchSspList POST por titulo ou imagem', function () {
        Http::fake(['*/api/v2/product/search_ssp_list*' => Http::response(['error' => '', 'response' => ['ssp_list' => [['ssp_id' => 10, 'title' => 'Whey 900g']]]])]);
        $c = apiChanges2026Client(ProductMethods::class);

        $out = $c->searchSspList('Whey');
        $c->searchSspList(imageIdList: ['img1']);

        expect($out['ssp_list'][0]['ssp_id'])->toBe(10);
        Http::assertSent(fn (Request $req) => $req->method() === 'POST' && $req->data() === ['title' => 'Whey']);
        Http::assertSent(fn (Request $req) => $req->data() === ['image_id_list' => ['img1']]);
    });

    it('getSspDetail GET manda so os ids informados', function () {
        Http::fake([
            '*/api/v2/product/get_ssp_detail*' => Http::response(['error' => '', 'response' => ['ssp_info' => ['ssp_id' => 10]]]),
            '*/api/v2/product/get_ssp_recommendation*' => Http::response(['error' => '', 'response' => ['auto_enroll_items' => [['item_id' => 1]]]]),
        ]);
        $c = apiChanges2026Client(ProductMethods::class);

        $detail = $c->getSspDetail(10);
        $rec = $c->getSspRecommendation();

        expect($detail['ssp_info']['ssp_id'])->toBe(10)
            ->and($rec['auto_enroll_items'][0]['item_id'])->toBe(1);
        Http::assertSent(fn (Request $req) => $req->method() === 'GET'
            && str_contains($req->url(), '/api/v2/product/get_ssp_detail')
            && str_contains($req->url(), 'ssp_id=10')
            && ! str_contains($req->url(), 'cssp_id='));
        Http::assertSent(fn (Request $req) => $req->method() === 'GET' && str_contains($req->url(), '/api/v2/product/get_ssp_recommendation'));
    });

    it('linkItemToSsp / unlinkItemFromSsp POST item_id + model_cssp_pairs', function () {
        Http::fake([
            '*/api/v2/product/link_item_to_ssp*' => Http::response(['error' => '', 'message' => '']),
            '*/api/v2/product/unlink_item_from_ssp*' => Http::response(['error' => '', 'message' => '']),
        ]);
        $c = apiChanges2026Client(ProductMethods::class);
        $pairs = [['model_id' => 2, 'cssp_id' => 3, 'ssp_id' => 4]];

        $c->linkItemToSsp(1, $pairs);
        $c->unlinkItemFromSsp(1, $pairs);

        foreach (['link_item_to_ssp', 'unlink_item_from_ssp'] as $path) {
            Http::assertSent(fn (Request $req) => str_contains($req->url(), "/api/v2/product/{$path}")
                && $req->method() === 'POST'
                && $req->data() === ['item_id' => 1, 'model_cssp_pairs' => $pairs]);
        }
    });

    it('addItem/updateItem documentam condition obrigatorio no BR', function () {
        foreach (['addItem', 'updateItem'] as $m) {
            expect((string) (new ReflectionMethod(ProductMethods::class, $m))->getDocComment())->toContain('condition');
        }
    });
});

describe('devolucoes e AMS (1455, 1528, 1556) — arrays crus repassam os campos novos', function () {
    it('getReturnDetail traz partial/adjusted/shipping_fee_responsibility e activity_id uint64', function () {
        $big = API_CHANGES_2026_UINT64_MAX;
        Http::fake(['*/api/v2/returns/get_return_detail*' => Http::response(
            '{"error":"","response":{"return_sn":"R1","is_partial_quantity_return":true,"is_refund_amount_adjusted":false,"shipping_fee_responsibility":"Seller","shipping_fee_responsibility_reason":"R01","activity":[{"activity_id":'.$big.'}]}}',
            200,
            ['Content-Type' => 'application/json'],
        )]);

        $out = apiChanges2026Client(ReturnMethods::class)->getReturnDetail('R1');

        expect($out['response']['is_partial_quantity_return'])->toBeTrue()
            ->and($out['response']['shipping_fee_responsibility'])->toBe('Seller')
            ->and($out['response']['shipping_fee_responsibility_reason'])->toBe('R01')
            ->and($out['response']['activity'][0]['activity_id'])->toBe($big);
    });

    it('getConversionReport repassa seller_service_fee_rate/seller_service_fee', function () {
        Http::fake(['*/api/v2/ams/get_conversion_report*' => Http::response(['error' => '', 'response' => ['list' => [[
            'items' => [['item_id' => 1, 'seller_service_fee_rate' => '0.1', 'seller_service_fee' => '0.55']],
        ]]]])]);

        $out = apiChanges2026Client(AmsMethods::class)->getConversionReport();

        expect($out['list'][0]['items'][0]['seller_service_fee'])->toBe('0.55');
    });
});
