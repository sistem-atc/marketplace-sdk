<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Magalu\DTO\Response\Order;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * (BETA, nov/2026) Declaração de Importação de Remessa — DIR
 * (`deliveries[].shipping.shipment_import_declaration`), do Programa Remessa
 * Conforme 2.0. `status.id`: requested | created | awaiting_payment | paid |
 * cancelled | error (`error_code`/`description` só no error). `value` é
 * monetário normalizado `{currency, normalizer, total}`. Dados informativos.
 */
final class ShipmentImportDeclaration implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?string $externalId = null,
        public readonly ?string $shipmentId = null,
        public readonly ?array $status = null,
        public readonly ?array $value = null,
        public readonly ?string $requestedAt = null,
        public readonly ?string $generatedAt = null,
        public readonly ?string $paymentRequestedAt = null,
        public readonly ?string $paidAt = null,
        public readonly ?string $expiresAt = null,
        public readonly ?string $cancelledAt = null,
    ) {}
}
