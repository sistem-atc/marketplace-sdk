<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\MercadoLivre\DTO\Response\Shipment\ShipmentOrderRef;
use SistemAtc\Marketplaces\MercadoLivre\DTO\Response\Shipment\ShipmentResponseDTO;
use SistemAtc\Marketplaces\MercadoLivre\Endpoints\Shipment\ShipmentMethods;
use SistemAtc\Marketplaces\MercadoLivre\Endpoints\UserProduct\UserProductMethods;
use SistemAtc\Marketplaces\MercadoLivre\Support\HttpClientFactory;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;

function shipmentNewFormatIntegration(): FakeIntegration
{
    return new FakeIntegration(
        accessToken: 'ml-bearer',
        refreshToken: 'rt',
        settings: ['client_id' => 'cli', 'client_secret' => 'sec'],
        active: true,
        expired: false,
    );
}

function shipmentNewFormatMethods(): ShipmentMethods
{
    $integration = shipmentNewFormatIntegration();

    return new ShipmentMethods(HttpClientFactory::make($integration), $integration);
}

/** Envio real (formato novo) com os dados pessoais trocados por fictícios. */
function shipmentNewFormatFixture(): array
{
    return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/MercadoLivre/shipment_new_format.json'), true);
}

/** Recorte do formato ANTIGO (sem x-format-new), como está no raw gravado até dez/2026. */
function shipmentLegacyFixture(): array
{
    return [
        'id' => 46000000002,
        'order_id' => 2000000000000001,
        'mode' => 'me2',
        'logistic_type' => 'fulfillment',
        'site_id' => 'MLB',
        'status' => 'shipped',
        'substatus' => 'out_for_delivery',
        'tracking_number' => 'BR123',
        'sender_id' => 111,
        'receiver_id' => 222,
        'status_history' => ['date_shipped' => '2026-11-30T10:00:00.000-04:00'],
        'shipping_option' => ['id' => 9, 'name' => 'Expresso', 'cost' => 12.5],
        'receiver_address' => [
            'id' => 1, 'receiver_name' => 'Comprador Antigo', 'receiver_phone' => '11988887777',
            'zip_code' => '01001000', 'street_name' => 'Rua Velha', 'street_number' => '1',
            'city' => ['id' => 'X', 'name' => 'São Paulo'], 'state' => ['id' => 'BR-SP', 'name' => 'São Paulo'],
        ],
    ];
}

beforeEach(function () {
    config([
        'marketplaces.mercadolivre.api_base' => 'https://api.mercadolibre.com',
        'mercadolivre.api_base' => 'https://api.mercadolibre.com',
        'mercadolivre.access_token_ttl_seconds' => 21600,
        'mercadolivre.default_site_id' => 'MLB',
    ]);
    Http::preventStrayRequests();
});

describe('GET /shipments/{id} no formato novo (x-format-new)', function () {
    it('getShipment manda x-format-new e hidrata logistic/origin/destination/lead_time', function () {
        Http::fake(['api.mercadolibre.com/shipments/46000000001' => Http::response(shipmentNewFormatFixture())]);

        $s = shipmentNewFormatMethods()->getShipment(46000000001);

        Http::assertSent(fn ($req) => $req->method() === 'GET'
            && $req->url() === 'https://api.mercadolibre.com/shipments/46000000001'
            && $req->hasHeader('x-format-new', 'true'));

        expect($s)->toBeInstanceOf(ShipmentResponseDTO::class)
            ->and($s->isNewFormat())->toBeTrue()
            ->and($s->status)->toBe('not_delivered')
            ->and($s->substatus)->toBe('delayed')
            ->and($s->logistic->type)->toBe('cross_docking')
            ->and($s->resolvedLogisticType())->toBe('cross_docking')
            ->and($s->resolvedMode())->toBe('me2')
            ->and($s->resolvedSiteId())->toBe('MLB')
            ->and($s->resolvedSenderId())->toBe(111111111)
            ->and($s->resolvedReceiverId())->toBe(222222222)
            ->and($s->resolvedShippingMethodName())->toBe('Retirada Normal na agência')
            ->and($s->resolvedCost())->toBe(0.0)
            ->and($s->orderId)->toBeNull()
            // Campos que só existiam no formato antigo ficam nulos.
            ->and($s->logisticType)->toBeNull()
            ->and($s->receiverAddress)->toBeNull()
            ->and($s->statusHistory)->toBeNull();
    });

    it('resolvedReceiverAddress junta o endereço do destination com o nome e o telefone da ponta', function () {
        $s = ShipmentResponseDTO::fromArray(shipmentNewFormatFixture());

        $addr = $s->resolvedReceiverAddress();

        expect($addr->receiverName)->toBe('Comprador Teste')
            ->and($addr->receiverPhone)->toBe('11999990000')
            ->and($addr->zipCode)->toBe('01001000')
            ->and($addr->streetName)->toBe('Rua Exemplo')
            ->and($addr->city->name)->toBe('São Paulo')
            ->and($addr->state->id)->toBe('BR-SP')
            ->and($s->resolvedSenderAddress()->zipCode)->toBe('06700000')
            ->and($s->resolvedSenderAddress()->addressId)->toBe(1234567890);
    });

    it('toArray não perde nenhuma chave do JSON e a ida e volta é estável', function () {
        $fixture = shipmentNewFormatFixture();

        $dto = ShipmentResponseDTO::fromArray($fixture);
        $out = $dto->toArray();

        $paths = function (array $a, string $prefix = '') use (&$paths): array {
            $acc = [];
            foreach ($a as $k => $v) {
                if ($v === null) {
                    continue;
                }
                $acc[] = $prefix.$k;
                if (is_array($v) && ! array_is_list($v)) {
                    $acc = array_merge($acc, $paths($v, $prefix.$k.'.'));
                }
            }

            return $acc;
        };

        expect(array_diff($paths($fixture), $paths($out)))->toBe([])
            ->and(ShipmentResponseDTO::fromArray($out)->toArray())->toEqual($out);
    });

    it('getShipmentRaw devolve o JSON exatamente como veio', function () {
        Http::fake(['api.mercadolibre.com/shipments/46000000001' => Http::response(shipmentNewFormatFixture())]);

        expect(shipmentNewFormatMethods()->getShipmentRaw(46000000001))->toBe(shipmentNewFormatFixture());
        Http::assertSent(fn ($req) => $req->hasHeader('x-format-new', 'true'));
    });

    it('404 vira null em getShipment e getShipmentRaw', function () {
        Http::fake(['api.mercadolibre.com/shipments/*' => Http::response(['message' => 'Not found shipping with id'], 404)]);

        expect(shipmentNewFormatMethods()->getShipment(1))->toBeNull()
            ->and(shipmentNewFormatMethods()->getShipmentRaw(1))->toBeNull();
    });
});

describe('formato antigo continua legível (raw gravado antes da troca)', function () {
    it('resolved* caem nas chaves da raiz', function () {
        $s = ShipmentResponseDTO::fromArray(shipmentLegacyFixture());

        expect($s->isNewFormat())->toBeFalse()
            ->and($s->resolvedLogisticType())->toBe('fulfillment')
            ->and($s->resolvedMode())->toBe('me2')
            ->and($s->resolvedSiteId())->toBe('MLB')
            ->and($s->resolvedSenderId())->toBe(111)
            ->and($s->resolvedReceiverAddress()->receiverName)->toBe('Comprador Antigo')
            ->and($s->resolvedCost())->toBe(12.5)
            ->and($s->resolvedShippingMethodName())->toBe('Expresso')
            ->and($s->orderId)->toBe(2000000000000001);
    });
});

describe('history e orders', function () {
    it('history manda x-format-new SEM vazar o header pra próxima chamada', function () {
        Http::fake([
            'api.mercadolibre.com/shipments/5/history' => Http::response([
                ['status' => 'shipped', 'substatus' => null, 'date' => '2026-12-02T07:35:20.000-04:00'],
            ]),
            'api.mercadolibre.com/shipments/5/sla' => Http::response(['status' => 'on_time']),
        ]);

        $methods = shipmentNewFormatMethods();
        $events = $methods->history(5);
        $methods->sla(5);

        expect($events)->toHaveCount(1)
            ->and($events[0]->status)->toBe('shipped')
            ->and($events[0]->date)->toBe('2026-12-02T07:35:20.000-04:00');
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/history') && $req->hasHeader('x-format-new', 'true'));
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/sla') && ! $req->hasHeader('x-format-new'));
    });

    it('history aceita a resposta embrulhada em {history: [...]}', function () {
        Http::fake(['api.mercadolibre.com/shipments/5/history' => Http::response(['history' => [['status' => 'delivered']]])]);

        expect(shipmentNewFormatMethods()->history(5)[0]->status)->toBe('delivered');
    });

    it('orderRefs tipa o GET /shipments/{id}/orders com X-New-Domain', function () {
        Http::fake(['api.mercadolibre.com/shipments/7/orders' => Http::response([
            ['order_id' => '2000014428837134', 'pack_id' => 2000015428123455, 'item_id' => 'MLB1', 'variation_id' => null,
                'user_product_id' => 'MLBU1', 'seller_id' => 12345, 'buyer_id' => 999, 'requested_quantity' => 2],
        ])]);

        $refs = shipmentNewFormatMethods()->orderRefs(7);

        expect($refs[0])->toBeInstanceOf(ShipmentOrderRef::class)
            ->and($refs[0]->orderId)->toBe('2000014428837134')
            ->and($refs[0]->packId)->toBe('2000015428123455')
            ->and($refs[0]->buyerId)->toBe(999)
            ->and($refs[0]->requestedQuantity)->toBe(2);
        Http::assertSent(fn ($req) => $req->hasHeader('X-New-Domain', 'true'));
    });

    it('orderRefs com 204 (envio sem pedidos) devolve lista vazia', function () {
        Http::fake(['api.mercadolibre.com/shipments/7/orders' => Http::response(null, 204)]);

        expect(shipmentNewFormatMethods()->orderRefs(7))->toBe([]);
    });
});

describe('convivência de logísticas no User Product', function () {
    it('shippabilityServices pede legacy_attributes e activeLogisticTypes devolve a lista distinta', function () {
        Http::fake(['api.mercadolibre.com/customers/marketplace/sites/MLB/user-products/MLBU1/contracts/shippability/services*' => Http::response([
            'services' => [
                ['type' => 'distribution', 'legacy_attributes' => ['logistic_type' => 'cross_docking', 'mode' => 'me2']],
                ['type' => 'distribution', 'legacy_attributes' => ['logistic_type' => 'fulfillment', 'mode' => 'me2']],
                ['type' => 'distribution', 'legacy_attributes' => ['logistic_type' => 'fulfillment', 'mode' => 'me2']],
                ['type' => 'technology'],
            ],
        ])]);

        $integration = shipmentNewFormatIntegration();
        $methods = new UserProductMethods(HttpClientFactory::make($integration), $integration);

        expect($methods->activeLogisticTypes('MLB', 'MLBU1'))->toBe(['cross_docking', 'fulfillment']);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'legacy_attributes=true'));
    });
});
