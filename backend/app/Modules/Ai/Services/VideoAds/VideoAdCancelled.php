<?php

namespace App\Modules\Ai\Services\VideoAds;

use RuntimeException;

/**
 * Thrown inside the generator when the vendor pressed "Cancel render" meanwhile (the row
 * is already failed): stops the run before the usage row is written — no credit used.
 */
final class VideoAdCancelled extends RuntimeException {}
