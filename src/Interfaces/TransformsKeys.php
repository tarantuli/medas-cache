<?php

/*
 * Copyright (c) Patrick Morpey
 *
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Medas\Cache\Interfaces;

use Medas\Cache\KeyRegisterDecorator;

/**
 * A cache that can tell under which identifier it stores the entry for a key, so a key index can record where each
 * entry ended up.
 *
 * @see KeyRegisterDecorator
 */
interface TransformsKeys
{
    /**
     * @param string|string[] $key
     *
     * @return string The identifier the entry is stored under, e.g. the path of its file for `FileSystemCache`. For
     *                the other caches in this package, it's the normalised key: an array is joined with null bytes,
     *                and a prefix the backend adds is left out.
     */
    public function transformKey(array|string $key): string;
}
