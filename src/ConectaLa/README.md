# Conecta Lá — conector (marca **Shophub**)

> ⚠️ **INTEGRAÇÃO SHOPHUB — Shophub == Conecta Lá.** A marca comercial desta
> integração é **Shophub**. "Conecta Lá" é a **plataforma/API** que o Shophub usa
> (domínio `conectala.com.br`); o conector ficou com o nome técnico da API
> (`ConectaLa`). Anotado aqui pra não depender de memória.

## Acesso

```php
use SistemAtc\Marketplaces\MarketPlaces;

MarketPlaces::ConectaLa()->infos($integration)->store();   // smoke test de credencial
MarketPlaces::ConectaLa()->orders($integration)->queue();  // fila de pedidos
```

## Autenticação

Por **HEADER** (não OAuth). As chaves ficam nas `settings` da Integration e viram
os headers `x-*`. **Verificado contra homologação em 16/09/2026** (loja 133):

| setting | header | obrigatória? |
|---|---|---|
| `api_key` | `x-api-key` | **sim** — o **token JWT** da loja |
| `store_key` | `x-store-key` | **sim** — o **código numérico** da loja (`133`) |
| `user_email` | `x-user-email` | **sim** |
| `application_id` | `x-application-id` | id do app parceiro; eles pedem em todas |
| `email` | `x-email` | Companies/Stores/Users/Catalogs e `financeiro/*` |
| `provider_key` | `x-provider-key` | idem — credencial de **operador** do seller center |
| `store_seller_key` | `x-store-seller-key` | — |

> ⚠️ **`store_key` NÃO é o token.** É o código da loja. Mandar o token nos dois
> devolve `"O código da loja não corresponde à Key_API."`, que parece credencial
> inválida e não é.

A API informa **um** cabeçalho ausente por vez, então o conjunto exigido por
domínio se descobre por tentativa — `HttpClientFactory` falha antes disso quando
alguma das três obrigatórias está vazia.

Base (homolog): `https://teste.conectala.com.br/app/Api/V1` (config
`marketplaces.conectala.api_base`). **HTTPS** — era `http://` até 16/09.

## Sincronismo — FILA (polling)

> ⚠️ **O painel de homologação TEM "Cadastrar Webhook" e "Histórico de
> Webhooks"** (`/app/stores/integration`), ao contrário do que este README
> afirmava. Falta a documentação do contrato (eventos, formato, assinatura). Se
> houver webhook de verdade, o conector deve migrar para o pipeline padrão do
> projeto (INSERT-first no raw → observer → projeção) em vez de polling.

Enquanto isso, o modelo documentado é fila:

- **Pedidos**: `orders()->queue()` (novos) → processa → `orders()->removeFromQueue($id)`.
- **Produtos**: `products()->modifiedQueue()` (alterados) → reflete → `products()->removeFromQueue($sku)`.

Na aplicação consumidora isso vira um **polling agendado** (não há assinatura de
webhook). A única exceção "push" é a **cotação de frete**: a plataforma chama a
URL do seller (`POST .../cotacao`) — endpoint que a **aplicação consumidora
expõe**, não é método deste SDK.

## Domínios (`MarketPlaces::ConectaLa()->…`)

`orders()`, `products()`, `variations()`, `infos()`, `brands()`, `categories()`,
`catalogs()`, `collections()`, `financial()`, `tracking()`, `companies()`,
`stores()`, `users()`.

Cobrem os **89 endpoints** da doc (variantes de filtro viram params). Retornam
`array`; **DTOs tipados** serão montados a partir das **respostas reais de
homologação** (o exemplo do Postman não é confiável pra tipar).


## Estado da validação contra homologação (16/09/2026)

Loja de teste **133**, só leitura.

**Respondem certo:** `/Infos`, `/Infos/sellercenter`, `/Brands`, `/Categories`,
`/Orders/list`, `/Products/list`, `/Products/modified`, `/financeiro/legalpanel`
(127 registros reais).

**Bloqueados por credencial que não temos:** `/Companies`, `/Stores`, `/Users`,
`/GetCatalogs/stores` — pedem `x-provider-key` (operador do seller center).

**Rotas que NÃO existem na API** (404 HTML, testadas em várias grafias):

- `/financeiro/paymentcycles` → `financial()->paymentCycles()`
- `/financeiro/financialadjustment` → `financial()->adjustments()`
- `/Collections/all` → 401 com corpo vazio

Provavelmente vieram do exemplo de Postman, que o próprio README já avisava não
ser confiável. **Não remover sem confirmar com a Conecta Lá** — podem ter sido
renomeadas.

**Não validado por falta de massa:** a loja não tem pedido nem produto, então
`/Orders` (a fila), `/Products/{sku}`, `attributes` e todos os métodos de
escrita seguem sem prova. `data: []` não distingue "funciona e está vazio" de
"caminho errado com erro mudo".
