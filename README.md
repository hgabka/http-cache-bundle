# hgabka/http-cache-bundle

CMS oldalak HTTP cache-e a Symfony beépített reverse proxyjával (nem kell hozzá CDN vagy Varnish). Alapból ki van kapcsolva.

```yaml
# config/packages/hgabka_http_cache.yaml
hgabka_http_cache:
    enabled: false
    default_shared_max_age: 3600
    bypass_without_cookie: ~                        # pl. "locale"
    ignored_query_params: ['utm_*', gclid, fbclid]
    purge_on_change: []                             # pl. ['App\Entity\']

when@prod:
    hgabka_http_cache:
        enabled: true
```

A cache-elhető oldal entitásokat meg kell jelölni:

```php
#[HttpCache(sharedMaxAge: 3600)]
class ContentPage extends AbstractPage
```

Más route-on: `defaults: ['_http_cache' => 600]`.

## Ami soha nem kerül a cache-be

Előnézet, nem 200-as vagy nem GET válasz, bejelentkezett felhasználó oldala, függő flash üzenetet vagy sessionben tárolt CSRF tokent tartalmazó oldal.

## Ürítés

A teljes cache ürül, ha tartalmi entitás változik (node, oldal, pagepart, menü, beállítás, média, SEO, fordítás és a `purge_on_change`), parancssorból (cron) mentve is. Kézzel: `bin/console hgabka:http-cache:clear`, vagy az admin gombbal:

```yaml
# config/routes.yaml
hgabka_http_cache:
    resource: '@HgabkaHttpCacheBundle/config/routes.php'
    prefix: /admin
# sonata_admin.yaml: dashboard.blocks: [{ type: hgabka_http_cache.block.purge, position: top }]
#                    sonata_block.blocks: hgabka_http_cache.block.purge: { contexts: [admin] }
# security.yaml: az adminok kapják meg a ROLE_HTTP_CACHE_PURGE szerepkört
```

## Tudnivalók

- Minden válasz tárolódik, amit az alkalmazás maga `public`-nak jelöl (a `public` ezt jelenti).
- A cache-ből kiszolgált válaszok nem küldenek sütit, és az alkalmazásban semmi nem fut le hozzájuk.
- A konzol (cron) felhasználónak törölnie kell tudnia a `var/cache/<env>/http_cache` fájljait.
- A DQL/SQL tömeges utasításokat nem látja: utánuk `CachePurgerInterface::purgeAll()` kell.

## Változások

### 8.10.0
- Első kiadás.
