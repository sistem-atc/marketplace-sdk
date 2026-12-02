<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\MercadoLivre\DTO\Response\Item;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Bloco `shipping` do anúncio — modalidade/frete grátis/logistic_type.
 *
 * `logistic_type` é UM valor só, mas desde a convivência de logísticas
 * (Full + Flex + Coleta no mesmo User Product, MLB) o anúncio pode operar em
 * várias ao mesmo tempo. A lista real das logísticas ativas está em
 * UserProductMethods::shippabilityServices()/activeLogisticTypes().
 *
 * @property array<int|string, mixed> $methods
 * @property array<int|string, mixed> $tags
 */
final class ItemShipping implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    /**
     * @param  array<int|string, mixed>  $methods
     * @param  array<int|string, mixed>  $tags
     */
    public function __construct(
        public readonly ?string $mode = null,
        public readonly ?bool $freeShipping = null,
        public readonly ?bool $localPickUp = null,
        public readonly ?bool $storePickUp = null,
        public readonly ?string $logisticType = null,
        public readonly mixed $dimensions = null,
        public readonly array $methods = [],
        public readonly array $tags = [],
    ) {}
}
