<?php

declare(strict_types=1);

namespace BrainAppeal\CampusEventsConvert2News\Tests\Functional\Updates;

use BrainAppeal\CampusEventsConvert2News\Updates\RemoveDuplicateNewsUpdate;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RemoveDuplicateNewsUpdateTest extends FunctionalTestCase
{
    private const NEWS = 'tx_news_domain_model_news';
    private const CONFIGURATION = 'tx_campuseventsconnector_domain_model_convertconfiguration';
    private const SOURCE = self::CONFIGURATION . ':1';

    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        'georgringer/news',
        'brainappeal/campus_events_connector',
        'brainappeal/campus_events_convert2news',
    ];

    public function testKeepsOneCompleteNewsPerEvent(): void
    {
        $pool = $this->get(ConnectionPool::class);
        $pool->getConnectionForTable(self::CONFIGURATION)->insert(self::CONFIGURATION, ['uid' => 1, 'pid' => 18, 'target_pid' => 19]);
        $news = [
            // Event 1: two conversions without import source, the latest complete record is kept
            1 => [19, 1, null, ''],
            2 => [19, 1, null, self::SOURCE],
            3 => [19, 1, null, ''],
            4 => [19, 1, null, self::SOURCE],
            // Event 2: a record with import source already exists
            5 => [19, 2, self::SOURCE, ''],
            6 => [19, 2, null, self::SOURCE],
            7 => [19, 2, null, ''],
            // Event 3: only an incomplete record
            8 => [19, 3, null, ''],
            // Other folder, other configuration, not converted
            9 => [23, 1, null, self::SOURCE],
            10 => [19, 1, self::CONFIGURATION . ':2', ''],
            11 => [19, 0, null, ''],
            // Event 4: the older record is kept, because it is translated (13)
            12 => [19, 4, null, self::SOURCE],
            13 => [19, 4, null, self::SOURCE, 12],
            14 => [19, 4, null, self::SOURCE],
            // Event 5: the duplicate is deleted together with its translation (17)
            15 => [19, 5, self::SOURCE, self::SOURCE],
            16 => [19, 5, null, self::SOURCE],
            17 => [19, 5, null, self::SOURCE, 16],
        ];
        foreach ($news as $uid => $data) {
            [$pid, $eventUid, $ceImportSource, $importSource] = $data;
            $parentUid = $data[4] ?? 0;
            $pool->getConnectionForTable(self::NEWS)->insert(self::NEWS, [
                'uid' => $uid,
                'pid' => $pid,
                'ce_import_id' => $eventUid,
                'ce_import_source' => $ceImportSource,
                'import_source' => $importSource,
                'sys_language_uid' => $parentUid > 0 ? 1 : 0,
                'l10n_parent' => $parentUid,
            ]);
            $pool->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
                'uid' => $uid,
                'uid_foreign' => $uid,
                'tablenames' => self::NEWS,
            ]);
        }

        $subject = new RemoveDuplicateNewsUpdate($pool);
        self::assertTrue($subject->updateNecessary());
        self::assertTrue($subject->executeUpdate());
        self::assertFalse($subject->updateNecessary());

        foreach ([self::NEWS, 'sys_file_reference'] as $table) {
            $connection = $pool->getConnectionForTable($table);
            $remaining = $connection->select(['uid'], $table, ['deleted' => 0], [], ['uid' => 'ASC'])->fetchFirstColumn();
            self::assertSame([4, 5, 8, 9, 10, 11, 12, 13, 15], array_map(intval(...), $remaining), $table);
        }
        $sources = $pool->getConnectionForTable(self::NEWS)
            ->select(['uid'], self::NEWS, ['deleted' => 0, 'ce_import_source' => self::SOURCE], [], ['uid' => 'ASC'])
            ->fetchFirstColumn();
        self::assertSame([4, 5, 12, 15], array_map(intval(...), $sources));
    }
}
