<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\Amazon\Client;
use SistemAtc\Marketplaces\Amazon\Endpoints\Notifications;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['*/notifications/v1/subscriptions/*' => Http::response(['payload' => ['subscriptionId' => 'sub-1']])]);
});

function notificationsEndpoint(): Notifications
{
    $integration = new FakeIntegration(
        accessToken: 'Atza|valid-token',
        refreshToken: 'Atzr|refresh',
        settings: ['client_id' => 'test-client', 'client_secret' => 'test-secret', 'marketplace_id' => 'A2Q3Y263D00KWC'],
        active: true,
        expired: false,
    );

    return new Notifications(new Client($integration));
}

/** @param  array<string, mixed>  $body */
function notificationsAssertBody(string $type, array $body): void
{
    Http::assertSent(fn (Request $req): bool => $req->method() === 'POST'
        && $req->url() === 'https://sellingpartnerapi-na.amazon.com/notifications/v1/subscriptions/'.$type
        && $req->data() === $body);
}

it('ORDER_CHANGE sem filtro manda o eventFilterType, que a Amazon exige', function () {
    $sub = notificationsEndpoint()->createSubscription('ORDER_CHANGE', 'dest-1');

    expect($sub['subscriptionId'])->toBe('sub-1');
    notificationsAssertBody('ORDER_CHANGE', [
        'payloadVersion' => '1.0',
        'destinationId' => 'dest-1',
        'processingDirective' => ['eventFilter' => ['eventFilterType' => 'ORDER_CHANGE']],
    ]);
});

it('ORDER_CHANGE com filtro manda os tipos de mudança informados', function () {
    $filtro = ['eventFilter' => [
        'eventFilterType' => 'ORDER_CHANGE',
        'orderChangeTypes' => ['OrderStatusChange', 'BuyerRequestedChange'],
    ]];

    notificationsEndpoint()->createSubscription('ORDER_CHANGE', 'dest-1', '1.0', $filtro);

    notificationsAssertBody('ORDER_CHANGE', [
        'payloadVersion' => '1.0',
        'destinationId' => 'dest-1',
        'processingDirective' => $filtro,
    ]);
});

it('tipo sem filtro obrigatório não manda processingDirective', function () {
    notificationsEndpoint()->createSubscription('REPORT_PROCESSING_FINISHED', 'dest-1');

    notificationsAssertBody('REPORT_PROCESSING_FINISHED', [
        'payloadVersion' => '1.0',
        'destinationId' => 'dest-1',
    ]);
});
