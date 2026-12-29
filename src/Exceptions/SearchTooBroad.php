<?php

declare(strict_types=1);

namespace Filagora\Forums\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A post search that matched too much to list within its time limit (a very common word across
 * every forum, say). The message is safe to show the user; the host decides how to show it.
 */
final class SearchTooBroad extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('That search matches too many posts to list. Add another word, or narrow it to one forum or a period.', 0, $previous);
    }
}
