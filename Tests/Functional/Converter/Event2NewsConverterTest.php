<?php

declare(strict_types=1);

namespace BrainAppeal\CampusEventsConvert2News\Tests\Functional\Converter;

use BrainAppeal\CampusEventsConvert2News\Converter\Event2NewsConverter;
use BrainAppeal\CampusEventsConvert2News\Domain\Model\Convert2NewsConfiguration;
use BrainAppeal\CampusEventsConvert2News\Domain\Repository\Convert2NewsConfigurationRepository;
use TYPO3\CMS\Core\Cache\Backend\TransientMemoryBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class Event2NewsConverterTest extends FunctionalTestCase
{
    private const NEWS = 'tx_news_domain_model_news';
    private const EVENT = 'tx_campuseventsconnector_domain_model_event';
    private const CONFIGURATION = 'tx_campuseventsconnector_domain_model_convertconfiguration';

    protected array $testExtensionsToLoad = [
        'georgringer/news',
        'brainappeal/campus_events_connector',
        'brainappeal/campus_events_convert2news',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => ['caching' => ['cacheConfigurations' => ['pages' => [
            'backend' => TransientMemoryBackend::class,
            'options' => ['compression' => '__UNSET'],
        ]]]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.test/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->insert('pages', ['uid' => 18, 'title' => 'Events', 'doktype' => 254]);
        $this->insert('pages', ['uid' => 19, 'title' => 'News', 'doktype' => 254]);
        $this->insert('be_users', ['uid' => 1, 'username' => 'admin', 'admin' => 1]);
        $GLOBALS['BE_USER'] = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $this->insert(self::CONFIGURATION, ['uid' => 1, 'pid' => 18, 'target_pid' => 19, 'type' => 1]);
        foreach ([1 => 'Event A', 2 => 'Event B'] as $uid => $name) {
            $this->insert(self::EVENT, [
                'uid' => $uid,
                'pid' => 18,
                'name' => $name,
                'url' => 'https://example.test/' . $uid,
                'start_tstamp' => 1800000000,
                'end_tstamp' => 1800003600,
            ]);
        }
    }

    public function testRepeatedConversionUpdatesExistingNewsAndRemovesNewsOfDeletedEvents(): void
    {
        $this->convert();
        $newsUids = $this->findNews();
        self::assertSame(['Event A', 'Event B'], array_values($newsUids));

        $connection = $this->get(ConnectionPool::class)->getConnectionForTable(self::EVENT);
        $connection->update(self::EVENT, ['name' => 'Event A changed'], ['uid' => 1]);
        $this->convert();
        self::assertSame(array_keys($newsUids), array_keys($this->findNews()));
        self::assertSame(['Event A changed', 'Event B'], array_values($this->findNews()));

        [$uidOfEventA, $uidOfEventB] = array_keys($newsUids);
        $cache = $this->get(CacheManager::class)->getCache('pages');
        $cache->set('list', ['content'], ['tx_news_pid_19']);
        $cache->set('detailA', ['content'], ['tx_news_uid_' . $uidOfEventA]);
        $cache->set('detailB', ['content'], ['tx_news_uid_' . $uidOfEventB]);
        $cache->set('other', ['content'], ['pageId_1', 'tx_news_pid_20']);
        $connection->delete(self::EVENT, ['uid' => 2]);
        // Obsolete news are found by the time of the last conversion with an accuracy of one second
        $this->get(ConnectionPool::class)->getConnectionForTable(self::NEWS)
            ->executeStatement('UPDATE ' . self::NEWS . ' SET ce_imported_at = ce_imported_at - 10');
        $this->convert();
        self::assertSame(['Event A changed'], array_values($this->findNews()));
        self::assertSame(
            [false, false, false, true],
            array_map($cache->has(...), ['list', 'detailA', 'detailB', 'other'])
        );
    }

    private function convert(): void
    {
        $this->get(PersistenceManagerInterface::class)->clearState();
        $configurations = $this->get(Convert2NewsConfigurationRepository::class)->findActiveByPid(18);
        self::assertCount(1, $configurations);
        foreach ($configurations as $configuration) {
            self::assertInstanceOf(Convert2NewsConfiguration::class, $configuration);
            $this->get(Event2NewsConverter::class)->run($configuration);
        }
    }

    /**
     * @return array<int, string>
     */
    private function findNews(): array
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable(self::NEWS)
            ->select(['uid', 'title'], self::NEWS, ['deleted' => 0], [], ['title' => 'ASC'])
            ->fetchAllKeyValue();
    }

    /**
     * @param array<string, int|string> $data
     */
    private function insert(string $table, array $data): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable($table)->insert($table, $data);
    }
}
