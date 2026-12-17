<?php

/*
 * Copyright (c) Patrick Morpey
 *
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Medas\Cache\Exceptions;

use Medas\Core\Exceptions\BaseException;

class CacheTypeNotSupported extends BaseException
{
    public function __construct(string $type)
    {
        parent::__construct($type);
    }

    public function pattern(): string
    {
        return 'cache type %s is not supported';
    }
}
