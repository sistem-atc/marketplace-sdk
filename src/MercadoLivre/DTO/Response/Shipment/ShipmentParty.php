<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\MercadoLivre\DTO\Response\Shipment;

use SistemAtc\Marketplaces\Common\Traits\AutoHydrate;
use SistemAtc\Marketplaces\Common\Traits\CastToArray;
use SistemAtc\Marketplaces\Contracts\DTOInterface;

/**
 * Ponta do envio no formato novo — serve pra `origin` (vendedor) E
 * `destination` (comprador); os campos de uma ponta vêm nulos na outra.
 *
 * No formato antigo isso era `sender_address`/`receiver_address`, com o nome e
 * o telefone do recebedor DENTRO do endereço. Aqui eles sobem pro nível da
 * ponta (`receiver_name`, `receiver_phone`) e o endereço vai pra
 * `shipping_address`. `receiver_phone` só vem em ME1.
 *
 * O endereço do comprador fica ofuscado até o pagamento ser confirmado.
 * `node.node_id` (origem) = depósito do estoque multi-origem.
 */
final class ShipmentParty implements DTOInterface
{
    use AutoHydrate;
    use CastToArray;

    public function __construct(
        public readonly ?string $type = null,
        public readonly ?int $senderId = null,
        public readonly ?int $receiverId = null,
        public readonly ?string $receiverName = null,
        public readonly ?string $receiverPhone = null,
        public readonly mixed $comments = null,
        public readonly ?ShipmentAddress $shippingAddress = null,
        public readonly mixed $node = null,
        public readonly mixed $snapshot = null,
    ) {}
}
