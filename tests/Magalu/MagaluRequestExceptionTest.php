<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SistemAtc\Marketplaces\Magalu\Endpoints\Invoice\InvoiceMethods;
use SistemAtc\Marketplaces\Magalu\Exceptions\MagaluRequestException;
use SistemAtc\Marketplaces\Magalu\Support\HttpClientFactory;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;

function magaluErr(int $status, string $body, array $headers = ['Content-Type' => 'application/json']): MagaluRequestException
{
    return new MagaluRequestException(new Response(new Psr7Response($status, $headers, $body)));
}

it('padrao atual: message + slug + details[]', function () {
    $e = magaluErr(422, json_encode([
        'message' => 'Unprocessable entity',
        'slug' => 'UNPROCESSABLE_ENTITY',
        'details' => [['field' => 'webhook', 'location' => 'body', 'message' => 'URL must use HTTPS scheme', 'slug' => 'INVALID_PARAMETER_VALUE']],
    ]));

    expect($e->getMessage())->toBe('Unprocessable entity')
        ->and($e->getCode())->toBe(422)
        ->and($e->slug())->toBe('UNPROCESSABLE_ENTITY')
        ->and($e->magaluError())->toBe('UNPROCESSABLE_ENTITY')
        ->and($e->details()[0]['field'])->toBe('webhook');
});

it('politica de SKU: descricao em errors[].message (errors.rules.message saiu em mar/2026)', function () {
    $e = magaluErr(400, json_encode(['errors' => [['approved' => false, 'action' => 'BLOCK', 'message' => 'Loja nao autorizada', 'rules' => []]]]));

    expect($e->getMessage())->toBe('Loja nao autorizada')
        ->and($e->magaluMessage())->toBe('Loja nao autorizada');
});

it('legado {code, detail} e 422 FastAPI {detail: [...]}', function () {
    $legado = magaluErr(400, json_encode(['code' => 'SKU_NOT_FOUND', 'detail' => 'SKU inexistente']));
    $fastapi = magaluErr(422, json_encode(['detail' => [['loc' => ['query', 'start_date'], 'msg' => 'field required', 'type' => 'missing']]]));

    expect($legado->getMessage())->toBe('SKU inexistente')
        ->and($legado->magaluError())->toBe('SKU_NOT_FOUND')
        ->and($fastapi->details()[0]['msg'])->toBe('field required');
});

it('424 do gateway sem JSON: mensagem pelo reason e corpo cru disponivel', function () {
    $e = magaluErr(424, '<html>upstream dependency failed</html>', ['Content-Type' => 'text/html']);

    expect($e->getMessage())->toBe('Failed Dependency')
        ->and($e->responseJson())->toBe([])
        ->and($e->body())->toBe('<html>upstream dependency failed</html>')
        ->and($e->body(10))->toBe('<html>upst…');
});

it('handleError loga slug/details e o corpo cru quando nao e JSON', function () {
    config(['marketplaces.magalu.api_base' => 'https://api.magalu.com', 'marketplaces.magalu.token_url' => 'https://idp/token']);
    Http::fake(['*' => Http::response('upstream timeout', 424, ['Content-Type' => 'text/plain'])]);
    Log::spy();
    $integration = new FakeIntegration(accessToken: 'jwt', refreshToken: 'rt', settings: ['client_id' => 'c', 'client_secret' => 's', 'tenant_id' => 't'], active: true, expired: false);

    expect(fn () => (new InvoiceMethods(HttpClientFactory::make($integration), $integration))->getFulfillmentSignedUrl('2026-12-08', '2026-12-09'))
        ->toThrow(MagaluRequestException::class, 'Failed Dependency');

    Log::shouldHaveReceived('warning')->withArgs(fn (string $msg, array $ctx) => $msg === 'Magalu HTTP Request Error'
        && $ctx['status'] === 424
        && $ctx['body'] === 'upstream timeout'
        && array_key_exists('magalu_slug', $ctx));
});
