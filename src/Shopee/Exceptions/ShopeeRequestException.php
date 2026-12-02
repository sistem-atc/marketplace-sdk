<?php

declare(strict_types=1);

namespace SistemAtc\Marketplaces\Shopee\Exceptions;

use Exception;
use Illuminate\Http\Client\Response;

class ShopeeRequestException extends Exception
{
    /**
     * Codigos com que a Shopee bloqueia o envio por NOTA FISCAL pendente ou
     * invalida (BR). O anuncio 1521 (vigente 29/07/2026) chama de
     * `error_pending_invoice`; a doc de ship_order/batch_ship_order lista o
     * mesmo bloqueio como `logistics.lack_of_invoice_data` ("Pending invoice
     * data" / "flagged as invalid by SEFAZ"). Tratamos todos como o mesmo caso.
     */
    public const PENDING_INVOICE_ERRORS = [
        'error_pending_invoice',
        'logistics.error_pending_invoice',
        'lack_of_invoice_data',
        'logistics.lack_of_invoice_data',
    ];

    public function __construct(protected Response $response)
    {
        parent::__construct($response->body(), $response->status());
    }

    public function status(): int
    {
        return $this->response->status();
    }

    /** @return array<string, mixed> */
    public function responseJson(): array
    {
        try {
            return $this->response->json() ?? [];
        } catch (\Throwable) {
            return [];
        }
    }

    /** Codigo de erro Shopee (ex: 'order_not_found', 'error_auth', ...). */
    public function shopeeError(): ?string
    {
        $err = $this->responseJson()['error'] ?? null;

        return is_string($err) && $err !== '' ? $err : null;
    }

    /**
     * Envio recusado porque a NF do pedido/pacote esta pendente na Shopee
     * (invoice_data.status / invoice_pending.status = pending). Suba ou
     * corrija a nota (upload_invoice_doc) e tente de novo quando o status
     * virar `valid` — retry cego nao resolve.
     */
    public function isPendingInvoice(): bool
    {
        return self::isPendingInvoiceError($this->shopeeError());
    }

    /**
     * Mesmo teste pra um codigo solto — util no `fail_error` de cada linha do
     * result_list do batch_ship_order (que nao vira excecao).
     */
    public static function isPendingInvoiceError(?string $error): bool
    {
        return $error !== null && in_array($error, self::PENDING_INVOICE_ERRORS, true);
    }

    public function shopeeMessage(): ?string
    {
        $msg = $this->responseJson()['message'] ?? null;

        return is_string($msg) && $msg !== '' ? $msg : null;
    }

    public function response(): Response
    {
        return $this->response;
    }
}
