<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Shopee\DTO\Response\Order;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Dados da NFe do pedido (`invoice_data`) — o que o pipeline fiscal consome.
 *
 * `accessKey` é a chave de 44 dígitos da NFe (casa com
 * `invoice_xmls.prot_ch_nfe`).
 *
 * `status` (anuncio 1521, vigente 29/07/2026): `valid` = nota validada (ou
 * pedido não exige nota); `pending` = a Shopee ainda espera/valida a nota e
 * o envio NÃO pode ser programado — ship_order/batch_ship_order devolvem
 * `error_pending_invoice`. `pendingReason` é o motivo cru (ex.: rejeição da
 * SEFAZ) e só vem com status pending em pedido pronto pra envio.
 */
final class InvoiceData implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?string $number = null,
        public readonly ?string $seriesNumber = null,
        public readonly ?string $accessKey = null,
        public readonly ?int $issueDate = null,
        public readonly ?float $totalValue = null,
        public readonly ?float $productsTotalValue = null,
        public readonly ?string $taxCode = null,
        public readonly ?string $status = null,
        public readonly ?string $pendingReason = null,
    ) {}

    /** Nota pendente/invalida na Shopee — o envio fica bloqueado. */
    public function isPending(): bool
    {
        return $this->status !== null && strtolower($this->status) === 'pending';
    }
}
