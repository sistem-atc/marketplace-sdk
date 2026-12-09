<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Magalu\Endpoints\Promotion;

use SistemAtc\Marketplaces\Common\Enums\HttpMethod;
use SistemAtc\Marketplaces\Magalu\Bases\BaseMethods;

/**
 * Promocoes do canal (GET/POST /seller/v1/promotions).
 *
 * Fluxo: listar elegiveis → subscribe() na promocao → incluir/ajustar SKUs
 * (updateSku/removeSku) → apply() pra publicar alteracoes pendentes.
 * Precos em centavos com `normalizer`. Paginacao `_limit`/`_offset`/`_sort`
 * (default created_at:desc). Escopo open:promotions-seller:read|write.
 *
 * Status da promocao (set/2026): available, pending, processing, active,
 * suspended, error, finished (scheduled/draft sairam). Status do SKU na
 * promocao: pending, active, processing, error, finished, expired,
 * suspended, awaiting_approval.
 */
class PromotionMethods extends BaseMethods
{
    public const STATUSES = ['available', 'pending', 'processing', 'active', 'suspended', 'error', 'finished'];

    /**
     * Promocoes elegiveis/inscritas (GET /seller/v1/promotions).
     *
     * Filtros: `type` (percentage_discount|absolute_discount|coupon_discount|
     * fidelity_discount|freight_discount), `origin` (channel|self_service),
     * `status` (string ou lista — repetido na query, combinado com OU; nov/2026),
     * `start_at__gte|lte`, `end_at__gte|lte`, `subscription_deadline__gte|lte`.
     *
     * Sem filtro temporal a Magalu aplica `subscription_deadline` de hoje ate'
     * +30 dias — `status=finished` sozinho tende a voltar vazio; informe um
     * par gte/lte completo (ex.: start_at__gte + start_at__lte).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = [], int $limit = 50, int $offset = 0, ?string $sort = null): array
    {
        $query = array_merge($filters, ['_limit' => $limit, '_offset' => $offset]);
        if ($sort !== null) $query['_sort'] = $sort;

        if (is_array($query['status'] ?? null)) {
            return $this->makeRequest(HttpMethod::GET, '/seller/v1/promotions?'.self::repeatedQuery($query));
        }

        return $this->makeRequest(HttpMethod::GET, '/seller/v1/promotions', $query);
    }

    /**
     * Cria promocao de autosservico do seller (POST /seller/v1/promotions) — 202 `{id}`.
     *
     * Campos obrigatorios: `name`, `channel {id, name}`, `type {id, description}`,
     * `validity {starts_at, ends_at}`, `scope`, `benefits` (por tipo:
     * percentage_discount|absolute_discount|coupon_discount|fidelity_discount);
     * opcionais `description` e `rules[] {id}`.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->makeRequest(HttpMethod::POST, '/seller/v1/promotions', [], $data);
    }

    /**
     * Detalhe da promocao (GET /seller/v1/promotions/{id}).
     *
     * @return array<string, mixed>
     */
    public function get(string $promotionId): array
    {
        return $this->makeRequest(HttpMethod::GET, "/seller/v1/promotions/{$promotionId}");
    }

    /**
     * Indicadores acumulados da promocao (GET /seller/v1/promotions/{id}/performance):
     * `sales.gross_merchandise_value|items_quantity|average_ticket`,
     * `investment.channel|seller`, `inventory` e `calculated_at` (frescor).
     *
     * @return array<string, mixed>
     */
    public function performance(string $promotionId): array
    {
        return $this->makeRequest(HttpMethod::GET, "/seller/v1/promotions/{$promotionId}/performance");
    }

    /**
     * Promocoes de um SKU — as que ele participa e as disponiveis
     * (GET /seller/v1/skus/{sku_id}/promotions). `_sort`: created_at|updated_at.
     * Itens sem vinculo trazem `status` null e preview de preco/subsidio.
     *
     * @return array<string, mixed>
     */
    public function listBySku(string $sku, int $limit = 50, int $offset = 0, ?string $sort = null): array
    {
        $query = ['_limit' => $limit, '_offset' => $offset];
        if ($sort !== null) $query['_sort'] = $sort;

        return $this->makeRequest(HttpMethod::GET, '/seller/v1/skus/'.rawurlencode($sku).'/promotions', $query);
    }

    /**
     * Publica as alteracoes pendentes da promocao (POST /seller/v1/promotions/{id}/apply).
     *
     * @return array<string, mixed>
     */
    public function apply(string $promotionId): array
    {
        return $this->makeRequest(HttpMethod::POST, "/seller/v1/promotions/{$promotionId}/apply");
    }

    /**
     * SKUs do seller na promocao (GET /seller/v1/promotions/{id}/skus).
     *
     * @return array<string, mixed>
     */
    public function listSkus(string $promotionId, int $limit = 50, int $offset = 0, ?string $sort = null): array
    {
        $query = ['_limit' => $limit, '_offset' => $offset];
        if ($sort !== null) $query['_sort'] = $sort;

        return $this->makeRequest(HttpMethod::GET, "/seller/v1/promotions/{$promotionId}/skus", $query);
    }

    /**
     * Detalhe de um SKU na promocao (GET /seller/v1/promotions/{id}/skus/{sku}).
     *
     * @return array<string, mixed>
     */
    public function getSku(string $promotionId, string $sku): array
    {
        return $this->makeRequest(HttpMethod::GET, "/seller/v1/promotions/{$promotionId}/skus/".rawurlencode($sku));
    }

    /**
     * Inclui ou atualiza o SKU na promocao (PUT /seller/v1/promotions/{id}/skus/{sku}).
     * Era PATCH ate' set/2026 — a Magalu passou a exigir PUT.
     * `promotionalPrice` em centavos (normalizer 100). Erros: 400, 404, 409.
     *
     * @return array<string, mixed>
     */
    public function updateSku(
        string $promotionId,
        string $sku,
        string $channelId,
        ?int $promotionalPrice = null,
        ?int $inventoryLimit = null,
        string $currency = 'BRL',
        int $normalizer = 100,
    ): array {
        $body = ['channel' => ['id' => $channelId]];
        if ($promotionalPrice !== null) {
            $body['price'] = ['promotional' => ['value' => $promotionalPrice, 'currency' => $currency, 'normalizer' => $normalizer]];
        }
        if ($inventoryLimit !== null) $body['inventory'] = ['limit' => $inventoryLimit];

        return $this->makeRequest(HttpMethod::PUT, "/seller/v1/promotions/{$promotionId}/skus/".rawurlencode($sku), [], $body);
    }

    /**
     * Remove o SKU da promocao (DELETE /seller/v1/promotions/{id}/skus/{sku}) — 204.
     * Motivo opcional no body `reason {code, description}`.
     *
     * @return array<string, mixed>
     */
    public function removeSku(string $promotionId, string $sku, ?string $reasonCode = null, ?string $reasonDescription = null): array
    {
        return $this->makeRequest(
            HttpMethod::DELETE,
            "/seller/v1/promotions/{$promotionId}/skus/".rawurlencode($sku),
            [],
            self::reasonBody($reasonCode, $reasonDescription),
        );
    }

    /**
     * Inscreve o seller na promocao (POST /seller/v1/promotions/{id}/subscriptions).
     * `limit` = teto de unidades na campanha (opcional).
     *
     * @return array<string, mixed>
     */
    public function subscribe(string $promotionId, string $channelId, ?int $limit = null): array
    {
        $body = ['channel' => ['id' => $channelId]];
        if ($limit !== null) $body['limit'] = $limit;

        return $this->makeRequest(HttpMethod::POST, "/seller/v1/promotions/{$promotionId}/subscriptions", [], $body);
    }

    /**
     * Cancela a inscricao (DELETE /seller/v1/promotions/{id}/subscriptions) — 204.
     * Motivo opcional no body `reason {code, description}`.
     *
     * @return array<string, mixed>
     */
    public function unsubscribe(string $promotionId, ?string $reasonCode = null, ?string $reasonDescription = null): array
    {
        return $this->makeRequest(
            HttpMethod::DELETE,
            "/seller/v1/promotions/{$promotionId}/subscriptions",
            [],
            self::reasonBody($reasonCode, $reasonDescription),
        );
    }

    /** @return array<string, mixed> */
    private static function reasonBody(?string $code, ?string $description): array
    {
        $reason = array_filter(['code' => $code, 'description' => $description], static fn ($v) => $v !== null);

        return $reason ? ['reason' => $reason] : [];
    }
}
