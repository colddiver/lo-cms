<?php
declare(strict_types=1);

namespace App\Service\Assistant;

use RuntimeException;

/**
 * A tool cannot do what was asked; the message goes back to the model as the tool's result.
 */
class ToolError extends RuntimeException
{
}
