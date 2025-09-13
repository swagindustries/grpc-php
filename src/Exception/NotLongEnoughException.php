<?php

declare(strict_types=1);

/**
 * This file is a part of a nekland library.
 *
 * (c) Nekland <dev@nekland.fr>
 *
 * For the full license, take a look to the LICENSE file
 * on the root directory of this project
 */

namespace Grpc\Exception;

class NotLongEnoughException extends \InvalidArgumentException implements ExceptionInterface
{
}
