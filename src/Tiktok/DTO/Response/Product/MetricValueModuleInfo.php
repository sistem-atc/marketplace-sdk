<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Tiktok\DTO\Response\Product;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Um valor medido (`metric_standard_info.metric_value_module_infos[]`).
 *
 * `value` e' STRING por contrato da API (ex.: "60" de 60% algodao) — nao
 * converter pra numero, o template e' que define o formato. `unitId` so' vem
 * quando o item tem unidade.
 */
final class MetricValueModuleInfo implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        /** Item de medida dentro do template. */
        public readonly ?string $id = null,
        public readonly ?string $value = null,
        public readonly ?string $unitId = null,
    ) {}
}
