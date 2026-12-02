<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Shopee\Support;

/**
 * IDs `uint64` da Shopee (promotion_id / activity_id desde 31/07/2026 —
 * anuncio 1511) sem perder precisao.
 *
 * O PHP so' tem int64 COM sinal: um uint64 acima de PHP_INT_MAX
 * (9223372036854775807) nao cabe em `int`. Dois pontos perdem o valor em
 * silencio se ninguem cuidar:
 *   1. json_decode sem JSON_BIGINT_AS_STRING transforma o numero em float
 *      (~15 digitos de precisao) — o BaseMethods decodifica com a flag, entao
 *      o valor chega aqui como STRING;
 *   2. o AutoHydrate faria `(int) "18446744073709551615"`, que satura em
 *      PHP_INT_MAX — id errado, sem erro.
 *
 * Regra: valor que cabe em int continua `int` (retrocompativel com quem ja'
 * consome o campo como int); so' o que estoura vira `string` com os digitos
 * exatos. Por isso os DTOs tipam esses campos como `int|string|null`.
 */
final class Uint64
{
    /** Normaliza um id uint64: int quando cabe, string decimal exata quando nao. */
    public static function normalize(mixed $value): int|string|null
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            // So' chega float se alguem decodificou sem JSON_BIGINT_AS_STRING:
            // a precisao ja' foi perdida; devolve o melhor possivel.
            return ($value >= PHP_INT_MIN && $value <= PHP_INT_MAX && floor($value) === $value)
                ? (int) $value
                : sprintf('%.0f', $value);
        }

        $digits = trim((string) $value);
        if (! preg_match('/^\d+$/', $digits)) {
            return $digits;
        }

        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return 0;
        }

        return self::fitsInInt($digits) ? (int) $digits : $digits;
    }

    /**
     * Normaliza as chaves informadas (snake_case e camelCase) de um payload
     * cru antes da hidratacao do DTO.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $snakeKeys  ex.: ['promotion_id']
     * @return array<string, mixed>
     */
    public static function normalizeKeys(array $data, array $snakeKeys): array
    {
        foreach ($snakeKeys as $snake) {
            $camel = lcfirst(str_replace('_', '', ucwords($snake, '_')));
            foreach ([$snake, $camel] as $key) {
                if (array_key_exists($key, $data)) {
                    $data[$key] = self::normalize($data[$key]);
                }
            }
        }

        return $data;
    }

    private static function fitsInInt(string $digits): bool
    {
        $max = (string) PHP_INT_MAX;

        return strlen($digits) < strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) <= 0);
    }
}
