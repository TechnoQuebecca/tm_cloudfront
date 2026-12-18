<?php

namespace Toumoro\TmCloudfront\Tests\Functional\Log;

use Aws\CloudFront\CloudFrontClient;
use Aws\CloudFront\Exception\CloudFrontException;
use Aws\Command;
use Aws\MockHandler;
use Aws\Result;
use PHPUnit\Framework\Attributes\Test;
use Toumoro\TmCloudfront\Cache\CloudFrontCacheManager;
use Toumoro\TmCloudfront\Task\ClearTask;
use Toumoro\TmCloudfront\Tests\Functional\Fixtures\Log\CollectingLogWriter;
use TYPO3\CMS\Core\Log\LogLevel;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\SysLog\Type as SystemLogType;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Logging goes through the TYPO3 logger (info and error levels), whose writers
 * are configured per level under LOG.Toumoro.TmCloudfront.
 * - disableLog = 1 keeps its historical meaning: nothing is logged at all.
 * - Without a project configuration, every entry goes to sys_log as before.
 */
class LoggingTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'toumoro/tm-cloudfront',
        'typo3/cms-scheduler',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../DataSet/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../DataSet/sys_file_storage.csv');
        $this->setUpBackendUser(1);

        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['tm_cloudfront']['cloudfront'] = [
            'distributionIds' => '{"cdn.example.com":"CDNCDNCDNCDN"}',
            'mode' => 'live',
            'region' => 'us-east-1',
            'apikey' => 'AAAAAAAAAAAAAAA',
            'apisecret' => 'AAAAAAAAAAAAAAA',
            'version' => 'latest',
            'disableLog' => 0,
        ];
        CollectingLogWriter::$records = [];
        $this->resetLoggers();
    }

    #[Test]
    public function disableLogSilencesEveryLoggerIncludingErrors(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['tm_cloudfront']['cloudfront']['disableLog'] = 1;
        $this->configureProjectWriters([LogLevel::INFO => [CollectingLogWriter::class => []]]);

        $this->fileModWith($this->failingClient());

        self::assertCount(0, CollectingLogWriter::$records, 'disableLog must silence every logger, errors included.');
        self::assertCount(0, $this->getAllRecords('sys_log'), 'disableLog must keep sys_log empty.');
    }

    #[Test]
    public function defaultConfigurationWritesInfoAndErrorsToSysLog(): void
    {
        $this->fileModWith($this->failingClient());

        $rows = $this->extensionSysLogRows();
        $errors = array_values(array_filter($rows, static fn(array $row): bool => (int)$row['error'] === SystemLogErrorClassification::SYSTEM_ERROR));
        $infos = array_values(array_filter($rows, static fn(array $row): bool => (int)$row['error'] === SystemLogErrorClassification::MESSAGE));

        self::assertCount(1, $errors, 'A failed invalidation must be written to sys_log as an error.');
        self::assertStringContainsString('CDNCDNCDNCDN', $errors[0]['details']);
        self::assertStringContainsString('InvalidClientTokenId', $errors[0]['details']);
        self::assertSame(1, (int)$errors[0]['userid'], 'The backend user stays recorded, as with writelog().');
        self::assertNotEmpty($infos, 'Informational entries keep going to sys_log by default.');
        self::assertStringContainsString('fileMod', $infos[0]['details']);
    }

    #[Test]
    public function defaultConfigurationLogsErrorsWithoutBackendUser(): void
    {
        unset($GLOBALS['BE_USER']);

        $this->fileModWith($this->failingClient());

        $errors = array_values(array_filter(
            $this->extensionSysLogRows(),
            static fn(array $row): bool => (int)$row['error'] === SystemLogErrorClassification::SYSTEM_ERROR
        ));
        self::assertCount(1, $errors, 'A failed invalidation must be logged in CLI and scheduler contexts too.');
        self::assertSame(0, (int)$errors[0]['userid']);
    }

    #[Test]
    public function projectWritersReplaceTheDefaultAndReceiveEachLevel(): void
    {
        $this->configureProjectWriters([LogLevel::ERROR => [CollectingLogWriter::class => []]]);

        $this->fileModWith($this->failingClient());

        self::assertCount(1, CollectingLogWriter::$records, 'Only the error reaches an ERROR writer.');
        $record = CollectingLogWriter::$records[0];
        self::assertSame(LogLevel::ERROR, $record->getLevel());
        self::assertStringContainsString('CDNCDNCDNCDN', $record->getMessage());
        self::assertStringContainsString('InvalidClientTokenId', $record->getMessage());
        self::assertCount(0, $this->getAllRecords('sys_log'), 'A project configuration replaces the sys_log default.');
    }

    #[Test]
    public function projectInfoWriterReceivesInformationalEntries(): void
    {
        $this->configureProjectWriters([LogLevel::INFO => [CollectingLogWriter::class => []]]);

        $this->fileModWith($this->succeedingClient());

        $levels = array_unique(array_map(static fn($record) => $record->getLevel(), CollectingLogWriter::$records));
        self::assertSame([LogLevel::INFO], array_values($levels));
        self::assertStringContainsString('fileMod', CollectingLogWriter::$records[0]->getMessage());
    }

    #[Test]
    public function failedScheduledInvalidationIsLoggedAsErrorAndKeptInQueue(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../DataSet/tx_tmcloudfront_domain_model_invalidation.csv');
        // The queue fixture holds one path for this distribution
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['tm_cloudfront']['cloudfront']['distributionIds'] = '{"www.example.com":"WWWWWWWWW"}';
        $task = GeneralUtility::makeInstance(ClearTask::class);
        $task->setExtConf();
        $task->setCloudfrontClient($this->failingClient());

        ob_start();
        $task->execute();
        ob_end_clean();

        $errors = array_values(array_filter(
            $this->extensionSysLogRows(),
            static fn(array $row): bool => (int)$row['error'] === SystemLogErrorClassification::SYSTEM_ERROR
        ));
        self::assertCount(1, $errors, 'A failed scheduled invalidation must be written to sys_log as an error.');
        self::assertStringContainsString('WWWWWWWWW', $errors[0]['details']);
        self::assertStringContainsString('InvalidClientTokenId', $errors[0]['details']);
        self::assertNotEmpty($this->getAllRecords('tx_tmcloudfront_domain_model_invalidation'), 'Failed paths must stay in the queue.');
    }

    private function fileModWith(CloudFrontClient $client): void
    {
        $file = $this->createTestFile();
        GeneralUtility::addInstance(CloudFrontClient::class, $client);
        GeneralUtility::makeInstance(CloudFrontCacheManager::class)->fileMod($file);
    }

    private function configureProjectWriters(array $writerConfiguration): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LOG']['Toumoro']['TmCloudfront']['writerConfiguration'] = $writerConfiguration;
        $this->resetLoggers();
    }

    private function resetLoggers(): void
    {
        GeneralUtility::makeInstance(LogManager::class)->reset();
    }

    private function createTestFile(): File
    {
        $storage = GeneralUtility::makeInstance(ResourceFactory::class)->getStorageObject(1);
        $tempFileName = tempnam(sys_get_temp_dir(), 'test-file');
        file_put_contents($tempFileName, 'test content');
        $file = $storage->addFile($tempFileName, $storage->getRootLevelFolder(), 'test-' . uniqid() . '.txt');
        // Entries written while creating the file are not under test
        GeneralUtility::makeInstance(\TYPO3\CMS\Core\Database\ConnectionPool::class)
            ->getConnectionForTable('sys_log')->truncate('sys_log');
        CollectingLogWriter::$records = [];
        return $file;
    }

    private function failingClient(): CloudFrontClient
    {
        return $this->client(new MockHandler([
            new CloudFrontException(
                'The security token included in the request is invalid.',
                new Command('CreateInvalidation'),
                ['code' => 'InvalidClientTokenId']
            ),
        ]));
    }

    private function succeedingClient(): CloudFrontClient
    {
        return $this->client(new MockHandler([new Result(['Invalidation' => ['Id' => 'ID1']])]));
    }

    private function client(MockHandler $handler): CloudFrontClient
    {
        return new CloudFrontClient([
            'version' => 'latest',
            'region' => 'us-east-1',
            'credentials' => ['key' => 'AAAAAAAAAAAAAAA', 'secret' => 'AAAAAAAAAAAAAAA'],
            'handler' => $handler,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extensionSysLogRows(): array
    {
        return array_values(array_filter(
            $this->getAllRecords('sys_log'),
            static fn(array $row): bool => (int)$row['type'] === SystemLogType::EXTENSION
                && str_contains((string)$row['log_data'], 'tm_cloudfront')
        ));
    }
}
