<?php

declare(strict_types=1);

/**
 * campus_events_convert2news comes with ABSOLUTELY NO WARRANTY
 * See the GNU GeneralPublic License for more details.
 * https://www.gnu.org/licenses/gpl-2.0
 *
 * Copyright (C) 2026 Brain Appeal GmbH
 *
 * @copyright 2026 Brain Appeal GmbH (www.brain-appeal.com)
 * @license   GPL-2 (www.gnu.org/licenses/gpl-2.0)
 * @link      https://www.campus-events.com/
 */

namespace BrainAppeal\CampusEventsConvert2News\Updates;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Install\Attribute\UpgradeWizard;
use TYPO3\CMS\Install\Updates\DatabaseUpdatedPrerequisite;
use TYPO3\CMS\Install\Updates\UpgradeWizardInterface;

/**
 * Version 6.0.0 did not store the import source of converted news, so that every conversion created two new records for each
 * event. This wizard keeps one complete record per event, assigns the import source and marks the others as deleted.
 */
#[UpgradeWizard('txCampusEventsConvert2NewsRemoveDuplicateNews')]
final class RemoveDuplicateNewsUpdate implements UpgradeWizardInterface
{
    private const TABLE_NEWS = 'tx_news_domain_model_news';
    private const TABLE_CONFIGURATION = 'tx_campuseventsconnector_domain_model_convertconfiguration';

    public function __construct(private readonly ConnectionPool $connectionPool) {}

    public function getTitle(): string
    {
        return 'EXT:campus_events_convert2news: Remove duplicate news of converted events';
    }

    public function getDescription(): string
    {
        [$sourceByNewsUid, $duplicateNewsUids] = $this->findChanges();
        return sprintf(
            'Version 6.0.0 created new news records on every conversion instead of updating the existing ones. This wizard keeps '
            . 'the latest complete record per event in the target folder of the convert configuration (preferably a translated one) '
            . 'and marks its duplicates including their translations as deleted. News in other folders are not changed. Records to keep: %d, records to delete: %d.',
            count($sourceByNewsUid),
            count($duplicateNewsUids)
        );
    }

    public function getPrerequisites(): array
    {
        return [
            DatabaseUpdatedPrerequisite::class,
        ];
    }

    public function updateNecessary(): bool
    {
        return $this->findChanges() !== [[], []];
    }

    public function executeUpdate(): bool
    {
        [$sourceByNewsUid, $duplicateNewsUids] = $this->findChanges();
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NEWS);
        foreach ($sourceByNewsUid as $newsUid => $importSource) {
            $connection->update(self::TABLE_NEWS, ['ce_import_source' => $importSource], ['uid' => $newsUid]);
        }
        foreach (array_chunk($duplicateNewsUids, 500) as $uids) {
            $this->markAsDeleted(self::TABLE_NEWS, 'uid', $uids);
            $this->markAsDeleted('sys_file_reference', 'uid_foreign', $uids, ['tablenames' => self::TABLE_NEWS]);
        }
        return true;
    }

    /**
     * @return array{0: array<int, string>, 1: int[]} The import source by uid of the news to keep and the uids of the duplicates
     */
    private function findChanges(): array
    {
        $sourceByNewsUid = [];
        $duplicateNewsUids = [];
        foreach ($this->findTargetPidByImportSource() as $importSource => $targetPid) {
            $newsUidByEvent = [];
            $incompleteNews = [];
            $translationUidsByParent = $this->findTranslationUidsByParent($targetPid);
            $convertedNews = $this->findConvertedNews($targetPid);
            // The sorting is stable: records with an import source first, then translated records, then the latest records
            usort($convertedNews, static fn(array $a, array $b): int => [(string)$b['ce_import_source'] !== '', isset($translationUidsByParent[$b['uid']])]
                <=> [(string)$a['ce_import_source'] !== '', isset($translationUidsByParent[$a['uid']])]);
            foreach ($convertedNews as $news) {
                $newsUid = (int)$news['uid'];
                $eventUid = (int)$news['ce_import_id'];
                if ($news['ce_import_source'] === $importSource) {
                    $newsUidByEvent[$eventUid] ??= $newsUid;
                } elseif ((string)$news['ce_import_source'] !== '') {
                    // The record belongs to another configuration
                    continue;
                } elseif ($news['import_source'] === $importSource) {
                    if (isset($newsUidByEvent[$eventUid])) {
                        $duplicateNewsUids[$newsUid] = $newsUid;
                    } else {
                        $newsUidByEvent[$eventUid] = $newsUid;
                        $sourceByNewsUid[$newsUid] = $importSource;
                    }
                } elseif ((string)$news['import_source'] === '') {
                    $incompleteNews[$newsUid] = $eventUid;
                }
            }
            // The records created first only contain a few fields; never delete them, if there is no complete record
            foreach ($incompleteNews as $newsUid => $eventUid) {
                if (isset($newsUidByEvent[$eventUid])) {
                    $duplicateNewsUids[$newsUid] = $newsUid;
                }
            }
            foreach (array_intersect_key($translationUidsByParent, $duplicateNewsUids) as $translationUids) {
                foreach ($translationUids as $translationUid) {
                    $duplicateNewsUids[$translationUid] = $translationUid;
                }
            }
        }
        return [$sourceByNewsUid, array_values($duplicateNewsUids)];
    }

    /**
     * @return array<string, int>
     */
    private function findTargetPidByImportSource(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_CONFIGURATION);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder->select('uid', 'target_pid')
            ->from(self::TABLE_CONFIGURATION)
            ->where($queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $targetPidByImportSource = [];
        foreach ($rows as $row) {
            $targetPidByImportSource[self::TABLE_CONFIGURATION . ':' . $row['uid']] = (int)$row['target_pid'];
        }
        return $targetPidByImportSource;
    }

    /**
     * Translations are created by copying the original record including its import fields
     *
     * @return array<int, int[]>
     */
    private function findTranslationUidsByParent(int $pid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NEWS);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder->select('uid', 'l10n_parent')
            ->from(self::TABLE_NEWS)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->gt('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->gt('l10n_parent', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchAllAssociative();
        $translationUidsByParent = [];
        foreach ($rows as $row) {
            $translationUidsByParent[(int)$row['l10n_parent']][] = (int)$row['uid'];
        }
        return $translationUidsByParent;
    }

    /**
     * Returns the converted news of the given page without translations, the latest records first
     *
     * @return list<array<string, mixed>>
     */
    private function findConvertedNews(int $pid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NEWS);
        $queryBuilder->getRestrictions()->removeAll();
        return $queryBuilder->select('uid', 'ce_import_id', 'ce_import_source', 'import_source')
            ->from(self::TABLE_NEWS)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->gt('ce_import_id', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('uid', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @param int[] $uids
     * @param array<string, string> $additionalConditions
     */
    private function markAsDeleted(string $table, string $field, array $uids, array $additionalConditions = []): void
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder->update($table)
            ->set('deleted', 1)
            ->set('tstamp', time())
            ->where($queryBuilder->expr()->in($field, $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)));
        foreach ($additionalConditions as $conditionField => $value) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq($conditionField, $queryBuilder->createNamedParameter($value)));
        }
        $queryBuilder->executeStatement();
    }
}
