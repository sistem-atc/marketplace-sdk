<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Tiktok\DTO\Response\AffiliateSeller;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Regra de amostra do convite dirigido.
 *
 * `isSampleApprovalExempt` NAO tem efeito quando `hasFreeSample=false`.
 *
 * `preferred_content_type` (legado) foi DEPRECADO pela API e nao e' mapeado:
 * a preferencia de conteudo agora e' `sampleFulfillmentContentType`.
 */
final class FreeSampleRule implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?bool $hasFreeSample = null,
        // dispensa o creator da aprovacao manual do seller
        public readonly ?bool $isSampleApprovalExempt = null,
        /**
         * NO_PREFERENCE | SHOPPABLE_LIVE. So' o DETALHE do convite devolve;
         * a busca nao traz (null la').
         */
        public readonly ?string $sampleFulfillmentContentType = null,
        /** Usa a configuracao de amostra do produto. Vem na busca e no detalhe. */
        public readonly ?bool $useProductSampleSetting = null,
    ) {}
}
