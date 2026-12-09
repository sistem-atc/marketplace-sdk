<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Magalu\DTO\Response\Order;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Rastreamento (`shipping.tracking` / `tracking`), nó introduzido em dez/2025.
 * Os campos legados fora do nó (`tracking_url`, `tracking_code`) tiveram 6
 * meses de convivência — consuma `code`/`url` daqui.
 */
final class Tracking implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?string $code = null,
        public readonly ?string $url = null,
    ) {}
}
