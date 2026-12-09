<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Magalu\Endpoints\FinancialAnalysis;

use SistemAtc\Marketplaces\Common\Enums\HttpMethod;
use SistemAtc\Marketplaces\Magalu\Bases\BaseMethods;
use InvalidArgumentException;

/**
 * Analise financeira / DRE do seller (/seller/v1/financial-analysis).
 *
 * Pedidos com as transacoes (comissao, frete, repasse, penalidades) e
 * transacoes por data ou por batch. Duas paginacoes: `_limit`/`_offset`
 * (classica) OU cursor — passe `_paginate=cursor` na 1a chamada e depois o
 * `_next_token` devolvido no link `next` (ignora `_offset`). Cursor e' o
 * recomendado pra janelas grandes.
 *
 * Desde mai/2026 as listas exigem filtro de data com janela de ate' 15 dias
 * (inclusivo); fora disso a Magalu devolve 422. A SDK barra antes de chamar
 * (InvalidArgumentException), com a mensagem do que faltou — quem precisa de
 * periodo maior fatia em janelas de 15 dias.
 */
class FinancialAnalysisMethods extends BaseMethods
{
    public const MAX_WINDOW_DAYS = 15;

    /**
     * Pedidos com visao financeira (GET /seller/v1/financial-analysis/orders).
     *
     * Filtros: `purchased_at__gte|lte`, `updated_at__gte|lte`, `order_id`;
     * `_sort`, `_paginate=cursor`, `_next_token`.
     *
     * Obrigatorio: `order_id` OU par completo `purchased_at__gte|lte` OU par
     * completo `updated_at__gte|lte`, com janela de ate' 15 dias.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function listOrders(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        if (self::isEmpty($filters['order_id'] ?? null) && self::isEmpty($filters['_next_token'] ?? null)) {
            $purchased = self::window($filters, 'purchased_at');
            $updated = self::window($filters, 'updated_at');
            if (! $purchased && ! $updated) {
                throw new InvalidArgumentException('financial-analysis/orders exige order_id ou um par completo purchased_at__gte+__lte / updated_at__gte+__lte.');
            }
        }

        return $this->makeRequest(HttpMethod::GET, '/seller/v1/financial-analysis/orders', array_merge($filters, [
            '_limit' => $limit,
            '_offset' => $offset,
        ]));
    }

    /**
     * Visao financeira de um pedido (GET /seller/v1/financial-analysis/orders/{order_id}).
     *
     * @return array<string, mixed>
     */
    public function getOrder(string $orderId): array
    {
        return $this->makeRequest(HttpMethod::GET, "/seller/v1/financial-analysis/orders/{$orderId}");
    }

    /**
     * Transacoes por data de criacao (GET /seller/v1/financial-analysis/transactions).
     * Filtros: `created_at__gte|lte` (par completo obrigatorio, janela de ate'
     * 15 dias); `_sort`, `_paginate`, `_next_token`.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function listTransactions(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        if (self::isEmpty($filters['_next_token'] ?? null) && ! self::window($filters, 'created_at')) {
            throw new InvalidArgumentException('financial-analysis/transactions exige o par completo created_at__gte + created_at__lte.');
        }

        return $this->makeRequest(HttpMethod::GET, '/seller/v1/financial-analysis/transactions', array_merge($filters, [
            '_limit' => $limit,
            '_offset' => $offset,
        ]));
    }

    /**
     * Transacoes de um batch de repasse
     * (GET /seller/v1/financial-analysis/transactions/{batch_id}).
     *
     * @return array<string, mixed>
     */
    public function listTransactionsByBatch(string $batchId, int $limit = 50, int $offset = 0, ?string $sort = null): array
    {
        $query = ['_limit' => $limit, '_offset' => $offset];
        if ($sort !== null) $query['_sort'] = $sort;

        return $this->makeRequest(HttpMethod::GET, "/seller/v1/financial-analysis/transactions/{$batchId}", $query);
    }

    /**
     * true quando `{campo}__gte` e `{campo}__lte` vieram; valida a janela de
     * 15 dias (inclusivo: gte 01/12 + lte 15/12 23:59:59 passa).
     *
     * @param array<string, mixed> $filters
     */
    private static function window(array $filters, string $field): bool
    {
        $gte = $filters[$field.'__gte'] ?? null;
        $lte = $filters[$field.'__lte'] ?? null;
        if (self::isEmpty($gte) || self::isEmpty($lte)) return false;

        $from = strtotime((string) $gte);
        $to = strtotime((string) $lte);
        if ($from === false || $to === false) {
            throw new InvalidArgumentException("Data invalida em {$field}__gte/__lte.");
        }
        if ($to < $from) {
            throw new InvalidArgumentException("{$field}__lte anterior a {$field}__gte.");
        }
        // Dias de calendario entre as duas datas (o dia final conta inteiro).
        $days = (int) floor((strtotime(gmdate('Y-m-d', $to)) - strtotime(gmdate('Y-m-d', $from))) / 86400) + 1;
        if ($days > self::MAX_WINDOW_DAYS) {
            throw new InvalidArgumentException(sprintf(
                'Janela de %d dias em %s excede o maximo de %d dias da Magalu. Fatie o periodo.',
                $days, $field, self::MAX_WINDOW_DAYS,
            ));
        }

        return true;
    }

    private static function isEmpty(mixed $v): bool
    {
        return $v === null || $v === '' || $v === [];
    }
}
