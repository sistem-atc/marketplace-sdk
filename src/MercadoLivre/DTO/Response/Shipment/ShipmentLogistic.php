<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\MercadoLivre\DTO\Response\Shipment;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Bloco `logistic` do envio no formato novo (`x-format-new: true`).
 *
 * Substitui o `mode` e o `logistic_type` que ficavam na raiz do formato
 * antigo: `mode` = me1/me2/custom/not_specified; `type` = fulfillment,
 * cross_docking, xd_drop_off, drop_off, self_service (Flex)…;
 * `direction` = forward (ida) ou return (devolução).
 */
final class ShipmentLogistic implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?string $mode = null,
        public readonly ?string $type = null,
        public readonly ?string $direction = null,
    ) {}
}
