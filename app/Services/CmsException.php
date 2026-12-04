<?php

namespace App\Services;

use RuntimeException;

/** Something the person using the CMS can act on. Its message is shown to them as it is. */
class CmsException extends RuntimeException {}
