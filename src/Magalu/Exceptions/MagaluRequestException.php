<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Magalu\Exceptions;

use Exception;
use Illuminate\Http\Client\Response;

/**
 * Erro HTTP da Open API Magalu.
 *
 * Formatos de corpo que a Magalu devolve (todos tratados):
 *  - padrao atual: `{message, slug, details: [{field, location, message, slug}]}`
 *    (slug = UNPROCESSABLE_ENTITY, INVALID_PARAMETER_VALUE…; jan/2026 em diante);
 *  - legado de Produtos: `{code, detail}` (em desativacao, aviso de jan/2026);
 *  - politicas de SKU: `{errors: [{message, rules: [...]}]}` — `errors.rules.message`
 *    foi removido em mar/2026, a descricao mora em `errors[].message`;
 *  - FastAPI (422): `{detail: [{loc, msg, type}]}`;
 *  - gateway/OAuth: `{error, error_description}` ou corpo vazio (424/503 do
 *    gateway costumam vir sem JSON — `body()` guarda o texto cru pro log).
 */
class MagaluRequestException extends Exception
{
    public function __construct(protected Response $response)
    {
        $body = $this->decode();
        $msg = $body['message']
            ?? self::firstErrorMessage($body)
            ?? $body['detail']
            ?? $body['error_description']
            ?? $body['error']
            ?? ($response->reason() ?: null)
            ?? 'Erro ao consumir a API da Magalu.';

        parent::__construct(
            message: is_string($msg) ? $msg : (string) json_encode($msg, JSON_UNESCAPED_UNICODE),
            code: $response->status(),
        );
    }

    public function status(): int
    {
        return $this->response->status();
    }

    public function url(): ?string
    {
        try {
            return $this->response->effectiveUri()?->__toString();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    public function responseJson(): array
    {
        return $this->decode();
    }

    /** Corpo cru da resposta (truncado), pra log quando a Magalu nao manda JSON. */
    public function body(int $limit = 2000): string
    {
        try {
            $raw = $this->response->body();
        } catch (\Throwable) {
            return '';
        }

        return mb_strlen($raw) > $limit ? mb_substr($raw, 0, $limit).'…' : $raw;
    }

    /** Codigo do erro no padrao atual (`slug`), ex.: UNPROCESSABLE_ENTITY. */
    public function slug(): ?string
    {
        $slug = $this->decode()['slug'] ?? null;

        return is_string($slug) ? $slug : null;
    }

    /**
     * Detalhes por campo do padrao atual (`details[]`) ou do 422 FastAPI
     * (`detail[]` com loc/msg/type).
     *
     * @return list<array<string, mixed>>
     */
    public function details(): array
    {
        $j = $this->decode();
        $details = $j['details'] ?? (is_array($j['detail'] ?? null) ? $j['detail'] : []);

        return is_array($details) ? array_values(array_filter($details, 'is_array')) : [];
    }

    public function magaluError(): ?string
    {
        $j = $this->decode();
        $err = $j['slug'] ?? $j['error'] ?? $j['code'] ?? $j['detail'] ?? null;

        return is_string($err) ? $err : null;
    }

    public function magaluMessage(): ?string
    {
        $j = $this->decode();
        $msg = $j['message'] ?? self::firstErrorMessage($j) ?? $j['error_description'] ?? null;

        return is_string($msg) ? $msg : null;
    }

    public function response(): Response
    {
        return $this->response;
    }

    /** @return array<string, mixed> */
    private function decode(): array
    {
        try {
            $j = $this->response->json();
        } catch (\Throwable) {
            return [];
        }

        return is_array($j) ? $j : [];
    }

    /** @param array<string, mixed> $body */
    private static function firstErrorMessage(array $body): ?string
    {
        $first = is_array($body['errors'] ?? null) ? ($body['errors'][0] ?? null) : null;
        $msg = is_array($first) ? ($first['message'] ?? null) : null;

        return is_string($msg) ? $msg : null;
    }
}
