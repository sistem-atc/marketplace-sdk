<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\MercadoLivre\Endpoints\Inventory;

use SistemAtc\Marketplaces\Common\Enums\HttpMethod;
use SistemAtc\Marketplaces\MercadoLivre\Bases\BaseMethods;
use SistemAtc\Marketplaces\MercadoLivre\DTO\Response\Inventory\FulfillmentStockResponseDTO;

class InventoryMethods extends BaseMethods
{
    /**
     * Estoque de um item no Fulfillment (Full).
     *
     * GET /inventories/{inventory_id}/stock/fulfillment
     *
     * O inventory_id e' o codigo que identifica o item no Full — obtido em
     * /items (campo `inventory_id`, ou `variations[].inventory_id` quando ha
     * variacoes). Retorna:
     *   - inventory_id
     *   - total                 (available + not_available)
     *   - available_quantity    (disponivel pra venda)
     *   - not_available_quantity
     *   - not_available_detail[] {status, quantity} — transfer, damage, lost,
     *                            noFiscalCoverage, withdrawal, internal_process
     */
    public function fulfillmentStock(string $inventoryId): FulfillmentStockResponseDTO
    {
        return FulfillmentStockResponseDTO::fromArray(
            $this->makeRequest(HttpMethod::GET, "/inventories/{$inventoryId}/stock/fulfillment")
        );
    }

    /**
     * Planejamento de reposicao de um User Product no Full.
     *
     * GET /marketplace/fbm/user-products/{user_product_id}/replenishment?country=BR
     *
     * O user_product_id (MLBU...) vem de /items (`user_product_id`, ou
     * `variations[].user_product_id`). Retorna {identifiers, product, stock,
     * sales, recommendation, eligibility_benefits}. `stock.total_stock` soma o
     * disponivel, o aguardando chegada ("Entrada pendente" do painel) e o
     * reservado em transferencia — por isso difere do `total` de
     * fulfillmentStock(): a diferenca e' o que ainda nao chegou ao CD.
     *
     * Liberacao gradual: produtos ainda nao habilitados devolvem 400
     * "This User Product is not yet available for replenishment through the API".
     *
     * @return array<string, mixed>
     */
    public function fulfillmentReplenishment(string $userProductId, string $country = 'BR'): array
    {
        return $this->makeRequest(
            HttpMethod::GET,
            '/marketplace/fbm/user-products/'.rawurlencode($userProductId).'/replenishment',
            ['country' => strtoupper($country)]
        );
    }
}
