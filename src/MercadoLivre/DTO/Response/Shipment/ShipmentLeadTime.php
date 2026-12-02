<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\MercadoLivre\DTO\Response\Shipment;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;
use SistemAtc\Marketplaces\MercadoLivre\DTO\Shared\Common\NamedRef;

/**
 * Bloco `lead_time` do envio no formato novo — custo e prazos prometidos.
 * Substitui o `shipping_option` do formato antigo (`option_id` = antigo
 * `shipping_option.id`; `shipping_method.id` = antigo `shipping_method_id`).
 *
 * As datas vêm como objeto `{date}` (ou com mais chaves, em
 * `estimated_delivery_time`) e ficam cruas.
 */
final class ShipmentLeadTime implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?int $optionId = null,
        public readonly ?int $serviceId = null,
        public readonly ?float $cost = null,
        public readonly ?float $listCost = null,
        public readonly ?string $costType = null,
        public readonly ?string $currencyId = null,
        public readonly ?string $deliveryType = null,
        public readonly ?string $deliveryPromise = null,
        public readonly ?ShipmentMethodRef $shippingMethod = null,
        public readonly ?NamedRef $priorityClass = null,
        public readonly mixed $processingTime = null,
        public readonly mixed $buffering = null,
        public readonly mixed $pickupPromise = null,
        public readonly mixed $estimatedDeliveryTime = null,
        public readonly mixed $estimatedDeliveryFinal = null,
        public readonly mixed $estimatedDeliveryLimit = null,
        public readonly mixed $estimatedDeliveryExtended = null,
        public readonly mixed $estimatedScheduleLimit = null,
    ) {}
}
