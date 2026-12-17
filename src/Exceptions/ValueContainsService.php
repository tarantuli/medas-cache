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

class ValueContainsService extends BaseException
{
    public function __construct(string|array $key, object $service)
    {
        parent::__construct(
            is_string($key) ? $key : '[' . implode(' | ', $key) . ']',
            $service::class
        );
    }

    public function pattern(): string
    {
        return 'value to store for key %s contains a Service object %s';
    }
}
