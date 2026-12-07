<?php
declare(strict_types=1);

namespace App\Service\Assistant;

use RuntimeException;

/**
 * A proposal item cannot be decided as asked; the message is for the person.
 */
class ProposalError extends RuntimeException
{
}
