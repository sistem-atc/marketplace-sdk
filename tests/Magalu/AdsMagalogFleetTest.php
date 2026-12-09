<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SistemAtc\Marketplaces\Magalu\Endpoints\Ads\AdsMethods;
use SistemAtc\Marketplaces\Magalu\Endpoints\Carrier\OwnFleetMethods;
use SistemAtc\Marketplaces\Magalu\Endpoints\Magalog\MagalogMethods;
use SistemAtc\Marketplaces\Magalu\Support\HttpClientFactory;
use SistemAtc\Marketplaces\Tests\Support\FakeIntegration;

/** @template T @param class-string<T> $class @return T */
function magaluNewModule(string $class): object
{
    $integration = new FakeIntegration(
        accessToken: 'jwt-new',
        refreshToken: 'rt',
        settings: ['client_id' => 'c', 'client_secret' => 's', 'tenant_id' => 'tenant-new'],
        active: true,
        expired: false,
    );

    return new $class(HttpClientFactory::make($integration), $integration);
}

/** Confere verbo, URL sem query, query parseada (chave intacta), Bearer, tenant, body e headers extras. */
function magaluNewSent(string $method, string $url, array $query = [], ?array $body = null, array $headers = []): void
{
    Http::assertSent(function (Request $req) use ($method, $url, $query, $body, $headers): bool {
        $parts = parse_url($req->url());
        $actualQuery = [];
        foreach (array_filter(explode('&', $parts['query'] ?? '')) as $pair) {
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            $actualQuery[urldecode($k)] = urldecode($v);
        }

        return $req->method() === $method
            && $parts['scheme'].'://'.$parts['host'].($parts['path'] ?? '') === $url
            && $actualQuery == $query
            && $req->hasHeader('Authorization', 'Bearer jwt-new')
            && $req->hasHeader('X-Tenant-Id', 'tenant-new')
            && ($body === null || json_decode($req->body(), true) === $body)
            && collect($headers)->every(fn ($v, $k) => $req->hasHeader($k, $v));
    });
}

beforeEach(function () {
    config([
        'marketplaces.magalu.api_base' => 'https://api.magalu.com',
        'marketplaces.magalu.services_base' => 'https://services.magalu.com',
        'marketplaces.magalu.magalog_base' => 'https://api.magalog.com.br',
        'marketplaces.magalu.token_url' => 'https://idp/token',
    ]);
    Http::fake(['*' => Http::response(['ok' => true])]);
});

const ADS = 'https://api.magalu.com/seller/v1/ads';

describe('AdsMethods', function () {
    it('cria campanha SP com o body inteiro', function () {
        $data = [
            'name' => 'Whey',
            'budget' => ['amount' => ['currency' => 'BRL', 'amount' => 5000], 'type' => 'daily', 'pacing' => 'standard'],
            'bidding' => ['strategy_type' => 'target_roas', 'target_roas' => 8],
            'end_date' => '2026-12-31T23:59:59Z',
            'targeting' => [['type' => 'keyword', 'keyword' => 'whey', 'match_type' => 'broad']],
            'ads' => [['sku' => 'SKU1']],
        ];
        magaluNewModule(AdsMethods::class)->createSponsoredProductsCampaign($data);
        magaluNewSent('POST', ADS.'/campaigns/sp', [], $data);
    });

    it('lista campanhas com filtros e cursor, sem mandar nulos', function () {
        $ads = magaluNewModule(AdsMethods::class);
        $ads->listCampaigns(status: 'active', cursor: 'abc', size: 20);
        $ads->listCampaigns();
        magaluNewSent('GET', ADS.'/campaigns', ['status' => 'active', 'cursor' => 'abc', 'size' => '20']);
        magaluNewSent('GET', ADS.'/campaigns', []);
    });

    it('operacoes de estado e de campanha', function () {
        $ads = magaluNewModule(AdsMethods::class);
        $ads->getCampaign('c1');
        $ads->deleteCampaign('c1');
        $ads->pauseCampaign('c1');
        $ads->resumeCampaign('c1');
        $ads->finalizeCampaign('c1');
        $ads->extendCampaign('c1', '2027-01-31T23:59:59Z');
        $ads->rescheduleCampaign('c1', '2026-12-20T00:00:00Z');
        $ads->updateBudget('c1', 9900);
        $ads->updateDefaultBid('c1', 45);
        $ads->updateTargetRoas('c1', 12);

        magaluNewSent('GET', ADS.'/campaigns/c1');
        magaluNewSent('DELETE', ADS.'/campaigns/c1');
        magaluNewSent('POST', ADS.'/campaigns/c1/pause');
        magaluNewSent('POST', ADS.'/campaigns/c1/resume');
        magaluNewSent('POST', ADS.'/campaigns/c1/finalize');
        magaluNewSent('POST', ADS.'/campaigns/c1/extend', [], ['end_date' => '2027-01-31T23:59:59Z']);
        magaluNewSent('POST', ADS.'/campaigns/c1/reschedule', [], ['start_date' => '2026-12-20T00:00:00Z']);
        magaluNewSent('POST', ADS.'/campaigns/c1/update-budget', [], ['amount' => ['currency' => 'BRL', 'amount' => 9900]]);
        magaluNewSent('POST', ADS.'/campaigns/c1/update-default-bid', [], ['amount' => ['currency' => 'BRL', 'amount' => 45]]);
        magaluNewSent('POST', ADS.'/campaigns/c1/update-target-roas', [], ['target_roas' => 12]);
    });

    it('target_roas fora de 5..20 e barrado antes de chamar', function () {
        expect(fn () => magaluNewModule(AdsMethods::class)->updateTargetRoas('c1', 25))->toThrow(InvalidArgumentException::class);
        Http::assertNothingSent();
    });

    it('anuncios', function () {
        $ads = magaluNewModule(AdsMethods::class);
        $ads->listAds('c1', size: 10);
        $ads->getAd('c1', 'a1');
        $ads->createAd('c1', 'SKU1');
        $ads->createAdsBatch('c1', ['SKU1', 'SKU2']);
        $ads->deleteAd('c1', 'a1');
        $ads->pauseAd('c1', 'a1');
        $ads->resumeAd('c1', 'a1');

        magaluNewSent('GET', ADS.'/campaigns/c1/ads', ['size' => '10']);
        magaluNewSent('GET', ADS.'/campaigns/c1/ads/a1');
        magaluNewSent('POST', ADS.'/campaigns/c1/ads', [], ['sku' => 'SKU1']);
        magaluNewSent('POST', ADS.'/campaigns/c1/ads/batch', [], ['ads' => [['sku' => 'SKU1'], ['sku' => 'SKU2']]]);
        magaluNewSent('DELETE', ADS.'/campaigns/c1/ads/a1');
        magaluNewSent('POST', ADS.'/campaigns/c1/ads/a1/pause');
        magaluNewSent('POST', ADS.'/campaigns/c1/ads/a1/resume');
    });

    it('metricas e saldo', function () {
        $ads = magaluNewModule(AdsMethods::class);
        $r = ['start_date' => '2026-12-01', 'end_date' => '2026-12-07'];
        $ads->metrics('2026-12-01', '2026-12-07');
        $ads->metricsDaily('2026-12-01', '2026-12-07', cursor: 'n2');
        $ads->campaignMetrics('c1', '2026-12-01', '2026-12-07');
        $ads->campaignMetricsDaily('c1', '2026-12-01', '2026-12-07');
        $ads->campaignProductsMetrics('c1', '2026-12-01', '2026-12-07');
        $ads->campaignProductMetrics('c1', 'SKU 1', '2026-12-01', '2026-12-07');
        $ads->campaignProductMetricsDaily('c1', 'SKU 1', '2026-12-01', '2026-12-07', size: 5);
        $ads->balance();

        magaluNewSent('GET', ADS.'/metrics', $r);
        magaluNewSent('GET', ADS.'/metrics/daily', $r + ['cursor' => 'n2']);
        magaluNewSent('GET', ADS.'/metrics/campaigns/c1', $r);
        magaluNewSent('GET', ADS.'/metrics/campaigns/c1/daily', $r);
        magaluNewSent('GET', ADS.'/metrics/campaigns/c1/products', $r);
        magaluNewSent('GET', ADS.'/metrics/campaigns/c1/products/SKU%201', $r);
        magaluNewSent('GET', ADS.'/metrics/campaigns/c1/products/SKU%201/daily', $r + ['size' => '5']);
        magaluNewSent('GET', ADS.'/financial/balance');
    });

    it('intervalo invertido e barrado; um dia so e aceito', function () {
        $ads = magaluNewModule(AdsMethods::class);
        expect(fn () => $ads->metrics('2026-12-07', '2026-12-01'))->toThrow(InvalidArgumentException::class);
        $ads->metrics('2026-12-07', '2026-12-07');
        Http::assertSentCount(1);
    });
});

describe('MagalogMethods', function () {
    it('rastreio v2 por reference ou code_id, nunca os dois', function () {
        $m = magaluNewModule(MagalogMethods::class);
        $m->trackShipment(reference: '1542707-23WS003656439', correlationId: 'corr-1');
        $m->trackShipment(codeId: 'MGL0000123456');

        magaluNewSent('GET', 'https://api.magalog.com.br/logistic/tracking/v2/shipment', ['reference' => '1542707-23WS003656439'], null, ['x-correlation-id' => 'corr-1']);
        magaluNewSent('GET', 'https://api.magalog.com.br/logistic/tracking/v2/shipment', ['code_id' => 'MGL0000123456']);
        expect(fn () => $m->trackShipment())->toThrow(InvalidArgumentException::class)
            ->and(fn () => $m->trackShipment('a', 'b'))->toThrow(InvalidArgumentException::class);
    });

    it('relatorios de remessas e novos prazos', function () {
        $m = magaluNewModule(MagalogMethods::class);
        $m->listShipments('2026-12-01', '2026-12-07', limit: 100);
        $m->shipmentStatusSummaries();
        $m->listDeliveryDateChanges('2026-12-01T00:00:00Z', '2026-12-07T23:59:59Z', sort: 'created_at:desc');

        magaluNewSent('GET', 'https://api.magalog.com.br/logistic/shipments-reports/v1/shipments', ['created_at_gte' => '2026-12-01', 'created_at_lte' => '2026-12-07', '_limit' => '100', '_offset' => '0']);
        magaluNewSent('GET', 'https://api.magalog.com.br/logistic/shipments-reports/v1/shipments/status-summaries');
        magaluNewSent('GET', 'https://api.magalog.com.br/logistics/shipments/v1/delivery-date-changes', ['created_at_gte' => '2026-12-01T00:00:00Z', 'created_at_lte' => '2026-12-07T23:59:59Z', '_limit' => '50', '_offset' => '0', '_sort' => 'created_at:desc']);
    });

    it('pincode: settings, webhook, gerar e validar', function () {
        $m = magaluNewModule(MagalogMethods::class);
        $m->updatePincodeSettings('Soldiers', length: 6, format: 'numeric');
        $m->registerPincodeWebhook('https://bunker.example/pin', 'tok');
        $m->generatePincode('PED-1', 'delivery', ['email'], ['email' => 'c@example.com']);
        $m->validatePincode('PED-1', 'delivery', '123456');

        $base = 'https://api.magalog.com.br/logistic/pincode-service/v1';
        magaluNewSent('PUT', $base.'/client/settings', [], ['name' => 'Soldiers', 'length' => 6, 'format' => 'numeric']);
        magaluNewSent('PUT', $base.'/client/webhook', [], ['webhook_url' => 'https://bunker.example/pin', 'authorization_token' => 'tok']);
        magaluNewSent('POST', $base.'/pincodes', [], ['external_id' => 'PED-1', 'pin_type' => 'delivery', 'notify_via' => ['email'], 'customer_contact' => ['email' => 'c@example.com']]);
        magaluNewSent('POST', $base.'/pincodes/validate', [], ['external_id' => 'PED-1', 'pin_type' => 'delivery', 'code' => '123456']);
    });
});

describe('OwnFleetMethods', function () {
    it('entregadores e convites', function () {
        $f = magaluNewModule(OwnFleetMethods::class);
        $f->listDeliverymen(['full_name__like' => 'Jo'], limit: 10);
        $f->getDeliveryman('d1');
        $f->unlinkDeliveryman('d1');
        $f->listDeliverymanInvites(['is_accepted' => false]);
        $f->inviteDeliveryman('Joao', 'joao@example.com');

        $base = 'https://api.magalog.com.br/logistics/carrier/v1/carriers/own';
        magaluNewSent('GET', $base.'/deliverymen', ['full_name__like' => 'Jo', '_limit' => '10', '_offset' => '0']);
        magaluNewSent('GET', $base.'/deliverymen/d1');
        magaluNewSent('DELETE', $base.'/deliverymen/d1');
        magaluNewSent('GET', $base.'/deliveryman-invites', ['is_accepted' => 'false', '_limit' => '50', '_offset' => '0']);
        magaluNewSent('POST', $base.'/deliveryman-invites', [], ['deliveryman_full_name' => 'Joao', 'deliveryman_email' => 'joao@example.com']);
    });

    it('veiculos e imagens', function () {
        $f = magaluNewModule(OwnFleetMethods::class);
        $f->listVehicles(sort: 'created_at:asc');
        $f->getVehicle('v1');
        $f->createVehicle(['plate' => 'ABC1D23']);
        $f->updateVehicle('v1', ['color' => 'Branco']);
        $f->addVehicleImage('v1', 'CRLV', 'aGVsbG8=');
        $f->replaceVehicleImage('v1', 'i1', 'CRLV', 'aGVsbG8=');

        $base = 'https://api.magalog.com.br/logistics/carrier/v1/carriers/own';
        magaluNewSent('GET', $base.'/vehicles', ['_limit' => '50', '_offset' => '0', '_sort' => 'created_at:asc']);
        magaluNewSent('GET', $base.'/vehicles/v1');
        magaluNewSent('POST', $base.'/vehicles', [], ['plate' => 'ABC1D23']);
        magaluNewSent('PATCH', $base.'/vehicles/v1', [], ['color' => 'Branco']);
        magaluNewSent('POST', $base.'/vehicles/v1/images', [], ['type' => 'CRLV', 'image' => 'aGVsbG8=']);
        magaluNewSent('PUT', $base.'/vehicles/v1/images/i1', [], ['type' => 'CRLV', 'image' => 'aGVsbG8=']);
    });
});
