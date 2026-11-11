<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Tiktok\Ads\Endpoints\Campaign;

use SistemAtc\Marketplaces\Tiktok\Ads\Bases\BaseMethods;

/**
 * Cadastro das campanhas da Marketing API — status ligado/desligado.
 *
 * Exige o escopo Ads management → Campaign (`/campaign/get/`) e GMV Max
 * (`/gmv_max/campaign/get/`) no app de ads; sem ele a API responde
 * "access token lacks the required scope" / "advertiser does not grant you".
 *
 * `operation_status` é o que o anunciante ligou (`ENABLE` | `DISABLE`);
 * `secondary_status` detalha o estado de veiculação (ex.:
 * `CAMPAIGN_STATUS_ENABLE`, `CAMPAIGN_STATUS_PRODUCT_USED_BY_PRODUCT_GMV_MAX`).
 * IDs voltam como STRING.
 */
class CampaignMethods extends BaseMethods
{
    /** Campos pedidos ao `/campaign/get/` quando o consumidor não escolhe. */
    public const DEFAULT_FIELDS = [
        'campaign_id', 'campaign_name', 'operation_status', 'secondary_status',
        'objective_type', 'campaign_type', 'create_time', 'modify_time',
    ];

    /**
     * Campanhas do Ads Manager (leilão e reserva) do advertiser.
     *
     * @param  list<string>  $fields
     * @return list<array<string, mixed>>
     */
    public function campaigns(string $advertiserId, array $fields = self::DEFAULT_FIELDS): array
    {
        return $this->paginatedList('/open_api/v1.3/campaign/get/', [
            'advertiser_id' => $advertiserId,
            'fields' => json_encode($fields),
        ], 100);
    }

    /**
     * Campanhas GMV Max (criadas no Seller Center) do advertiser. O filtro
     * `gmv_max_promotion_types` é obrigatório na API.
     *
     * @param  list<string>  $promotionTypes  PRODUCT_GMV_MAX | LIVE_GMV_MAX
     * @return list<array<string, mixed>>
     */
    public function gmvMaxCampaigns(string $advertiserId, array $promotionTypes = ['PRODUCT_GMV_MAX', 'LIVE_GMV_MAX']): array
    {
        return $this->paginatedList('/open_api/v1.3/gmv_max/campaign/get/', [
            'advertiser_id' => $advertiserId,
            'filtering' => json_encode(['gmv_max_promotion_types' => $promotionTypes]),
        ], 100);
    }
}
