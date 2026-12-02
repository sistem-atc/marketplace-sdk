<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Shopee\Endpoints\BusinessInsights;

use SistemAtc\Marketplaces\Common\Enums\HttpMethod;
use SistemAtc\Marketplaces\Shopee\Bases\BaseMethods;

/**
 * Modulo `/api/v2/business_insights` — metricas do Business Insights do
 * Seller Center. Hoje so' o painel de Buybox/Hot Listing (anuncio 1572,
 * vigente 24/09/2026, so' BR).
 */
class BusinessInsightsMethods extends BaseMethods
{
    /**
     * Metricas de Buybox (Hot Listing) da loja e dos produtos — inclui CTR,
     * conversao, impressoes, cliques, vendas e a variacao vs periodo anterior.
     *
     * POST /api/v2/business_insights/get_marketing_hot_listing
     *
     * period: real_time | yesterday | past7days | past30days | monthday |
     * week (valores do exemplo da doc). start/end em unix (segundos),
     * end >= start. product_id_list = item_ids (o SDK junta em CSV).
     *
     * ENVELOPE ATIPICO: a doc descreve `code` (0 = sucesso), `msg` e
     * `result[]` (um por order_type: placed | paid | confirmed, com
     * key_metrics, time_series e performance por produto), em vez do bloco
     * `response` padrao. Por isso o metodo devolve a resposta INTEIRA.
     *
     * @param  list<int|string>|null  $productIdList
     * @return array<string, mixed>
     */
    public function getMarketingHotListing(int $startTime, int $endTime, string $period, ?array $productIdList = null): array
    {
        $body = [
            'start_time' => $startTime,
            'end_time' => $endTime,
            'period' => $period,
        ];
        if ($productIdList !== null && $productIdList !== []) {
            $body['product_id_list'] = implode(',', array_map('strval', $productIdList));
        }

        return $this->makeRequest(HttpMethod::POST, '/api/v2/business_insights/get_marketing_hot_listing', [], $body);
    }
}
