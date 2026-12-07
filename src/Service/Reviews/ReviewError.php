<?php
declare(strict_types=1);

namespace App\Service\Reviews;

use RuntimeException;

/**
 * A review step cannot be taken as asked; the message is for the person.
 */
class ReviewError extends RuntimeException
{
}
