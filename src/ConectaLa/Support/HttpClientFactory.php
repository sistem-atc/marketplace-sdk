<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\ConectaLa\Support;

use SistemAtc\Marketplaces\ConectaLa\Exceptions\ConectaLaAuthenticationException;
use SistemAtc\Marketplaces\Contracts\MarketplaceIntegration;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP da Conecta Lá. Auth é por HEADER (não OAuth): as chaves ficam nas
 * settings da Integration e viram os headers `x-*` que a API exige. Um seller só
 * pode ter UMA integração por loja (regra da plataforma).
 *
 * Settings esperadas (as que a API usa; nem todo endpoint exige todas):
 *   application_id  -> x-application-id   — id do app parceiro (eles pedem em todas)
 *   api_key         -> x-api-key          (obrigatória) — o TOKEN JWT da loja
 *   store_key       -> x-store-key        (obrigatória) — o CODIGO NUMERICO da loja
 *   user_email      -> x-user-email       (obrigatória)
 *   email           -> x-email            — Companies/Stores/Users/Catalogs/financeiro
 *   provider_key    -> x-provider-key     — idem; credencial de OPERADOR do seller center
 *   store_seller_key-> x-store-seller-key
 *
 * ## As tres primeiras sao obrigatorias — verificado em homolog (16/09/2026)
 *
 * O `store_key` NAO e' o token: e' o codigo da loja (`133`). Mandar o token nos
 * dois devolve `"O codigo da loja nao corresponde a Key_API."`, que parece erro
 * de credencial invalida e nao e'.
 *
 * A API informa UM cabecalho ausente por vez, entao o conjunto exigido por
 * dominio se descobre por tentativa. Companies, Stores, Users e GetCatalogs
 * pedem `x-email` E `x-provider-key` — este ultimo e' de quem OPERA o seller
 * center, nao do lojista.
 */
class HttpClientFactory
{
    /** settings key => header name. */
    private const HEADER_MAP = [
        // Identificador do APLICATIVO parceiro, gerado pela Conecta La na
        // criacao da integracao. Eles pedem em TODAS as chamadas; a homologacao
        // hoje nao recusa sem ele, mas producao pode passar a recusar — e o
        // custo de mandar e' zero.
        'application_id' => 'x-application-id',
        'api_key' => 'x-api-key',
        'store_key' => 'x-store-key',
        'provider_key' => 'x-provider-key',
        'store_seller_key' => 'x-store-seller-key',
        'user_email' => 'x-user-email',
        'email' => 'x-email',
    ];

    public static function make(MarketplaceIntegration $integration): PendingRequest
    {
        if (! $integration->isIntegrationActive()) {
            throw new ConectaLaAuthenticationException('Integração Conecta Lá inativa.');
        }

        $settings = $integration->getMarketplaceSettings();

        // Falhar AQUI, com o nome do que falta, evita o 401 da API — cuja
        // mensagem cita o cabecalho (`x-store-key`) e nao a setting, obrigando
        // quem configura a traduzir de cabeca.
        $obrigatorias = ['api_key', 'store_key', 'user_email'];
        $ausentes = array_values(array_filter(
            $obrigatorias,
            fn (string $k) => empty($settings[$k]),
        ));

        if ($ausentes !== []) {
            throw new ConectaLaAuthenticationException(
                'Configuração da Conecta Lá incompleta. Faltando: '.implode(', ', $ausentes)
                .'. Lembre que `store_key` é o código numérico da loja, não o token.'
            );
        }

        $headers = [];
        foreach (self::HEADER_MAP as $key => $header) {
            if (! empty($settings[$key])) {
                $headers[$header] = (string) $settings[$key];
            }
        }

        return Http::baseUrl((string) config('marketplaces.conectala.api_base', 'https://teste.conectala.com.br/app/Api/V1'))
            ->withHeaders($headers)
            ->timeout(180)
            ->connectTimeout(10)
            ->acceptJson();
    }
}
