<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Magalu\Support;

/**
 * Verificacao da assinatura dos webhooks da API v1 (mar/2026).
 *
 * Inscricoes feitas por PUT /v1/onboarding/signup recebem um secret `whsec_*`
 * (devolvido SO' no response do PUT, em `subscriptions[].parameters.secret`).
 * Cada notificacao chega com:
 *   X-Signature-256: sha256=<hex>[,sha256=<hex>]  (2 assinaturas na 1h de rotacao)
 *   X-Timestamp:     unix em segundos
 * e a assinatura e' HMAC-SHA256 de "{timestamp}.{corpo cru}" com o secret.
 *
 * Use o corpo EXATAMENTE como chegou (`$request->getContent()`), nunca o JSON
 * re-serializado. Inscricoes v0 nao sao assinadas.
 */
final class WebhookSignature
{
    public const SIGNATURE_HEADER = 'X-Signature-256';
    public const TIMESTAMP_HEADER = 'X-Timestamp';

    /**
     * @param string $rawBody corpo cru da requisicao
     * @param string $signatureHeader valor de X-Signature-256
     * @param string $timestamp valor de X-Timestamp
     * @param string|list<string> $secrets secret atual (e o anterior, na rotacao)
     * @param int|null $toleranceSeconds recusa timestamp mais distante que isso do
     *        relogio local (anti-replay); null nao confere
     */
    public static function verify(
        string $rawBody,
        string $signatureHeader,
        string $timestamp,
        string|array $secrets,
        ?int $toleranceSeconds = 300,
        ?int $now = null,
    ): bool {
        if ($signatureHeader === '' || ! ctype_digit($timestamp)) return false;

        if ($toleranceSeconds !== null && abs(($now ?? time()) - (int) $timestamp) > $toleranceSeconds) {
            return false;
        }

        $received = array_values(array_filter(array_map(
            static fn (string $s): string => str_starts_with($s = trim($s), 'sha256=') ? substr($s, 7) : $s,
            explode(',', $signatureHeader),
        )));

        foreach ((array) $secrets as $secret) {
            if (! is_string($secret) || $secret === '') continue;
            $expected = self::sign($rawBody, $timestamp, $secret);
            foreach ($received as $sig) {
                if (hash_equals($expected, strtolower($sig))) return true;
            }
        }

        return false;
    }

    /** HMAC-SHA256 hex de "{timestamp}.{body}" — o mesmo que a Magalu envia. */
    public static function sign(string $rawBody, string $timestamp, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
    }

    /**
     * Secrets devolvidos pelo PUT /v1/onboarding/signup, por subscription id.
     *
     * @param array<string, mixed> $signupResponse
     * @return array<string, string> [subscription_id => whsec_*]
     */
    public static function secretsFromSignup(array $signupResponse): array
    {
        $out = [];
        foreach ($signupResponse['subscriptions'] ?? [] as $sub) {
            $secret = is_array($sub) ? ($sub['parameters']['secret'] ?? null) : null;
            if (is_string($secret) && $secret !== '') {
                $out[(string) ($sub['id'] ?? count($out))] = $secret;
            }
        }

        return $out;
    }
}
