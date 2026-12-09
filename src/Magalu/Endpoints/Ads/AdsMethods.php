<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Magalu\Endpoints\Ads;

use InvalidArgumentException;
use SistemAtc\Marketplaces\Common\Enums\HttpMethod;
use SistemAtc\Marketplaces\Magalu\Bases\BaseMethods;

/**
 * Magalu Ads — Sponsored Products (/seller/v1/ads, base api.magalu.com).
 *
 * Campanhas (criar SP, ler, listar, pausar/retomar/finalizar/excluir, prazo,
 * orcamento, lance), anuncios por SKU, metricas (total/diario, por campanha e
 * por produto) e saldo. Valores monetarios em `{currency: BRL, amount}` com
 * amount inteiro em centavos. Listas paginam por cursor: `cursor` (o `next`
 * da pagina anterior) + `size`.
 *
 * Status da campanha: draft, provisioning, scheduled, active, pausing,
 * paused, resuming, budget_exhausted, finalizing, finalized, archived.
 * Operacoes de estado devolvem 202 com a campanha.
 */
class AdsMethods extends BaseMethods
{
    private const BASE = '/seller/v1/ads';

    // ------------------------------------------------------------ campanhas

    /**
     * Cria campanha Sponsored Products (POST /seller/v1/ads/campaigns/sp) — 201.
     *
     * Obrigatorios: `name`, `budget {amount {currency, amount}, type daily|lifetime,
     * pacing standard|accelerated}`, `bidding` (`{strategy_type: target_roas,
     * target_roas: 5..20}` ou `{strategy_type: manual_cpc, default_bid {currency,
     * amount}}`), `end_date`, `ads [{sku}]`. Opcionais: `start_date`, `regions[]`,
     * `targeting[]` (`keyword` + match_type exact|phrase|broad, `category`,
     * `derived_category` from_product, `product` product_id).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createSponsoredProductsCampaign(array $data): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE.'/campaigns/sp', [], $data);
    }

    /**
     * Campanhas (GET /seller/v1/ads/campaigns). Filtros `name`, `status`.
     *
     * @return array<string, mixed> {items, next}
     */
    public function listCampaigns(?string $name = null, ?string $status = null, ?string $cursor = null, ?int $size = null): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE.'/campaigns', self::page(['name' => $name, 'status' => $status], $cursor, $size));
    }

    /** @return array<string, mixed> */
    public function getCampaign(string $campaignId): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE."/campaigns/{$campaignId}");
    }

    /** Exclui a campanha (DELETE /seller/v1/ads/campaigns/{id}) — 204. */
    public function deleteCampaign(string $campaignId): array
    {
        return $this->makeRequest(HttpMethod::DELETE, self::BASE."/campaigns/{$campaignId}");
    }

    /** @return array<string, mixed> */
    public function pauseCampaign(string $campaignId): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/pause");
    }

    /** @return array<string, mixed> */
    public function resumeCampaign(string $campaignId): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/resume");
    }

    /** @return array<string, mixed> */
    public function finalizeCampaign(string $campaignId): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/finalize");
    }

    /**
     * Novo termino (POST /seller/v1/ads/campaigns/{id}/extend) — `end_date` ISO-8601.
     *
     * @return array<string, mixed>
     */
    public function extendCampaign(string $campaignId, string $endDate): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/extend", [], ['end_date' => $endDate]);
    }

    /**
     * Novo inicio (POST /seller/v1/ads/campaigns/{id}/reschedule) — `start_date` ISO-8601.
     *
     * @return array<string, mixed>
     */
    public function rescheduleCampaign(string $campaignId, string $startDate): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/reschedule", [], ['start_date' => $startDate]);
    }

    /**
     * Orcamento (POST /seller/v1/ads/campaigns/{id}/update-budget), centavos.
     *
     * @return array<string, mixed>
     */
    public function updateBudget(string $campaignId, int $amountCents, string $currency = 'BRL'): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/update-budget", [], self::money($amountCents, $currency));
    }

    /**
     * Lance padrao de CPC manual (POST /seller/v1/ads/campaigns/{id}/update-default-bid), centavos.
     *
     * @return array<string, mixed>
     */
    public function updateDefaultBid(string $campaignId, int $amountCents, string $currency = 'BRL'): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/update-default-bid", [], self::money($amountCents, $currency));
    }

    /**
     * ROAS alvo (POST /seller/v1/ads/campaigns/{id}/update-target-roas), 5 a 20.
     *
     * @return array<string, mixed>
     */
    public function updateTargetRoas(string $campaignId, int $targetRoas): array
    {
        if ($targetRoas < 5 || $targetRoas > 20) {
            throw new InvalidArgumentException("target_roas deve ficar entre 5 e 20 (recebido {$targetRoas}).");
        }

        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/update-target-roas", [], ['target_roas' => $targetRoas]);
    }

    // ------------------------------------------------------------ anuncios

    /**
     * Anuncios da campanha (GET /seller/v1/ads/campaigns/{id}/ads).
     *
     * @return array<string, mixed> {items, next}
     */
    public function listAds(string $campaignId, ?string $cursor = null, ?int $size = null): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE."/campaigns/{$campaignId}/ads", self::page([], $cursor, $size));
    }

    /** @return array<string, mixed> */
    public function getAd(string $campaignId, string $adId): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE."/campaigns/{$campaignId}/ads/{$adId}");
    }

    /**
     * Adiciona um SKU (POST /seller/v1/ads/campaigns/{id}/ads) — 201.
     *
     * @return array<string, mixed>
     */
    public function createAd(string $campaignId, string $sku): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/ads", [], ['sku' => $sku]);
    }

    /**
     * Adiciona varios SKUs (POST /seller/v1/ads/campaigns/{id}/ads/batch) — 201.
     *
     * @param list<string> $skus
     * @return array<string, mixed>
     */
    public function createAdsBatch(string $campaignId, array $skus): array
    {
        $ads = array_map(static fn (string $sku): array => ['sku' => $sku], array_values($skus));

        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/ads/batch", [], ['ads' => $ads]);
    }

    /** Remove o anuncio (DELETE …/campaigns/{id}/ads/{adId}) — 204. */
    public function deleteAd(string $campaignId, string $adId): array
    {
        return $this->makeRequest(HttpMethod::DELETE, self::BASE."/campaigns/{$campaignId}/ads/{$adId}");
    }

    /** @return array<string, mixed> */
    public function pauseAd(string $campaignId, string $adId): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/ads/{$adId}/pause");
    }

    /** @return array<string, mixed> */
    public function resumeAd(string $campaignId, string $adId): array
    {
        return $this->makeRequest(HttpMethod::POST, self::BASE."/campaigns/{$campaignId}/ads/{$adId}/resume");
    }

    // ------------------------------------------------------------ metricas
    // Intervalo inclusivo `start_date`/`end_date` (YYYY-MM-DD); um dia so' e' aceito.

    /**
     * Metricas consolidadas do seller (GET /seller/v1/ads/metrics):
     * impressoes, cliques, compras, leiloes, roas/acos/ctr/cvr/cpc.
     *
     * @return array<string, mixed>
     */
    public function metrics(string $startDate, string $endDate): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE.'/metrics', self::range($startDate, $endDate));
    }

    /** @return array<string, mixed> {items, next} */
    public function metricsDaily(string $startDate, string $endDate, ?string $cursor = null, ?int $size = null): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE.'/metrics/daily', self::page(self::range($startDate, $endDate), $cursor, $size));
    }

    /** @return array<string, mixed> */
    public function campaignMetrics(string $campaignId, string $startDate, string $endDate): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE."/metrics/campaigns/{$campaignId}", self::range($startDate, $endDate));
    }

    /** @return array<string, mixed> {items, next} */
    public function campaignMetricsDaily(string $campaignId, string $startDate, string $endDate, ?string $cursor = null, ?int $size = null): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE."/metrics/campaigns/{$campaignId}/daily", self::page(self::range($startDate, $endDate), $cursor, $size));
    }

    /**
     * Metricas por produto da campanha (GET …/metrics/campaigns/{id}/products) — lista.
     *
     * @return array<int|string, mixed>
     */
    public function campaignProductsMetrics(string $campaignId, string $startDate, string $endDate): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE."/metrics/campaigns/{$campaignId}/products", self::range($startDate, $endDate));
    }

    /** @return array<string, mixed> */
    public function campaignProductMetrics(string $campaignId, string $sku, string $startDate, string $endDate): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE."/metrics/campaigns/{$campaignId}/products/".rawurlencode($sku), self::range($startDate, $endDate));
    }

    /** @return array<string, mixed> {items, next} */
    public function campaignProductMetricsDaily(string $campaignId, string $sku, string $startDate, string $endDate, ?string $cursor = null, ?int $size = null): array
    {
        return $this->makeRequest(
            HttpMethod::GET,
            self::BASE."/metrics/campaigns/{$campaignId}/products/".rawurlencode($sku).'/daily',
            self::page(self::range($startDate, $endDate), $cursor, $size),
        );
    }

    // ------------------------------------------------------------ financeiro

    /**
     * Saldo de Ads (GET /seller/v1/ads/financial/balance) — `{amount {currency, amount}}`.
     *
     * @return array<string, mixed>
     */
    public function balance(): array
    {
        return $this->makeRequest(HttpMethod::GET, self::BASE.'/financial/balance');
    }

    // ------------------------------------------------------------ helpers

    /** @return array{amount: array{currency: string, amount: int}} */
    private static function money(int $amountCents, string $currency): array
    {
        return ['amount' => ['currency' => $currency, 'amount' => $amountCents]];
    }

    /** @return array{start_date: string, end_date: string} */
    private static function range(string $startDate, string $endDate): array
    {
        if (strtotime($endDate) < strtotime($startDate)) {
            throw new InvalidArgumentException("end_date ({$endDate}) anterior a start_date ({$startDate}).");
        }

        return ['start_date' => $startDate, 'end_date' => $endDate];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private static function page(array $filters, ?string $cursor, ?int $size): array
    {
        return array_filter(
            array_merge($filters, ['cursor' => $cursor, 'size' => $size]),
            static fn ($v) => $v !== null && $v !== '',
        );
    }
}
