# medas-cache

Part of the [Medas framework](https://github.com/tarantuli/medas-core).

## Description

Provides a unified caching abstraction with multiple backend implementations. All backends share the same `Cache` interface — `get()`, `set()`, `remove()`, and `contains()` — so the calling code is decoupled from the storage mechanism. Keys can be either a plain string or an array of parts that are joined with a null byte separator, making namespaced compound keys straightforward to compose.

Available backends:

| Class             | Backend                    | Notes                                                                                                                                     |
|-------------------|----------------------------|-------------------------------------------------------------------------------------------------------------------------------------------|
| `MemoryCache`     | PHP array (request-scoped) | Always available; used as a first-level layer inside `FileSystemCache` and `ApcuCache`                                                    |
| `FileSystemCache` | Local filesystem           | One file per entry in a SHA1-sharded directory layout; lock-free reads, atomic writes; pluggable serializer (defaults to `PhpSerializer`) |
| `ApcuCache`       | APCu shared memory         | Requires the `apcu` extension; namespaced via SHA1 prefix plus a generation that post-install renews                                      |
| `RedisCache`      | Redis                      | Requires the `redis` extension and a `\Redis` instance; namespaced via SHA1 prefix                                                        |

`KeyRegisterDecorator` wraps any `Cache & TransformsKeys` implementation and records every key it stores a value for in a JSON file (`key_index`), so you can see afterwards which keys a cache holds. The index is only written, not read back by code, and `remove()` leaves the key in it.

`CheckServices` wraps any `Cache` and refuses values that contain a service object, throwing `ValueContainsService`. The check is off until `serviceManagerIsInitialized()` is called; the project or development environment that wants the check calls it once the service manager is up.

All backends implement `Clearable` so the entire cache can be wiped with a single `clear()` call.

Values that implement `NotCacheable` are returned as usual but never stored: storing one deletes the entry for that key instead, so an older value isn't returned later. Only the value itself is checked, not the objects inside it.

`FileSystemCache` and `ApcuCache` keep every value they read or write in a `MemoryCache` for the rest of the request, so a key asked for several times per request is only read and unserialized once. A cache hit through `get()` costs a single read (one file read, or one `apcu_fetch`). `RedisCache` has no memory layer, but its `get()` also needs a single `GET`.

**`FileSystemCache` entries** — each entry is one file (`<base directory>/<a>/<b>/<rest of the SHA1 of the key>.entry`) with the expiry time (a timestamp, or `never`) on its first line, followed by the serialized value. Entries are read without locking. That's safe because they're written atomically: to a temporary file first, which is then renamed over the entry, so a reader always sees either the old or the new entry. On Windows, renaming over a file fails while another process has it open; the write is then retried for up to a second. Expired, unreadable, or corrupt entries count as missing and are rebuilt.

## Usage

### Package developer context

Register the package and choose a backend to inject:

```php
use Medas\Cache\CachePackage;
use Medas\Cache\FileSystemCache;
use Medas\Cache\ApcuCache;
use Medas\Cache\MemoryCache;
use Medas\Core\Attributes\Service;

// Register the package with the framework bootstrapper
CachePackage::instance();
```

**File system cache** — the most common choice for general-purpose caching:

```php
#[Service]
readonly class MyRepository
{
    private FileSystemCache $cache;

    public function __construct()
    {
        $this->cache = new FileSystemCache(baseDirectory: 'var/cache/my-repository');
    }

    public function findById(int $id): MyEntity
    {
        // The callable is only invoked on a cache miss; the result is stored and
        // returned on later calls within the TTL window.
        return $this->cache->get(
            key: ['entity', $id],
            getter: fn() => $this->loadFromDatabase($id),
            ttl: 3600,
        );
    }

    public function invalidate(int $id): void
    {
        $this->cache->remove(['entity', $id]);
    }
}
```

**APCu cache** — shared across requests within the same PHP process pool:

```php
use Medas\Cache\ApcuCache;

// The namespace is hashed internally, so any string is safe to use.
$cache = new ApcuCache(namespace: 'my-app');

$result = $cache->get(
    key: 'expensive-query',
    getter: fn() => runExpensiveQuery(),
    ttl: 300,
);
```

APCu memory belongs to the web server process, so a post-install script running on the command line can't clear it.
Instead, keys carry a generation kept in a marker file in `var/apcu-generations` (configurable through the third
constructor argument, `$generationDirectory`). That directory is registered in `var/dirs-to-clear`, so the
post-install script removes the marker; the next request then starts a new generation and no longer sees the old
entries, which APCu evicts when it needs the memory. `clear()` deletes all generations of the namespace from the
current process's APCu memory and removes the marker as well.

The constructor throws `CacheTypeNotSupported` when APCu can't be used in the current process. On the command line
APCu is usually disabled (`apc.enable_cli`), and even when enabled, a CLI process has its own, empty APCu memory. Use
`ApcuCache::isAvailable()` to fall back to another cache there, e.g. in `bootstrap.php`:

```php
$cache = ApcuCache::isAvailable()
    ? new ApcuCache('my-app')
    : new FileSystemCache(__DIR__ . '/var/cache');
```

**Redis cache** — for distributed or persistent caching across multiple servers:

```php
use Medas\Cache\RedisCache;

$redis = new \Redis();
$redis->connect('127.0.0.1', 6379);

$cache = new RedisCache(redis: $redis, namespace: 'my-app');

$cache->set(key: 'config', value: $configArray, ttl: 86400);
$config = $cache->get(key: 'config', getter: fn() => loadConfig(), ttl: 86400);
```

**Memory cache** — request-scoped, zero dependencies, useful in tests or as a short-circuit layer:

```php
use Medas\Cache\MemoryCache;

$cache = new MemoryCache();

$cache->set('greeting', 'hello', ttl: 60);

if ($cache->contains('greeting')) {
    echo $cache->get('greeting', fn() => 'fallback');
}
```

**KeyRegisterDecorator** — wraps any backend to maintain an enumerable key index:

```php
use Medas\Cache\FileSystemCache;
use Medas\Cache\KeyRegisterDecorator;

$inner = new FileSystemCache(baseDirectory: 'var/cache/products');
$cache = new KeyRegisterDecorator(cache: $inner, baseDirectory: 'var/cache/products');

// Keys are registered automatically on get() and set().
$cache->get(['product', 42], fn() => fetchProduct(42), ttl: 600);

// clear() wipes the key index and delegates to the inner cache's clear().
$cache->clear();
```

### Backend user context

Caches are typically wired up once during bootstrap and then consumed transparently through services. The most common interaction points are:

**Warming or invalidating a specific entry:**

```php
// Force-store a value regardless of whether it already exists
$cache->set(key: ['report', 'monthly', '2026-05'], value: $reportData, ttl: 86400);

// Remove a stale entry so the next request recomputes it
$cache->remove(['report', 'monthly', '2026-05']);

// Check presence without triggering a getter
if ($cache->contains(['report', 'monthly', '2026-05'])) {
    // serve from cache
}
```

**Clearing the entire cache** (e.g. after a deployment or data migration):

```php
// Works on all backends — MemoryCache, FileSystemCache, ApcuCache, RedisCache
$cache->clear();
```

For `FileSystemCache` (unless constructed with `clearCacheOnInstall: false`), each cache directory is registered under `var/dirs-to-clear`, so the post-install script empties all file caches at once without having to list them manually. `ApcuCache` registers its generation directory there in the same way.

After upgrading to this version, clear the file caches once: files in the previous format (a value file plus a `.ttl` file, and a `locks` directory) are no longer read.

## License

Copyright (c) Patrick Morpey

This package is licensed under the [Mozilla Public License 2.0](https://mozilla.org/MPL/2.0/); see the `LICENSE` file.
In short: you may use it in any project, commercial or otherwise. If you distribute modified versions of these files,
those files must stay under the MPL 2.0 with their copyright notices intact.
