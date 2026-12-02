<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Tiktok\DTO\Response\Fulfillment;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Um volume fisico do pacote (`data.shipping_info[]` do Get Package Detail) —
 * existe por causa do envio FRACIONADO de item volumoso (3PL, ate' 5 rastreios
 * num pacote so'). Cada volume tem rastreio e transportadora proprios.
 *
 * `splitSellerNode` e' a NOTA que o vendedor digitou no despacho ("Cabeceira",
 * "Estrado"). O nome do campo na API e' esse mesmo (`split_seller_node`), nao
 * "note". A nota aparece pro COMPRADOR.
 */
final class PackageShippingInfo implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?string $trackingNumber = null,
        public readonly ?string $shippingProviderId = null,
        public readonly ?string $shippingProviderName = null,
        public readonly ?string $splitSellerNode = null,
    ) {}
}
