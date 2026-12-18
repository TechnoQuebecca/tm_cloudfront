<?php

namespace Toumoro\TmCloudfront\Log\Writer;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Log\LogLevel;
use TYPO3\CMS\Core\Log\LogRecord;
use TYPO3\CMS\Core\Log\Writer\AbstractWriter;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\SysLog\Type as SystemLogType;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Writes log records to sys_log in the same shape as BackendUserAuthentication::writelog()
 * (type "extension", details, error classification), so they stay readable in the
 * backend Log module. Works without a backend user (CLI, scheduler).
 */
class SysLogWriter extends AbstractWriter
{
    public function writeLog(LogRecord $record)
    {
        $level = LogLevel::normalizeLevel($record->getLevel());
        $error = match (true) {
            $level <= LogLevel::normalizeLevel(LogLevel::ERROR) => SystemLogErrorClassification::SYSTEM_ERROR,
            $level <= LogLevel::normalizeLevel(LogLevel::WARNING) => SystemLogErrorClassification::WARNING,
            default => SystemLogErrorClassification::MESSAGE,
        };
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        $data = $record->getData();

        GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('sys_log')
            ->insert(
                'sys_log',
                [
                    'userid' => $backendUser instanceof BackendUserAuthentication ? (int)($backendUser->user['uid'] ?? 0) : 0,
                    'type' => SystemLogType::EXTENSION,
                    'channel' => SystemLogType::toChannel(SystemLogType::EXTENSION),
                    'level' => $record->getLevel(),
                    'action' => 0,
                    'error' => $error,
                    'details' => $record->getMessage(),
                    'log_data' => empty($data) ? '' : json_encode($data),
                    'IP' => (string)GeneralUtility::getIndpEnv('REMOTE_ADDR'),
                    'tstamp' => $GLOBALS['EXEC_TIME'] ?? time(),
                    'event_pid' => -1,
                    'workspace' => $backendUser instanceof BackendUserAuthentication ? (int)$backendUser->workspace : 0,
                ],
                [
                    Connection::PARAM_INT,
                    Connection::PARAM_INT,
                    Connection::PARAM_STR,
                    Connection::PARAM_STR,
                    Connection::PARAM_INT,
                    Connection::PARAM_INT,
                    Connection::PARAM_STR,
                    Connection::PARAM_STR,
                    Connection::PARAM_STR,
                    Connection::PARAM_INT,
                    Connection::PARAM_INT,
                    Connection::PARAM_INT,
                ]
            );

        return $this;
    }
}
