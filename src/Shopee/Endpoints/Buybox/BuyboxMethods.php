<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Shopee\Endpoints\Buybox;

use SistemAtc\Marketplaces\Common\Enums\HttpMethod;
use SistemAtc\Marketplaces\Shopee\Bases\BaseMethods;

/**
 * Modulo `/api/v2/buybox` — Buybox, que no Seller Center BR se chama
 * "Hot Listing" (mesma funcionalidade). Anuncio 1572, vigente 24/09/2026,
 * so' BR por enquanto.
 *
 * A participacao e' por MODELO (variacao). Loja Mall/Oficial gerencia o
 * proprio status; nas demais quem decide e' a plataforma — o
 * updateBuyboxModelEnrollment() e' validado contra essas regras e pode ser
 * recusado. Nao ha' push de Buybox: o estado so' se sabe consultando.
 *
 * TODAS as chamadas sao POST com corpo JSON (inclusive as de leitura).
 * Os metodos devolvem o bloco `response` cru (array).
 */
class BuyboxMethods extends BaseMethods
{
    /**
     * Modelos da loja na Buybox, paginado por offset (limit 1..250):
     * response.model_list[]{model_id, is_model_mapped, is_eligible,
     * model_toggle_on_status, last_updated_time} + page_info{offset, limit,
     * total_count} + shop_id.
     *
     * @return array<string, mixed>
     */
    public function getBuyboxModelsByShopId(int $offset = 0, int $limit = 100): array
    {
        $response = $this->makeRequest(HttpMethod::POST, '/api/v2/buybox/get_buybox_models_by_shop_id', [], [
            'offset' => max(0, $offset),
            'limit' => max(1, min($limit, 250)),
        ]);

        return $response['response'] ?? [];
    }

    /**
     * Mesmos dados de getBuyboxModelsByShopId() pra uma lista de model_id.
     *
     * @param  list<int>  $modelIdList
     * @return array<string, mixed> response{model_list[]}
     */
    public function getBuyboxModelsByModelId(array $modelIdList): array
    {
        $response = $this->makeRequest(HttpMethod::POST, '/api/v2/buybox/get_buybox_models_by_model_id', [], [
            'model_id_list' => array_values(array_map('intval', $modelIdList)),
        ]);

        return $response['response'] ?? [];
    }

    /**
     * Desempenho da loja na Buybox: past_7_days_sold_count, total_sold_count,
     * sales, data_updated_time, shop_id. Mesmas definicoes do Business
     * Insights do Seller Center.
     *
     * @return array<string, mixed>
     */
    public function getBuyboxShopPerformance(): array
    {
        $response = $this->makeRequest(HttpMethod::POST, '/api/v2/buybox/get_buybox_shop_performance');

        return $response['response'] ?? [];
    }

    /**
     * Desempenho por modelo: response.performance_list[]{model_id,
     * past_7_days_sold_count} + data_updated_time.
     *
     * @param  list<int>  $modelIdList
     * @return array<string, mixed>
     */
    public function getBuyboxModelPerformance(array $modelIdList): array
    {
        $response = $this->makeRequest(HttpMethod::POST, '/api/v2/buybox/get_buybox_model_performance', [], [
            'model_id_list' => array_values(array_map('intval', $modelIdList)),
        ]);

        return $response['response'] ?? [];
    }

    /**
     * Liga (true) ou desliga (false) a participacao de UM modelo na Buybox.
     * Devolve response{model_id, model_toggle_on_status, last_updated_time, shop_id}.
     *
     * @return array<string, mixed>
     */
    public function updateBuyboxModelEnrollment(int $modelId, bool $modelToggleOnStatus): array
    {
        $response = $this->makeRequest(HttpMethod::POST, '/api/v2/buybox/update_buybox_model_enrollment', [], [
            'model_id' => $modelId,
            'model_toggle_on_status' => $modelToggleOnStatus,
        ]);

        return $response['response'] ?? [];
    }
}
