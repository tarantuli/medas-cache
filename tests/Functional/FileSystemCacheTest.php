<?php

/*
 * Copyright (c) Patrick Morpey
 *
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Medas\CacheTest\Functional;

use Medas\Cache\FileSystemCache;

class FileSystemCacheTest extends BaseCacheTestClass
{
    protected function getCache(): FileSystemCache
    {
        $cache = new FileSystemCache(__DIR__ . '/../../var/cache');

        $cache->clear();

        return $cache;
    }
}
