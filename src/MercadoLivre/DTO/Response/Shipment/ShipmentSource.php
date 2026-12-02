<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\MercadoLivre\DTO\Response\Shipment;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Bloco `source` do envio no formato novo: de onde a venda veio.
 * Substitui `site_id`, `market_place`, `customer_id` e `application_id` da raiz.
 */
final class ShipmentSource implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?string $siteId = null,
        public readonly ?string $marketPlace = null,
        public readonly mixed $customerId = null,
        public readonly mixed $applicationId = null,
    ) {}
}
