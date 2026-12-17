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

use Medas\Cache\ApcuCache;

class ApcuCacheTest extends BaseCacheTestClass
{
    protected function getCache(): ApcuCache
    {
        $cache = new ApcuCache(__CLASS__);

        $cache->clear();

        return $cache;
    }
}
