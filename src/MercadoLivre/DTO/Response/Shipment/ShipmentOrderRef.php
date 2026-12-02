<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\MercadoLivre\DTO\Response\Shipment;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Venda contida num envio (GET /shipments/{id}/orders, header `X-New-Domain`).
 *
 * É o caminho oficial envio → pedido desde o desacoplamento de Shipping
 * (12/10/2026), quando `order_id` saiu do /shipments/{id}. Um envio de
 * carrinho devolve 1 linha por item, cada uma com seu pedido.
 *
 * `order_id`/`pack_id` são STRING: o ML trata como dado imutável e os ids já
 * passam de 16 dígitos.
 */
final class ShipmentOrderRef implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?string $orderId = null,
        public readonly ?string $packId = null,
        public readonly ?string $itemId = null,
        public readonly ?int $variationId = null,
        public readonly ?string $userProductId = null,
        public readonly ?int $sellerId = null,
        public readonly ?int $buyerId = null,
        public readonly ?int $requestedQuantity = null,
    ) {}
}
