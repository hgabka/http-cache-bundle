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

Előnézet, nem 200-as vagy nem GET válasz, bejelentkezett felhasználó oldala, függő flash üzenetet vagy a sessionben tárolt CSRF tokent használó oldal.

## Ürítés

A teljes cache ürül, ha tartalmi entitás változik (node, oldal, pagepart, menü, beállítás, média, SEO, fordítás és a `purge_on_change`), parancssorból (cron) mentve is. A `bin/console cache:clear` is üríti, ezért telepítéskor nincs vele külön teendő. Kézzel: `bin/console hgabka:http-cache:clear`, vagy az admin menü „Cache” csoportjában az „Oldal cache ürítése” linkkel (kikapcsolt cache mellett a menüpont nem jelenik meg):

```yaml
# config/routes.yaml
hgabka_http_cache:
    resource: '@HgabkaHttpCacheBundle/config/routes.php'
    prefix: /admin
# security.yaml: az adminok kapják meg a ROLE_HTTP_CACHE_PURGE szerepkört
```

## Értesítés külső rendszereknek

Ha az oldalt más is cache-eli vagy a tartalomból épít (CDN, külön frontend, keresőindex), a bundle a cache ürítése után aláírt POST kérést küld a megadott URL-ekre. Ehhez kell a `symfony/http-client`.

```yaml
hgabka_http_cache:
    notify:
        frontend:
            url: '%env(FRONTEND_HOOK_URL)%'
            secret: '%env(FRONTEND_HOOK_SECRET)%'
            timeout: 3            # másodperc, alapból 3
```

A kérés törzse JSON: `{"event": "content.changed", "all": true, "tags": [], "occurred_at": "..."}`. Fejlécek:

- `X-Hgabka-Timestamp`: unix idő
- `X-Hgabka-Signature`: `sha256=` + a `"<timestamp>.<törzs>"` HMAC-SHA256 értéke a cél titkával

A fogadónak ellenőriznie kell az aláírást, és elutasítani a régi időbélyegű kéréseket. Az értesítés a válasz elküldése után (`kernel.terminate`, konzolon `console.terminate`, workerben az üzenet után) megy ki, kérésenként egyszer, ezért a mentést nem lassítja. A nem elérhető cél csak naplóba kerül, újrapróbálkozás nincs. A payloadot a `NotificationPayloadEvent` listenerével lehet célonként átalakítani.

### A fogadó oldal (példa: Next.js)

A fogadónak ellenőriznie kell az aláírást és az időbélyeget (a régi kérés visszajátszása ellen). Egy Next.js route handler, amely a tartalom változásakor kiüríti a frontend cache-ét (`app/api/revalidate/route.ts`):

```ts
import { createHmac, timingSafeEqual } from 'node:crypto';
import { revalidatePath } from 'next/cache';

export async function POST(request: Request) {
    const body = await request.text();
    const timestamp = request.headers.get('x-hgabka-timestamp') ?? '';
    const signature = request.headers.get('x-hgabka-signature') ?? '';

    // a régi kérés nem játszható vissza
    if (Math.abs(Date.now() / 1000 - Number(timestamp)) > 300) {
        return new Response('stale', { status: 400 });
    }

    const expected = 'sha256=' + createHmac('sha256', process.env.REVALIDATE_SECRET!)
        .update(`${timestamp}.${body}`)
        .digest('hex');
    const given = Buffer.from(signature);
    const wanted = Buffer.from(expected);
    if (given.length !== wanted.length || !timingSafeEqual(given, wanted)) {
        return new Response('forbidden', { status: 403 });
    }

    // a payload: { event: 'content.changed', all: true, tags: [], occurred_at: '...' }
    revalidatePath('/', 'layout');

    return Response.json({ revalidated: true });
}
```

A `REVALIDATE_SECRET` ugyanaz, mint a `hgabka_http_cache.notify.<név>.secret`. A Symfony oldalon a konfiguráció: `url: 'https://pelda.hu/api/revalidate'`. Egy kérés egy teljes ürítést jelent (`all: true`), ezért az egész oldalt (`layout`) érdemes újragenerálni; ha célzott érvénytelenítés kell, a `NotificationPayloadEvent` listenerével a payload kiegészíthető az érintett útvonalakkal.

## Tudnivalók

- Minden válasz tárolódik, amit az alkalmazás maga `public`-nak jelöl (a `public` ezt jelenti).
- A cache-ből kiszolgált válaszok nem küldenek sütit, és az alkalmazásban semmi nem fut le hozzájuk.
- A konzol (cron) felhasználónak törölnie kell tudnia a `var/cache/<env>/http_cache` fájljait.
- A DQL/SQL tömeges utasításokat nem látja: utánuk `CachePurgerInterface::purgeAll()` kell.

## Változások

### 8.10.0
- Első kiadás.

### 8.11.0
- Az admin gomb helyett „Cache” csoport a bal oldali menüben. A `hgabka_http_cache.block.purge` blokk megszűnt: a `sonata_admin.yaml`-ból törölni kell.
- Javítás: ha a látogató sessionjében egy másik (pl. admin) űrlap CSRF tokenje volt, egyik oldal sem került a cache-be. Most csak a tokent ténylegesen használó oldal marad ki.

### 8.11.1
- A `cache:clear` a HTTP cache-t is üríti (eddig megmaradt, helyben frissített szerveren telepítés után a régi oldalak látszottak).

### 8.12.0
- Új: `notify` beállítás, aláírt webhook a cache ürítése után. Az értesítés kérésenként egyszer megy ki, a válasz elküldése után, a mentést nem lassítja, a nem elérhető cél csak naplóba kerül. Lásd: „Értesítés külső rendszereknek”. Ehhez kell a `symfony/http-client`; `notify` nélkül semmi nem változik.
- Új: `NotificationPayloadEvent`, amellyel a payload célonként átalakítható.

## 8.12.1

- README: példa az értesítés fogadójára (Next.js route handler aláírás- és időbélyeg-ellenőrzéssel).

## Következő kiadás

- Új: `CacheHeaderListener::MAX_AGE_CAP` (`_http_cache_max_age_cap` kérésattribútum, másodperc): ha az oldal tartalma magától megváltozik (pl. időzített pagepart), az oldal ennél tovább nem tárolódik; 0 esetén nem tárolódik. A megadott `s-maxage`-et csak csökkenti.
