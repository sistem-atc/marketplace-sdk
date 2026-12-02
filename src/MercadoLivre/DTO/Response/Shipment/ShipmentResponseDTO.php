<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\MercadoLivre\DTO\Response\Shipment;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;
use SistemAtc\Marketplaces\MercadoLivre\DTO\Shared\Common\NamedRef;

/**
 * RAIZ da resposta de GET /shipments/{id} (ShipmentMethods::getShipment).
 *
 * Ponto ÚNICO de parse do envio: tipa o que o app consome de verdade
 * (status/substatus, logística, tracking, endereço do comprador, prazos) e
 * mantém como array/mixed os blocos que o ML varia muito e ninguém lê.
 *
 * DOIS FORMATOS, mesmo DTO:
 *  - NOVO (`x-format-new: true`, obrigatório segundo a doc do ML e o que o
 *    SDK pede desde v2.21): `logistic{mode,type,direction}`, `origin`,
 *    `destination`, `source`, `lead_time`. NÃO traz `status_history`,
 *    `date_first_printed`, `base_cost`, `order_id`, `shipping_option`,
 *    `receiver_address` — as datas de cada transição vêm de
 *    ShipmentMethods::history().
 *  - ANTIGO (sem o header): `mode`/`logistic_type` na raiz,
 *    `receiver_address`, `shipping_option`, `status_history`, `order_id`.
 *    Continua sendo hidratado pra ler raw gravado antes da troca.
 *
 * Para ler sem se importar com o formato, use os `resolved*()`; as
 * propriedades soltas espelham a chave exata da resposta (e por isso o
 * `toArray()` devolve o que veio).
 *
 * `order_id` saiu do /shipments/{id} no desacoplamento de Shipping
 * (12/10/2026): envio → pedido é ShipmentMethods::orders().
 *
 * @property array<int|string, mixed> $tags
 * @property array<int|string, mixed> $comments
 * @property array<int|string, mixed> $itemsTypes
 * @property array<int|string, mixed> $shippingItems
 * @property array<int|string, mixed> $substatusHistory
 */
final class ShipmentResponseDTO implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    /**
     * @param  array<int|string, mixed>  $tags
     * @param  array<int|string, mixed>  $comments
     * @param  array<int|string, mixed>  $itemsTypes
     * @param  array<int|string, mixed>  $shippingItems
     * @param  array<int|string, mixed>  $substatusHistory
     */
    public function __construct(
        public readonly ?int $id = null,
        public readonly ?string $status = null,
        public readonly ?string $substatus = null,
        public readonly ?string $mode = null,
        public readonly ?string $type = null,
        public readonly ?string $logisticType = null,
        public readonly ?string $siteId = null,
        /** @deprecated Só no formato antigo; saiu da API em 12/10/2026. Use ShipmentMethods::orders(). */
        public readonly ?int $orderId = null,
        public readonly ?int $senderId = null,
        public readonly ?int $receiverId = null,
        public readonly ?int $customerId = null,
        public readonly ?int $serviceId = null,
        public readonly ?float $baseCost = null,
        public readonly ?float $orderCost = null,
        public readonly ?string $trackingNumber = null,
        public readonly ?string $trackingMethod = null,
        public readonly ?string $returnTrackingNumber = null,
        public readonly ?string $dateCreated = null,
        public readonly ?string $lastUpdated = null,
        public readonly ?string $dateFirstPrinted = null,
        // priority_class vem como objeto {id} (não escalar).
        public readonly ?NamedRef $priorityClass = null,
        public readonly ?bool $marketPlace = null,
        public readonly mixed $applicationId = null,
        public readonly mixed $createdBy = null,
        public readonly ?ShipmentAddress $receiverAddress = null,
        public readonly ?ShipmentAddress $senderAddress = null,
        public readonly ?ShipmentOption $shippingOption = null,
        public readonly ?ShipmentStatusHistory $statusHistory = null,
        public readonly mixed $costComponents = null,
        public readonly mixed $sibling = null,
        public readonly mixed $snapshotPacking = null,
        public readonly mixed $carrierInfo = null,
        public readonly mixed $returnDetails = null,
        public readonly mixed $quotation = null,
        public readonly array $tags = [],
        public readonly array $comments = [],
        public readonly array $itemsTypes = [],
        public readonly array $shippingItems = [],
        public readonly array $substatusHistory = [],
        // ── Formato novo (x-format-new) ──────────────────────────────────
        public readonly ?ShipmentLogistic $logistic = null,
        public readonly ?ShipmentParty $origin = null,
        public readonly ?ShipmentParty $destination = null,
        public readonly ?ShipmentSource $source = null,
        public readonly ?ShipmentLeadTime $leadTime = null,
        public readonly ?float $declaredValue = null,
        public readonly mixed $dimensions = null,
        /** @deprecated Descontinuado junto com order_id (12/10/2026); vem null na maioria dos envios. */
        public readonly ?string $externalReference = null,
        public readonly mixed $externalKey = null,
        public readonly ?int $thresholdCancellation = null,
        public readonly mixed $realTimeTracking = null,
    ) {}

    /** true quando a resposta veio no formato novo (`x-format-new`). */
    public function isNewFormat(): bool
    {
        return $this->logistic !== null || $this->origin !== null || $this->destination !== null;
    }

    /** me1 / me2 / custom / not_specified, em qualquer formato. */
    public function resolvedMode(): ?string
    {
        return $this->logistic?->mode ?? $this->mode;
    }

    /** fulfillment / cross_docking / xd_drop_off / drop_off / self_service…, em qualquer formato. */
    public function resolvedLogisticType(): ?string
    {
        return $this->logistic?->type ?? $this->logisticType;
    }

    public function resolvedSiteId(): ?string
    {
        return $this->source?->siteId ?? $this->siteId;
    }

    public function resolvedSenderId(): ?int
    {
        return $this->origin?->senderId ?? $this->senderId;
    }

    public function resolvedReceiverId(): ?int
    {
        return $this->destination?->receiverId ?? $this->receiverId;
    }

    /**
     * Endereço do comprador no shape antigo (`receiver_address`): no formato
     * novo junta `destination.shipping_address` com o `receiver_name`/
     * `receiver_phone` da ponta, pra quem lê `receiverName` no endereço.
     */
    public function resolvedReceiverAddress(): ?ShipmentAddress
    {
        if ($this->receiverAddress !== null) {
            return $this->receiverAddress;
        }

        return self::mergeParty($this->destination);
    }

    /** Endereço de origem (vendedor/depósito) em qualquer formato. */
    public function resolvedSenderAddress(): ?ShipmentAddress
    {
        return $this->senderAddress ?? self::mergeParty($this->origin);
    }

    /** Custo do frete pago pelo comprador (lead_time.cost ou shipping_option.cost). */
    public function resolvedCost(): ?float
    {
        return $this->leadTime?->cost ?? $this->shippingOption?->cost;
    }

    /** Nome do método de envio (ex.: "Normal", "Expresso"), em qualquer formato. */
    public function resolvedShippingMethodName(): ?string
    {
        return $this->leadTime?->shippingMethod?->name ?? $this->shippingOption?->name;
    }

    private static function mergeParty(?ShipmentParty $party): ?ShipmentAddress
    {
        if ($party?->shippingAddress === null) {
            return null;
        }

        return ShipmentAddress::fromArray(array_merge(
            $party->shippingAddress->toArray(),
            array_filter([
                'receiver_name' => $party->receiverName,
                'receiver_phone' => $party->receiverPhone,
            ], fn ($v) => $v !== null),
        ));
    }
}
