<?php
declare(strict_types=1);

/** Throw from a job when retrying will not help. */
final class PermanentJobFailure extends RuntimeException
{
}
