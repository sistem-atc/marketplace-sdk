<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Tiktok\DTO\Response\Product;

use SistemAtc\Marketplaces\Common\Attributes\ArrayOf;
use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Medidas estruturadas de um atributo (`product_attributes[].metric_standard_info`).
 *
 * `id` e' o template de medida da categoria (vem do Get Attributes); cada item
 * de `metricValueModuleInfos` e' uma linha preenchida pelo vendedor. O mesmo
 * formato vai no payload de create/edit/partial edit.
 *
 * @property list<MetricValueModuleInfo>|null $metricValueModuleInfos
 */
final class MetricStandardInfo implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?string $id = null,
        #[ArrayOf(MetricValueModuleInfo::class)]
        public readonly ?array $metricValueModuleInfos = null,
    ) {}
}
