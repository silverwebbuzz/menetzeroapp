<?php

namespace App\Services\Bills;

use RuntimeException;

/** A bill could not be read. The message is safe to show the uploader. */
class BillExtractionException extends RuntimeException
{
}
