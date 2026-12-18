<?php

namespace Toumoro\TmCloudfront\Tests\Functional\Fixtures\Log;

use TYPO3\CMS\Core\Log\LogRecord;
use TYPO3\CMS\Core\Log\Writer\AbstractWriter;

/**
 * Log writer for tests: keeps every record in memory.
 */
class CollectingLogWriter extends AbstractWriter
{
    /** @var LogRecord[] */
    public static array $records = [];

    public function writeLog(LogRecord $record)
    {
        self::$records[] = $record;
        return $this;
    }
}
