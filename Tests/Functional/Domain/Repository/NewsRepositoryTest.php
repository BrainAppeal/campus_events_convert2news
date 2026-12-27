<?php

declare(strict_types=1);

namespace BrainAppeal\CampusEventsConvert2News\Tests\Functional\Domain\Repository;

use BrainAppeal\CampusEventsConvert2News\Domain\Model\News;
use BrainAppeal\CampusEventsConvert2News\Domain\Repository\NewsRepository;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class NewsRepositoryTest extends FunctionalTestCase
{
    private const NEWS = 'tx_news_domain_model_news';
    private const SOURCE = 'tx_campuseventsconnector_domain_model_convertconfiguration:1';

    protected array $testExtensionsToLoad = [
        'georgringer/news',
        'brainappeal/campus_events_connector',
        'brainappeal/campus_events_convert2news',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.test/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->insert('pages', ['uid' => 19, 'title' => 'News', 'doktype' => 254]);
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')->insert('be_users', ['uid' => 1, 'username' => 'admin', 'admin' => 1]);
        $GLOBALS['BE_USER'] = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
    }

    public function testFindsNewsCreatedByDataHandler(): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([self::NEWS => ['NEW1' => [
            'pid' => 19,
            'title' => 'Event',
            'ce_import_source' => self::SOURCE,
            'ce_import_id' => 42,
        ]]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        $news = $this->get(NewsRepository::class)->findByImport(self::SOURCE, 42);
        self::assertInstanceOf(News::class, $news);
        self::assertSame((int)$dataHandler->substNEWwithIDs['NEW1'], $news->getUid());
        self::assertSame(self::SOURCE, $news->getCeImportSource());
    }

    public function testStoresImportSourceOfNewsCreatedByExtbase(): void
    {
        $repository = $this->get(NewsRepository::class);
        $news = $repository->createNewModelInstance(self::SOURCE, 43, 19);
        self::assertInstanceOf(News::class, $news);
        $news->setTitle('Event');
        $repository->add($news);
        $repository->persistAll();

        $connection = $this->get(ConnectionPool::class)->getConnectionForTable(self::NEWS);
        self::assertSame(1, $connection->count('*', self::NEWS, ['ce_import_source' => self::SOURCE, 'ce_import_id' => 43]));
    }
}
