<?php

namespace Toumoro\TmCloudfront\Log;

use Aws\Exception\AwsException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Log\LogLevel;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Logging through the TYPO3 logger. Writers are configured per level under
 * $GLOBALS['TYPO3_CONF_VARS']['LOG']['Toumoro']['TmCloudfront']['writerConfiguration'];
 * the default (ext_localconf.php) sends everything to sys_log.
 * The disableLog option silences every entry, errors included.
 */
trait LoggerTrait
{
    protected function logInfo(string $message): void
    {
        $this->writeTmCloudfrontLog(LogLevel::INFO, $message);
    }

    protected function logError(string $message, ?\Throwable $exception = null): void
    {
        if ($exception !== null) {
            $message .= ': ' . $exception->getMessage();
            if ($exception instanceof AwsException && $exception->getAwsErrorCode()) {
                $message .= ' [' . $exception->getAwsErrorCode() . ']';
            }
        }
        $this->writeTmCloudfrontLog(LogLevel::ERROR, $message);
    }

    private function writeTmCloudfrontLog(string $level, string $message): void
    {
        if ($this->isTmCloudfrontLogDisabled()) {
            return;
        }
        GeneralUtility::makeInstance(LogManager::class)
            ->getLogger(static::class)
            ->log($level, $message, ['ext' => 'tm_cloudfront']);
    }

    private function isTmCloudfrontLogDisabled(): bool
    {
        $configuration = $this->cloudFrontConfiguration ?? [];
        if ($configuration === []) {
            try {
                $configuration = GeneralUtility::makeInstance(ExtensionConfiguration::class)
                    ->get('tm_cloudfront')['cloudfront'] ?? [];
            } catch (\Throwable) {
                $configuration = [];
            }
        }
        return !empty($configuration['disableLog']);
    }
}
