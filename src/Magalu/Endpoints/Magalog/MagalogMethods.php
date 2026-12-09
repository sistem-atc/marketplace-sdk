<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Magalu\Endpoints\Magalog;

use InvalidArgumentException;
use SistemAtc\Marketplaces\Common\Enums\HttpMethod;
use SistemAtc\Marketplaces\Magalu\Bases\BaseMethods;

/**
 * Magalog — APIs do embarcador na base `api.magalog.com.br`
 * (config marketplaces.magalu.magalog_base):
 *
 *  - Rastreio v2 (/logistic/tracking/v2/shipment) por `reference` OU `code_id`;
 *  - Relatorios de remessas (/logistic/shipments-reports/v1);
 *  - Novos prazos de entrega (/logistics/shipments/v1/delivery-date-changes);
 *  - Pincode (/logistic/pincode-service/v1) — codigo de confirmacao de
 *    coleta/entrega/devolucao. A doc do pincode nao declara servidor; vai na
 *    mesma base Magalog (os demais /logistic/* moram la').
 *
 * `x-correlation-id` opcional em todas — passe em $correlationId pra rastrear.
 */
class MagalogMethods extends BaseMethods
{
    /**
     * Rastreio de remessa (GET /logistic/tracking/v2/shipment) — informe
     * exatamente um: `reference` (id externo do pedido) ou `code_id` (MGL…).
     *
     * @return array<string, mixed> {shipments: [{reference, status, tracking_url, history}]}
     */
    public function trackShipment(?string $reference = null, ?string $codeId = null, ?string $correlationId = null): array
    {
        if (($reference === null) === ($codeId === null)) {
            throw new InvalidArgumentException('Informe exatamente um entre reference e code_id.');
        }
        $query = $reference !== null ? ['reference' => $reference] : ['code_id' => $codeId];

        return $this->makeRequest(HttpMethod::GET, $this->magalogUrl('/logistic/tracking/v2/shipment'), $query, [], 0, self::corr($correlationId));
    }

    /**
     * Remessas do embarcador por periodo de criacao
     * (GET /logistic/shipments-reports/v1/shipments) — `created_at_gte|lte` (YYYY-MM-DD).
     *
     * @return array<string, mixed>
     */
    public function listShipments(string $createdAtGte, string $createdAtLte, int $limit = 50, int $offset = 0, ?string $correlationId = null): array
    {
        return $this->makeRequest(HttpMethod::GET, $this->magalogUrl('/logistic/shipments-reports/v1/shipments'), [
            'created_at_gte' => $createdAtGte,
            'created_at_lte' => $createdAtLte,
            '_limit' => $limit,
            '_offset' => $offset,
        ], [], 0, self::corr($correlationId));
    }

    /**
     * Contagem por status na janela movel configurada
     * (GET /logistic/shipments-reports/v1/shipments/status-summaries).
     *
     * @return array<string, mixed> {period, status_summary[], total}
     */
    public function shipmentStatusSummaries(?string $correlationId = null): array
    {
        return $this->makeRequest(HttpMethod::GET, $this->magalogUrl('/logistic/shipments-reports/v1/shipments/status-summaries'), [], [], 0, self::corr($correlationId));
    }

    /**
     * Novos prazos de entrega (GET /logistics/shipments/v1/delivery-date-changes) —
     * `created_at_gte|lte` ISO-8601 obrigatorios.
     *
     * @return array<string, mixed>
     */
    public function listDeliveryDateChanges(
        string $createdAtGte,
        string $createdAtLte,
        int $limit = 50,
        int $offset = 0,
        ?string $sort = null,
        ?string $correlationId = null,
    ): array {
        $query = ['created_at_gte' => $createdAtGte, 'created_at_lte' => $createdAtLte, '_limit' => $limit, '_offset' => $offset];
        if ($sort !== null) $query['_sort'] = $sort;

        return $this->makeRequest(HttpMethod::GET, $this->magalogUrl('/logistics/shipments/v1/delivery-date-changes'), $query, [], 0, self::corr($correlationId));
    }

    // ------------------------------------------------------------- pincode

    /**
     * Parametros do pincode do parceiro (PUT /logistic/pincode-service/v1/client/settings).
     * `format`: numeric|alpha|alphanumeric|keyword.
     *
     * @return array<string, mixed>
     */
    public function updatePincodeSettings(
        string $name,
        ?int $length = null,
        ?string $format = null,
        ?int $expirationTime = null,
        ?string $customMessage = null,
    ): array {
        $body = array_filter([
            'name' => $name,
            'length' => $length,
            'format' => $format,
            'expiration_time' => $expirationTime,
            'custom_message' => $customMessage,
        ], static fn ($v) => $v !== null);

        return $this->makeRequest(HttpMethod::PUT, $this->magalogUrl('/logistic/pincode-service/v1/client/settings'), [], $body);
    }

    /**
     * Webhook do parceiro pra notificacao de pincode
     * (PUT /logistic/pincode-service/v1/client/webhook) — obrigatorio antes de
     * `notify_via: webhook`.
     *
     * @return array<string, mixed>
     */
    public function registerPincodeWebhook(string $webhookUrl, string $authorizationToken): array
    {
        return $this->makeRequest(HttpMethod::PUT, $this->magalogUrl('/logistic/pincode-service/v1/client/webhook'), [], [
            'webhook_url' => $webhookUrl,
            'authorization_token' => $authorizationToken,
        ]);
    }

    /**
     * Gera pincode (POST /logistic/pincode-service/v1/pincodes) — 201.
     * `pinType`: pickup|delivery|return; `notifyVia`: webhook|email.
     *
     * @param list<string> $notifyVia
     * @param array{phone?: string, email?: string} $customerContact
     * @return array<string, mixed>
     */
    public function generatePincode(string $externalId, string $pinType, array $notifyVia = [], array $customerContact = []): array
    {
        $body = ['external_id' => $externalId, 'pin_type' => $pinType];
        if ($notifyVia) $body['notify_via'] = array_values($notifyVia);
        if ($customerContact) $body['customer_contact'] = $customerContact;

        return $this->makeRequest(HttpMethod::POST, $this->magalogUrl('/logistic/pincode-service/v1/pincodes'), [], $body);
    }

    /**
     * Valida o pincode (POST /logistic/pincode-service/v1/pincodes/validate) —
     * `{valid, message, error_type, attempts_remaining}`.
     *
     * @return array<string, mixed>
     */
    public function validatePincode(string $externalId, string $pinType, string $code): array
    {
        return $this->makeRequest(HttpMethod::POST, $this->magalogUrl('/logistic/pincode-service/v1/pincodes/validate'), [], [
            'external_id' => $externalId,
            'pin_type' => $pinType,
            'code' => $code,
        ]);
    }

    /** @return array<string, string> */
    private static function corr(?string $correlationId): array
    {
        return $correlationId !== null ? ['x-correlation-id' => $correlationId] : [];
    }
}
