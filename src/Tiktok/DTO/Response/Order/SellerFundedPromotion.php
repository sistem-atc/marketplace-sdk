<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Tiktok\DTO\Response\Order;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Promocao bancada pelo VENDEDOR aplicada a um item do price_detail
 * (`line_items[].seller_funded_product_promotions[]` e
 * `line_items[].seller_funded_shipping_promotions[]`). Hoje so' pedido US.
 *
 * Serve pra conciliar desconto POR CAMPANHA. Os valores JA' estao descontados
 * de `skuSalePrice`/`shippingSalePrice`/`payment` — nao subtrair de novo.
 * Desconto bancado pela plataforma NAO entra aqui.
 *
 * `activityId` e' STRING (snowflake); `discountAmount` e' dinheiro em STRING.
 */
final class SellerFundedPromotion implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?string $activityId = null,
        public readonly ?string $discountAmount = null,
        /** COUPON | ACTIVITY */
        public readonly ?string $discountType = null,
    ) {}
}
