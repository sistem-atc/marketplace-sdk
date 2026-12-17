<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Amazon\Endpoints;

use SistemAtc\Marketplaces\Amazon\Client;
use SistemAtc\Marketplaces\Amazon\DTO\Response\Notification\Destination;
use SistemAtc\Marketplaces\Amazon\DTO\Response\Notification\Subscription;

/**
 * Notifications API v1 da SP-API — destinations e subscriptions.
 *
 * IMPORTANTE (canais de entrega): a SP-API NAO entrega em webhook HTTPS. O
 * `createDestination` so' aceita **Amazon SQS** ou **Amazon EventBridge** no
 * resourceSpecification. Pra receber num endpoint HTTPS proprio, o caminho e'
 * EventBridge -> API Destination (ou SQS -> poller).
 *
 * Autorizacao por operacao (ref. doc oficial "grantless operations"):
 *   GRANTLESS (grant_type=client_credentials, scope=sellingpartnerapi::notifications):
 *     getDestinations, createDestination, getDestination, deleteDestination,
 *     getSubscriptionById, deleteSubscriptionById
 *   SELLER (token autorizado / refresh_token):
 *     getSubscription, createSubscription
 *
 * Fluxo: createDestination() (grantless) -> createSubscription() (seller).
 * Requer a role "Notifications API" no app SP-API.
 *
 * Rate limits: 1 req/s + burst 5.
 */
class Notifications
{
    /** Scope LWA das operacoes grantless de Notifications. */
    public const GRANTLESS_SCOPE = 'sellingpartnerapi::notifications';

    public function __construct(
        private readonly Client $client,
    ) {}

    /* ---------------------------------------------------------------------
     * DESTINATIONS (grantless)
     * -------------------------------------------------------------------*/

    /**
     * @return array<int, array<string, mixed>>
     */
    /** @return list<Destination> */
    public function listDestinations(): array
    {
        $resp = $this->client->getGrantless('/notifications/v1/destinations', self::GRANTLESS_SCOPE);

        return array_map(
            static fn (array $d): Destination => Destination::fromArray($d),
            data_get($resp, 'payload', []),
        );
    }

    /** @return array<string, mixed> */
    public function getDestination(string $destinationId): array
    {
        $resp = $this->client->getGrantless(
            '/notifications/v1/destinations/'.rawurlencode($destinationId),
            self::GRANTLESS_SCOPE,
        );

        return data_get($resp, 'payload', []);
    }

    /**
     * Cria um destination generico. Passe o resourceSpecification pronto
     * (sqs OU eventBridge). Prefira os helpers createSqsDestination /
     * createEventBridgeDestination.
     *
     * @param  array<string, mixed>  $resourceSpecification
     * @return array<string, mixed>  Destination criado (com destinationId)
     */
    public function createDestination(string $name, array $resourceSpecification): array
    {
        $resp = $this->client->postGrantless(
            '/notifications/v1/destinations',
            self::GRANTLESS_SCOPE,
            [
                'name'                  => $name,
                'resourceSpecification' => $resourceSpecification,
            ],
        );

        return data_get($resp, 'payload', []);
    }

    /**
     * Destination Amazon SQS. $arn = ARN da fila (a policy da fila precisa
     * permitir o principal da SP-API enviar mensagens).
     *
     * @return array<string, mixed>
     */
    public function createSqsDestination(string $name, string $arn): array
    {
        return $this->createDestination($name, ['sqs' => ['arn' => $arn]]);
    }

    /**
     * Destination Amazon EventBridge. Cria/associa um partner event source
     * na conta AWS informada. Depois e' preciso ativar o event bus no console
     * do EventBridge.
     *
     * @return array<string, mixed>
     */
    public function createEventBridgeDestination(string $name, string $accountId, string $region): array
    {
        return $this->createDestination($name, [
            'eventBridge' => ['accountId' => $accountId, 'region' => $region],
        ]);
    }

    /** @return array<string, mixed> */
    public function deleteDestination(string $destinationId): array
    {
        $resp = $this->client->deleteGrantless(
            '/notifications/v1/destinations/'.rawurlencode($destinationId),
            self::GRANTLESS_SCOPE,
        );

        return data_get($resp, 'payload', []);
    }

    /* ---------------------------------------------------------------------
     * SUBSCRIPTIONS
     * -------------------------------------------------------------------*/

    /**
     * Subscription ativa de um tipo de evento (SELLER token). Retorna []
     * quando nao existe (404).
     *
     * @return array<string, mixed>
     */
    public function getSubscription(string $notificationType): Subscription
    {
        $resp = $this->client->get('/notifications/v1/subscriptions/'.rawurlencode($notificationType));

        return Subscription::fromArray(data_get($resp, 'payload', []));
    }

    /**
     * Tipos de notificacao em que a Amazon recusa a subscription sem
     * `processingDirective.eventFilter` ("Processing Directive eventFilter must
     * not be empty", InvalidInput). Sem filtro informado, vai so' o
     * `eventFilterType`, que entrega todas as mudancas do tipo.
     */
    public const REQUIRES_EVENT_FILTER = ['ORDER_CHANGE'];

    /**
     * Liga um notificationType a um destination (SELLER token).
     *
     * `$processingDirective` segue o schema da Notifications API v1, por exemplo
     * `['eventFilter' => ['eventFilterType' => 'ORDER_CHANGE',
     * 'orderChangeTypes' => ['OrderStatusChange', 'BuyerRequestedChange']]]`.
     *
     * @param  array<string, mixed>|null  $processingDirective
     * @return array<string, mixed>  Subscription criada (com subscriptionId)
     */
    public function createSubscription(
        string $notificationType,
        string $destinationId,
        string $payloadVersion = '1.0',
        ?array $processingDirective = null,
    ): array {
        if ($processingDirective === null && in_array($notificationType, self::REQUIRES_EVENT_FILTER, true)) {
            $processingDirective = ['eventFilter' => ['eventFilterType' => $notificationType]];
        }

        $body = [
            'payloadVersion' => $payloadVersion,
            'destinationId'  => $destinationId,
        ];

        if ($processingDirective !== null && $processingDirective !== []) {
            $body['processingDirective'] = $processingDirective;
        }

        $resp = $this->client->post(
            '/notifications/v1/subscriptions/'.rawurlencode($notificationType),
            $body,
        );

        return data_get($resp, 'payload', []);
    }

    /**
     * Detalhe de uma subscription por id (GRANTLESS).
     *
     * @return array<string, mixed>
     */
    public function getSubscriptionById(string $notificationType, string $subscriptionId): array
    {
        $resp = $this->client->getGrantless(
            '/notifications/v1/subscriptions/'.rawurlencode($notificationType).'/'.rawurlencode($subscriptionId),
            self::GRANTLESS_SCOPE,
        );

        return data_get($resp, 'payload', []);
    }

    /**
     * Remove uma subscription por id (GRANTLESS — deleteSubscriptionById).
     *
     * @return array<string, mixed>
     */
    public function deleteSubscription(string $notificationType, string $subscriptionId): array
    {
        $resp = $this->client->deleteGrantless(
            '/notifications/v1/subscriptions/'.rawurlencode($notificationType).'/'.rawurlencode($subscriptionId),
            self::GRANTLESS_SCOPE,
        );

        return data_get($resp, 'payload', []);
    }
}
