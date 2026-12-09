<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Magalu\Endpoints\Carrier;

use SistemAtc\Marketplaces\Common\Enums\HttpMethod;
use SistemAtc\Marketplaces\Magalu\Bases\BaseMethods;

/**
 * Frota propria da TRANSPORTADORA parceira (/logistics/carrier/v1/carriers/own,
 * base `api.magalog.com.br`): entregadores vinculados, convites de vinculo,
 * veiculos e imagens de documentacao. So' funciona com credencial de
 * transportadora.
 *
 * CPF, telefone, RG e CNH dos entregadores voltam criptografados
 * (`{data, iv, tag}`, aes-256-cbc); a chave fica com o administrador da
 * transportadora em transportadores.magalog.com.br. Paginacao `_limit` (1–100),
 * `_offset`, `_sort`. `x-correlation-id` opcional.
 */
class OwnFleetMethods extends BaseMethods
{
    private const BASE = '/logistics/carrier/v1/carriers/own';

    // ---------------------------------------------------------- entregadores

    /**
     * Entregadores vinculados (GET …/deliverymen). Filtros: `full_name`,
     * `full_name__like`, `email`, `cpf`, `validity_expire_date__gte|lte`,
     * `status_at__gte|lte`, `created_at_gte|lte`.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function listDeliverymen(array $filters = [], int $limit = 50, int $offset = 0, ?string $sort = null): array
    {
        return $this->makeRequest(HttpMethod::GET, $this->magalogUrl(self::BASE.'/deliverymen'), self::page($filters, $limit, $offset, $sort));
    }

    /** @return array<string, mixed> */
    public function getDeliveryman(string $deliverymanId): array
    {
        return $this->makeRequest(HttpMethod::GET, $this->magalogUrl(self::BASE."/deliverymen/{$deliverymanId}"));
    }

    /** Desvincula o entregador (DELETE …/deliverymen/{id}) — 204. */
    public function unlinkDeliveryman(string $deliverymanId): array
    {
        return $this->makeRequest(HttpMethod::DELETE, $this->magalogUrl(self::BASE."/deliverymen/{$deliverymanId}"));
    }

    /**
     * Convites de vinculo (GET …/deliveryman-invites). Filtros: `is_accepted`,
     * `deliveryman.full_name__like`, `deliveryman.email`,
     * `accepted_decision_at__gte|lte`, `created_at_gte|lte`.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function listDeliverymanInvites(array $filters = [], int $limit = 50, int $offset = 0, ?string $sort = null): array
    {
        if (is_bool($filters['is_accepted'] ?? null)) {
            $filters['is_accepted'] = $filters['is_accepted'] ? 'true' : 'false';
        }

        return $this->makeRequest(HttpMethod::GET, $this->magalogUrl(self::BASE.'/deliveryman-invites'), self::page($filters, $limit, $offset, $sort));
    }

    /**
     * Convida entregador (POST …/deliveryman-invites) — 201 `{id}`.
     *
     * @return array<string, mixed>
     */
    public function inviteDeliveryman(string $fullName, string $email): array
    {
        return $this->makeRequest(HttpMethod::POST, $this->magalogUrl(self::BASE.'/deliveryman-invites'), [], [
            'deliveryman_full_name' => $fullName,
            'deliveryman_email' => $email,
        ]);
    }

    // ------------------------------------------------------------- veiculos

    /** @return array<string, mixed> */
    public function listVehicles(int $limit = 50, int $offset = 0, ?string $sort = null): array
    {
        return $this->makeRequest(HttpMethod::GET, $this->magalogUrl(self::BASE.'/vehicles'), self::page([], $limit, $offset, $sort));
    }

    /** @return array<string, mixed> */
    public function getVehicle(string $vehicleId): array
    {
        return $this->makeRequest(HttpMethod::GET, $this->magalogUrl(self::BASE."/vehicles/{$vehicleId}"));
    }

    /**
     * Cadastra veiculo (POST …/vehicles) — 201 `{id}`. Obrigatorios: plate,
     * renavam, chassi, crlv_year, brand, model, color, specie_type,
     * manufacture_year, type, fuel_type[]; opcionais support, tracker, blocker, rntrc.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createVehicle(array $data): array
    {
        return $this->makeRequest(HttpMethod::POST, $this->magalogUrl(self::BASE.'/vehicles'), [], $data);
    }

    /**
     * Atualiza veiculo (PATCH …/vehicles/{id}).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateVehicle(string $vehicleId, array $data): array
    {
        return $this->makeRequest(HttpMethod::PATCH, $this->magalogUrl(self::BASE."/vehicles/{$vehicleId}"), [], $data);
    }

    /**
     * Envia imagem de documentacao (POST …/vehicles/{id}/images) — `image` em base64.
     *
     * @return array<string, mixed>
     */
    public function addVehicleImage(string $vehicleId, string $type, string $imageBase64): array
    {
        return $this->makeRequest(HttpMethod::POST, $this->magalogUrl(self::BASE."/vehicles/{$vehicleId}/images"), [], [
            'type' => $type,
            'image' => $imageBase64,
        ]);
    }

    /**
     * Troca imagem de documentacao (PUT …/vehicles/{vehicleId}/images/{imageId}).
     *
     * @return array<string, mixed>
     */
    public function replaceVehicleImage(string $vehicleId, string $imageId, string $type, string $imageBase64): array
    {
        return $this->makeRequest(HttpMethod::PUT, $this->magalogUrl(self::BASE."/vehicles/{$vehicleId}/images/{$imageId}"), [], [
            'type' => $type,
            'image' => $imageBase64,
        ]);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private static function page(array $filters, int $limit, int $offset, ?string $sort): array
    {
        $query = array_merge($filters, ['_limit' => $limit, '_offset' => $offset]);
        if ($sort !== null) $query['_sort'] = $sort;

        return $query;
    }
}
