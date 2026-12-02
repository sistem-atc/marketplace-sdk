<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Tiktok\Endpoints\Product;

use SistemAtc\Marketplaces\Tiktok\Bases\BaseMethods;
use SistemAtc\Marketplaces\Common\Enums\HttpMethod;

/**
 * Categorias e atributos de categoria do TikTok Shop (versao 202309).
 *
 * `getAttributes` PROBADO ao vivo 2026-07-05 (categoria 700649 → 13 atributos
 * com value-lists: "Vida útil", "Formulário do produto", etc). E' o
 * pre-requisito do formulario dinamico de publicacao (value-lists por categoria).
 *
 * getCategories/getBrands seguem a mesma convencao /product/202309/... (nao
 * probados individualmente).
 */
class CategoryMethods extends BaseMethods
{
    private const VERSION = '202309';

    /**
     * Atributos (com value-lists) de uma categoria folha.
     * GET /product/202309/categories/{category_id}/attributes
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAttributes(string $categoryId, string $locale = 'pt-BR'): array
    {
        $resp = $this->makeRequest(
            HttpMethod::GET,
            '/product/'.self::VERSION.'/categories/'.$categoryId.'/attributes',
            ['locale' => $locale],
        );

        return $resp['data']['attributes'] ?? [];
    }

    /**
     * Arvore de categorias do seller.
     * GET /product/202309/categories
     *
     * `$isLiveQuick`: true devolve as categorias disponiveis pra anuncio
     * temporario de LIVE (`LIVE_QUICK`); false, as de produto NORMAL. Null
     * omite o parametro (default da API = false), como antes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCategories(string $locale = 'pt-BR', ?bool $isLiveQuick = null): array
    {
        $query = ['locale' => $locale];
        if ($isLiveQuick !== null) {
            // Bool na query sai "1"/"" no http_build_query; a API espera texto.
            $query['is_live_quick'] = $isLiveQuick ? 'true' : 'false';
        }

        $resp = $this->makeRequest(
            HttpMethod::GET,
            '/product/'.self::VERSION.'/categories',
            $query,
        );

        return $resp['data']['categories'] ?? [];
    }

    /**
     * Regras de publicacao de uma categoria LOCAL (irma de
     * `ProductMethods::getGlobalCategoryRules`).
     * GET /product/202309/categories/{category_id}/rules
     *
     * Devolve o `data` cru. Campos que mudaram recentemente:
     *   - `size_chart.size_systems` e `size_chart.measurement_and_options[].size_systems`
     *     (list<string>, ex.: size_chart_size_system_us): ids pra usar em
     *     `size_chart_data.table.headers[].id` ao criar/editar tabela de
     *     medidas. Dependem da regiao/tipo da loja e mudam com o tempo;
     *     AUSENTES quando a loja nao tem tabela de medidas.
     *   - `size_chart.size_types`: Regular, Juniors, Plus, Big & Tall, Petite —
     *     use os ids devolvidos em `size_chart_data.size_types`. Ausente quando
     *     a categoria nao usa.
     *   - `seller_sku.is_required` (bool): loja POP cross-border na UE precisa
     *     de `skus[].seller_sku` no create/edit/partial edit/replicate. As duas
     *     paginas da doc divergem no formato (6-70 chars com `. - _ @ # & * + / ( )`
     *     vs 6-50 chars so' letras, digitos, `-` e `_`) — o mais restrito
     *     passa nas duas.
     *
     * @param  array<string, mixed>  $query  locale, category_version...
     * @return array<string, mixed>
     */
    public function getCategoryRules(string $categoryId, array $query = []): array
    {
        $resp = $this->makeRequest(
            HttpMethod::GET,
            '/product/'.self::VERSION.'/categories/'.$categoryId.'/rules',
            $query,
        );

        return $resp['data'] ?? [];
    }

    /**
     * Marcas (campo obrigatorio no create de produto em muitas categorias).
     * GET /product/202309/brands
     *
     * @return array<int, array<string, mixed>>
     */
    public function getBrands(string $categoryId, int $pageSize = 100): array
    {
        $resp = $this->makeRequest(
            HttpMethod::GET,
            '/product/'.self::VERSION.'/brands',
            ['category_id' => $categoryId, 'page_size' => $pageSize],
        );

        return $resp['data']['brands'] ?? [];
    }
}
