# API REST

Les routes métier renvoient du JSON sous `/api/v1`, sauf le reçu PDF. Les montants du domaine sont des entiers XOF. Les réponses utilisateur exposent des UUID publics; les identifiants SQL internes ne sont pas envoyés au navigateur.

## Authentification

| Méthode | Route | Accès | Résultat |
| --- | --- | --- | --- |
| POST | `/auth/register` | Public, limité | Crée un propriétaire, son tenant et sa boutique; `201` |
| POST | `/auth/login` | Public, limité | Ouvre une session SPA Sanctum; `200` |
| POST | `/auth/logout` | Session Sanctum | Ferme la session; `204` |
| GET | `/auth/me` | Session Sanctum | Utilisateur et tenants accessibles; `200` |

Les requêtes `register`, `login` et `logout` nécessitent le cookie CSRF obtenu via `GET /sanctum/csrf-cookie`. Le frontend envoie les cookies avec les credentials et `X-XSRF-TOKEN`. Les limites sont décrites dans [AUTHENTICATION.md](AUTHENTICATION.md).

## Boutiques

| Méthode | Route | Accès | Résultat |
| --- | --- | --- | --- |
| GET | `/shops` | Session + `X-Tenant-ID` membre | Boutiques actives de l’utilisateur dans le tenant sélectionné |
| POST | `/shops` | Tenant owner/manager | Crée une boutique et ses rôles |
| GET | `/shops/{shop}` | Session + tenant + membership boutique + `shops.view` | Détail de la boutique |

`X-Tenant-ID` reçoit l’UUID public du tenant. Il ne suffit pas à autoriser l’accès : le serveur valide l’adhésion active de l’utilisateur. Une sélection absente/invalide retourne `422`, un tenant étranger retourne `404`, et un manque de permission retourne `403`.

`POST /shops` accepte :

```json
{ "name": "Boutique Plateau", "address": "Dakar", "timezone": "Africa/Dakar" }
```

La devise est imposée à `XOF` côté serveur. Les listes paginent et bornent `per_page` à 100.

## Tableau de bord

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/dashboard` | `dashboard.view` | Indicateurs du jour et dernières transactions |

`today.sales_xof` additionne les ventes retail et wholesale confirmées et la valeur des appareils sortants des échanges. Pour un échange, `total_amount` reste le complément financier; il n’est pas utilisé comme chiffre d’affaires. `sales_count` compte les ventes et échanges comportant au moins un appareil sortant. `devices_in_stock` compte uniquement les appareils en statut `in_stock`; `receivables_xof` additionne les soldes ouverts. Les statistiques sont limitées au tenant et à la boutique de l’URL.

## Journal d’audit

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/audit-logs` | `audit.view` | Événements paginés, filtres `action`, `subject_type`, `date_from`, `date_to` |

Le journal expose les confirmations de transactions et les paiements enregistrés. Les résumés contiennent le type d’événement et les montants utiles; ils n’incluent ni référence externe de paiement, ni IMEI, ni données d’identité client. Cette route est en lecture seule; la création des événements s’effectue dans la même transaction SQL que l’opération métier.

## Reçus PDF

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/transactions/{transaction}/receipt` | `transactions.view` | Reçu PDF privé d’une transaction confirmée |

Un reçu numéroté avec UUID public est émis dans la transaction SQL au moment de la confirmation. Il conserve un instantané du libellé des appareils, des IMEI actifs, des montants, de la boutique et de la contrepartie. Le PDF est rendu à la demande depuis cet instantané, sans mise en cache HTTP; seuls les membres autorisés à consulter les transactions de cette boutique peuvent le télécharger.

## Clients

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/customers` | `customers.view` | Liste paginée, recherche `q`, filtres `type` et `is_active` |
| POST | `/shops/{shop}/customers` | `customers.create` | Crée une fiche dans le tenant actif; `201` |
| GET | `/shops/{shop}/customers/{customer}` | `customers.view` | Détail; `404` si la fiche appartient à un autre tenant |
| PATCH | `/shops/{shop}/customers/{customer}` | `customers.update` | Met à jour les champs validés |

Les identifiants `{shop}` et `{customer}` sont des UUID publics. Le type est `individual` ou `reseller`; nom (2–160 caractères) requis, téléphone, email et adresse facultatifs. Les boutiques d’un tenant consultent la même fiche, sous réserve de leur membership et permission. La suppression physique n’est pas exposée.

## Fournisseurs

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/suppliers` | `suppliers.view` | Liste paginée, recherche `q`, filtre `is_active` |
| POST | `/shops/{shop}/suppliers` | `suppliers.create` | Crée une fiche dans le tenant actif; `201` |
| GET | `/shops/{shop}/suppliers/{supplier}` | `suppliers.view` | Détail limité au tenant actif |
| PATCH | `/shops/{shop}/suppliers/{supplier}` | `suppliers.update` | Met à jour les champs validés |

Nom (2–160 caractères) requis; contact, téléphone, email et adresse facultatifs. Les UUID publics sont utilisés dans les URLs. Les boutiques du tenant partagent les fournisseurs; le rôle inventory-manager peut créer mais n’a pas le droit de modifier une fiche.

## Catalogue

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET/POST | `/shops/{shop}/brands` | `catalog.view` / `catalog.create` | Liste paginée ou crée une marque |
| PATCH | `/shops/{shop}/brands/{brand}` | `catalog.update` | Modifie ou désactive une marque |
| GET/POST | `/shops/{shop}/products` | `catalog.view` / `catalog.create` | Liste ou crée un modèle produit |
| GET/PATCH | `/shops/{shop}/products/{product}` | `catalog.view` / `catalog.update` | Détail avec variantes ou modification |
| GET/POST | `/shops/{shop}/products/{product}/variants` | `catalog.view` / `catalog.create` | Liste ou ajoute une variante |
| GET/PATCH | `/shops/{shop}/products/{product}/variants/{variant}` | `catalog.view` / `catalog.update` | Détail ou modification de variante |

Les identifiants `brand_id` reçus pour lier un modèle sont des UUID publics vérifiés dans le tenant. Une variante peut préciser `storage_gb`, `color`, `sku` et `wholesale_price` (entier XOF); le SKU est unique dans le tenant. Owner, manager et inventory-manager peuvent gérer le catalogue; seller et cashier ont la lecture seule.

## Appareils et IMEI

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/devices` | `devices.view` | Liste filtrée par `q`, `imei`, `status`, `per_page` |
| POST | `/shops/{shop}/devices` | `devices.create` | Enregistre l’appareil, ses IMEI et le mouvement initial; `201` |
| GET | `/shops/{shop}/devices/{device}` | `devices.view` | Détail de l’appareil et identifiants |
| PATCH | `/shops/{shop}/devices/{device}` | `devices.update` | Met à jour l’état physique |
| PATCH | `/shops/{shop}/devices/{device}/identifiers` | `devices.update` | Remplace un ou deux IMEI avec historique |
| GET | `/shops/{shop}/devices/{device}/history` | `devices.view` | IMEI ajoutés/retirés avec dates |

Un IMEI saisi ou recherché par API contient 15 chiffres et doit passer son checksum Luhn. Le serveur vérifie cette règle à l’enregistrement, l’achat, l’échange, au remplacement d’identifiants et à la recherche exacte; le contrôle ne dépend donc pas du navigateur. Les appareils commencent au statut `in_stock`; les statuts prévus sont `in_stock`, `inspection`, `reserved`, `sold`, `returned` et `removed`. Les coûts sont des entiers XOF. La réutilisation d’un IMEI déjà historisé dans le tenant est refusée.

## Inventaire

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/inventory` | `devices.view` | Quantités par variante et statut |
| GET | `/shops/{shop}/inventory/movements` | `devices.view` | Historique paginé, filtre `movement_type` / `device_id` |
| POST | `/shops/{shop}/inventory/transfers` | `inventory.adjust` | Transfère des appareils disponibles vers un shop du tenant |
| POST | `/shops/{shop}/inventory/adjustments` | `inventory.adjust` | Place un appareil en inspection ou le remet en stock |

Un transfert exige un membership actif aux boutiques source et destination. Il verrouille les appareils dans une transaction, vérifie qu’ils sont tous `in_stock`, change leur boutique et ajoute un mouvement avec les shops source/destination. Les ajustements autorisent uniquement les transitions `in_stock` ↔ `inspection`, exigent une raison et créent un mouvement avec les statuts avant/après.

## Achats

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/purchases` | `transactions.view` | Historique paginé, filtre `supplier_id` |
| POST | `/shops/{shop}/purchases` | `purchases.create` | Confirme un achat, crée les appareils et leur entrée de stock; `201` |
| GET | `/shops/{shop}/purchases/{purchase}` | `transactions.view` | Détail avec fournisseur et appareils |

`POST` exige l’en-tête `Idempotency-Key` (16 à 128 caractères). Le corps contient soit un `supplier_id` du tenant, soit `counterparty_name`, puis `items`: une entrée par appareil avec `product_variant_id`, `condition`, `purchase_cost` entier XOF et un ou deux IMEI. Le serveur calcule le total. La transaction, les appareils, IMEI, lignes et mouvements sont écrits ensemble; le statut de paiement est `unpaid` jusqu’à l’enregistrement des paiements. Une répétition identique retourne le résultat existant (`200`); réutiliser la clé avec un corps différent retourne `409`.

## Ventes au détail

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/sales/retail` | `transactions.view` | Historique paginé, filtre `customer_id` |
| POST | `/shops/{shop}/sales/retail` | `sales.retail.create` | Confirme la vente d’un appareil disponible; `201` |
| GET | `/shops/{shop}/sales/retail/{sale}` | `transactions.view` | Détail de la vente avec l’appareil |

`POST` exige `Idempotency-Key`, un `device_id` disponible dans la boutique, un `selling_price` entier XOF et un `customer_id` actif du tenant facultatif. `discount_amount` est facultatif et réservé à owner/manager via `sales.discount`. La confirmation verrouille l’appareil, le passe à `sold` et crée transaction, ligne et mouvement ensemble. La ligne garde le coût d’acquisition et expose la marge brute calculée après remise. Le paiement est séparé et reste `unpaid` jusqu’à son enregistrement.

## Ventes en gros

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/sales/wholesale` | `transactions.view` | Historique paginé, filtre `customer_id` |
| POST | `/shops/{shop}/sales/wholesale` | `sales.wholesale.create` | Confirme un panier d’appareils physiques; `201` |
| GET | `/shops/{shop}/sales/wholesale/{sale}` | `transactions.view` | Détail avec revendeur et appareils |

`POST` exige un revendeur actif du tenant, `Idempotency-Key` et une liste de 1 à 100 appareils distincts. Chaque entrée nomme un appareil de la boutique et un `selling_price` entier XOF; `discount_amount` par appareil est facultatif et limité aux rôles ayant `sales.discount` (owner/manager). Le total est calculé côté serveur. Tous les appareils sont verrouillés et vérifiés avant leur sortie; un seul appareil indisponible annule l’ensemble. La quantité facturée correspond au nombre d’appareils sélectionnés.

## Échanges de téléphones

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/exchanges` | `transactions.view` | Historique paginé, filtre `customer_id` |
| POST | `/shops/{shop}/exchanges` | `exchanges.create` | Confirme un échange de plusieurs appareils; `201` |
| GET | `/shops/{shop}/exchanges/{exchange}` | `transactions.view` | Détail avec appareils entrants et sortants |

`POST` exige `Idempotency-Key`, un `customer_id` actif du tenant et au moins un appareil dans l’une des deux listes. `incoming_items` contient `product_variant_id`, `condition`, `acquisition_value` entier XOF et un ou deux IMEI. `outgoing_items` contient un `device_id` de la boutique et un `selling_price` entier XOF. Les deux listes acceptent jusqu’à 100 appareils physiques chacune. Exemple :

```json
{
  "customer_id": "uuid-client",
  "incoming_items": [{
    "product_variant_id": "uuid-variante",
    "condition": "good",
    "acquisition_value": 150000,
    "imeis": ["490154203237518"]
  }],
  "outgoing_items": [{
    "device_id": "uuid-appareil-en-stock",
    "selling_price": 250000
  }],
  "due_at": "2027-01-15",
  "notes": "Échange avec complément"
}
```

Le serveur calcule `incoming_amount`, `outgoing_amount` et `total_amount = abs(outgoing_amount - incoming_amount)`. `balance_direction` vaut `customer_owes`, `shop_owes` ou `even`. Le solde client crée une créance; un solde boutique se règle via l’endpoint de paiement comme décaissement `out`. Un échange sans solde passe directement à `payment_status: paid`. Les appareils sortants sont verrouillés et doivent tous être disponibles. Un téléphone repris déjà connu est réactivé sur son enregistrement existant, avec ses IMEI conservés; un IMEI historisé libéré ne peut pas être réattribué. Les valeurs reprises deviennent le coût d’acquisition. L’opération est atomique et idempotente.

## Paiements et créances

| Méthode | Route | Permission shop | Résultat |
| --- | --- | --- | --- |
| GET | `/shops/{shop}/transactions/{transaction}/payments` | `payments.view` | Historique paginé des règlements |
| POST | `/shops/{shop}/transactions/{transaction}/payments` | `payments.create` | Enregistre un encaissement ou décaissement; `201` |
| GET | `/shops/{shop}/receivables` | `receivables.view` | Créances paginées, filtres `customer_id` et `status` |

`POST payments` exige `Idempotency-Key`, un `amount` entier XOF positif, `method` (`cash`, `wave`, `orange_money`, `bank_transfer`, `other`) et une référence externe facultative. Un achat crée un paiement sortant; une vente crée un encaissement entrant. Un échange crée un encaissement (`in`) si le client doit un solde, ou un décaissement (`out`) si la boutique lui doit de l’argent. Les paiements partiels sont conservés séparément et mettent à jour `payment_status` (`unpaid`, `partial`, `paid`) ainsi que le solde de créance quand elle existe. Le serveur refuse tout montant supérieur au reste à payer. Les répétitions identiques retournent le paiement existant (`200`); une clé réutilisée avec un contenu différent retourne `409`.

Les ventes retail et wholesale créent une créance avec montant original, solde restant et échéance facultative `due_at`. Chaque encaissement met à jour le solde; une créance clôturée passe à `paid`.

## Format et erreurs

Les réponses de ressource sont enveloppées sous `data`. Les erreurs de validation utilisent `422` et un objet `errors` par champ. Les autres statuts utilisés sont `401` (session absente), `403` (permission insuffisante), `404` (ressource inaccessible ou absente) et `429` (limite dépassée). Les erreurs n’incluent pas de détails SQL ou secrets.

## Endpoints métier prévus

Les remboursements et reçus ne sont pas encore implémentés.

Le contrat OpenAPI 3.1 correspondant aux routes actives est dans [openapi.yaml](openapi.yaml). La source suit les contrôleurs et validations présents; les remboursements et reçus y seront ajoutés lorsqu’ils seront implémentés.
