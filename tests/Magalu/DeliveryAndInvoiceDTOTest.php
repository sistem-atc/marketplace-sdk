<?php

declare(strict_types=1);

use SistemAtc\Marketplaces\Magalu\DTO\Response\Delivery\Delivery;
use SistemAtc\Marketplaces\Magalu\DTO\Response\Invoice\DeliveryInvoice;
use SistemAtc\Marketplaces\Magalu\DTO\Response\Invoice\FulfillmentSignedUrl;

it('DeliveryInvoice: roundtrip lossless na shape real (key/status/issued_at) — omite nulls', function () {
    // shape confirmada em magalu_invoices_raw source=magalu-api: só 3 campos.
    $payload = ['key' => str_repeat('1', 44), 'status' => 'authorized', 'issued_at' => '2026-07-10T12:00:00-03:00'];
    $dto = DeliveryInvoice::fromArray($payload);

    expect($dto->key)->toBe($payload['key'])
        ->and($dto->status)->toBe('authorized')
        ->and($dto->accessKey)->toBeNull()
        // toArray omite os nulls → igual ao payload (INSERT-first lossless)
        ->and($dto->toArray())->toEqual($payload);
});

it('DeliveryInvoice: com xml inline preserva o corpo', function () {
    $dto = DeliveryInvoice::fromArray(['key' => 'K', 'xml' => '<nfeProc>...</nfeProc>', 'status' => 'ok']);

    expect($dto->xml)->toBe('<nfeProc>...</nfeProc>')
        ->and($dto->toArray())->toEqual(['key' => 'K', 'xml' => '<nfeProc>...</nfeProc>', 'status' => 'ok']);
});

it('FulfillmentSignedUrl tipa o signed_url', function () {
    expect(FulfillmentSignedUrl::fromArray(['signed_url' => 'https://storage.googleapis.com/x?sig=y'])->signedUrl)
        ->toBe('https://storage.googleapis.com/x?sig=y');
});

it('Delivery: orderId direto + fallback order aninhado (passthrough)', function () {
    $direct = Delivery::fromArray(['id' => 'D1', 'order_id' => 'O1', 'status' => 'shipped']);
    $nested = Delivery::fromArray(['id' => 'D2', 'order' => ['id' => 'O2', 'code' => 'C2']]);

    expect($direct->orderId)->toBe('O1')
        ->and($nested->orderId)->toBeNull()
        ->and($nested->order)->toBe(['id' => 'O2', 'code' => 'C2']);
});

it('FulfillmentSignedUrl tipa tambem o expires_on', function () {
    $dto = FulfillmentSignedUrl::fromArray(['signed_url' => 'https://x', 'expires_on' => '2026-12-09T10:17:07.000Z']);

    expect($dto->expiresOn)->toBe('2026-12-09T10:17:07.000Z');
});

it('Delivery: no tracking (dez/2025) com code/url, legado preservado', function () {
    $dto = Delivery::fromArray([
        'id' => 'D1',
        'tracking_url' => 'https://rastreio.magalog.com.br/?code_id=MLG1',
        'tracking' => ['code' => 'MLG1', 'url' => 'https://rastreio.magalog.com.br/?code_id=MLG1'],
    ]);

    expect($dto->tracking?->code)->toBe('MLG1')
        ->and($dto->tracking?->url)->toBe('https://rastreio.magalog.com.br/?code_id=MLG1')
        ->and($dto->trackingUrl)->toBe('https://rastreio.magalog.com.br/?code_id=MLG1');
});

it('Order Delivery: NCM/cClassTrib no item e DIR no shipping (nov/2026, BETA)', function () {
    $dto = \SistemAtc\Marketplaces\Magalu\DTO\Response\Order\Delivery::fromArray([
        'id' => 'D1',
        'shipping' => [
            'tracking' => ['code' => 'MLG9', 'url' => 'https://r/?code_id=MLG9'],
            'shipment_import_declaration' => [
                'external_id' => 'DIR-1',
                'shipment_id' => 'S-1',
                'status' => ['id' => 'error', 'error_code' => 'E1', 'description' => 'falhou'],
                'value' => ['currency' => 'BRL', 'normalizer' => 100, 'total' => 1234],
                'paid_at' => null,
            ],
        ],
        'items' => [['info' => ['sku' => 'SKU1', 'ncm' => '21069030', 'c_class_trib' => '000001'], 'quantity' => 1]],
    ]);

    $dir = $dto->shipping?->shipmentImportDeclaration;
    expect($dto->items[0]->info->ncm)->toBe('21069030')
        ->and($dto->items[0]->info->cClassTrib)->toBe('000001')
        ->and($dto->shipping?->tracking?->code)->toBe('MLG9')
        ->and($dir?->externalId)->toBe('DIR-1')
        ->and($dir?->status)->toBe(['id' => 'error', 'error_code' => 'E1', 'description' => 'falhou'])
        ->and($dir?->value['total'])->toBe(1234);
});

it('Order Delivery: sem DIR o campo fica null', function () {
    $dto = \SistemAtc\Marketplaces\Magalu\DTO\Response\Order\Delivery::fromArray(['id' => 'D1', 'shipping' => ['shipment_import_declaration' => null]]);

    expect($dto->shipping?->shipmentImportDeclaration)->toBeNull();
});
