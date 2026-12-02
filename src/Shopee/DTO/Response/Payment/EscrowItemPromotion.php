<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Shopee\DTO\Response\Payment;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;
use SistemAtc\Marketplaces\Shopee\Support\Uint64;

/** Promoção aplicada no item do escrow (`items[].promotion_list[]`). */
final class EscrowItemPromotion implements DTOInterface
{
    use AutoHydrate {
        fromArray as private autoHydrate;
    }
    use CastToArray;

    public function __construct(
        // uint64 na Shopee: int quando cabe, string exata quando passa de
        // PHP_INT_MAX (ver Support\Uint64).
        public readonly int|string|null $promotionId = null,
        public readonly ?string $promotionType = null,
        public readonly ?float $promotionalDiscount = null,
        public readonly ?string $ruleDisplayName = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): static
    {
        return self::autoHydrate(Uint64::normalizeKeys($data, ['promotion_id']));
    }
}
