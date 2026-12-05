<?php

declare(strict_types=1);

namespace ThieleUndKlose\Autotranslate\Hooks;

use ThieleUndKlose\Autotranslate\Utility\Records;
use ThieleUndKlose\Autotranslate\Utility\TranslationHelper;
use ThieleUndKlose\Autotranslate\Utility\Translator;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\DataHandling\DataHandler as CoreDataHandler;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * DataHandler hooks for automatic translation
 */
final class DataHandler implements SingletonInterface
{
    private bool $suspended = false;

    /**
     * Records collected per DataHandler run, keyed by spl_object_id() of that run.
     *
     * @var array<int, list<array{status: string, table: string, uid: int|string, fields: array<string, mixed>}>>
     */
    private array $queuedRecords = [];

    private bool $processingQueue = false;

    /**
     * Collect records for automatic translation.
     *
     * Translation itself is deferred to processDatamap_afterAllOperations(): at this
     * point DataHandler has not run processRemapStack() yet, so translations that were
     * just created for a brand new relation still carry an unresolved "NEW..." pointer
     * in their transOrigPointerField. Acting now would not recognise them as existing
     * translations and would attach a second, duplicate child to the same record.
     *
     * @param array<string, mixed> $fields
     */
    public function processDatamap_afterDatabaseOperations(
        string $status,
        string $table,
        int|string $recordUid,
        array $fields,
        CoreDataHandler $parentObject
    ): void {
        if ($this->suspended || $this->processingQueue) {
            return;
        }

        if (!isset($GLOBALS['TCA'][$table]['columns']['autotranslate_languages'])
            && !in_array($table, TranslationHelper::additionalReferenceTables(), true)
        ) {
            return;
        }

        $this->queuedRecords[spl_object_id($parentObject)][] = [
            'status' => $status,
            'table' => $table,
            'uid' => $recordUid,
            'fields' => $fields,
        ];
    }

    /**
     * Translate the records collected for this DataHandler run.
     *
     * Runs after processRemapStack(), so every "NEW..." pointer is resolved and
     * existing translations are reliably detectable.
     */
    public function processDatamap_afterAllOperations(CoreDataHandler $parentObject): void
    {
        $queueKey = spl_object_id($parentObject);
        $queue = $this->queuedRecords[$queueKey] ?? [];
        unset($this->queuedRecords[$queueKey]);

        if ($queue === [] || $this->suspended || $this->processingQueue) {
            return;
        }

        $this->processingQueue = true;

        try {
            foreach ($queue as $record) {
                $this->translateRecord(
                    $record['status'],
                    $record['table'],
                    $record['uid'],
                    $record['fields'],
                    $parentObject
                );
            }
        } finally {
            $this->processingQueue = false;
        }
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function translateRecord(
        string $status,
        string $table,
        int|string $recordUid,
        array $fields,
        CoreDataHandler $parentObject
    ): void {
        $languageField = $GLOBALS['TCA'][$table]['ctrl']['languageField'] ?? 'sys_language_uid';
        $languageUid = isset($parentObject->datamap[$table][$recordUid][$languageField])
            ? (int)$parentObject->datamap[$table][$recordUid][$languageField]
            : null;

        // Skip auto translation if page created on root level
        if ($table === 'pages' && $status === 'new' && (int)($fields['pid'] ?? -1) === 0) {
            return;
        }

        // Replace real record uid if is new record
        if (isset($parentObject->substNEWwithIDs[$recordUid])) {
            $recordUid = $parentObject->substNEWwithIDs[$recordUid];
        }

        if (in_array($table, TranslationHelper::additionalReferenceTables(), true)) {
            $this->processReferenceTableSave($table, (int)$recordUid, $status, $fields, $parentObject);
            return;
        }

        if (!isset($GLOBALS['TCA'][$table]['columns']['autotranslate_languages'])) {
            return;
        }

        if ($languageUid && $languageUid > 0) {
            Records::updateRecord($table, (int)$recordUid, ['autotranslate_languages' => null], true);
            return;
        }

        $pageId = $this->getRecordPid($table, (int)$recordUid);
        if ($pageId === 0 && $table === 'pages') {
            $pageId = (int)$recordUid;
        }

        if (empty($pageId)) {
            return;
        }

        $translator = GeneralUtility::makeInstance(Translator::class, $pageId);

        try {
            if (in_array($table, TranslationHelper::tablesToTranslate(), true)) {
                $translator->translate(
                    $table,
                    (int)$recordUid,
                    $parentObject,
                    null,
                    Translator::TRANSLATE_MODE_BOTH,
                    $status,
                    $fields
                );
            }
        } catch (\Exception $e) {
            $this->reportTranslationError($e);
        }
    }

    /**
     * Handle direct saves on configured reference tables (e.g. sys_file_reference).
     *
     * @param array<string, mixed> $fields
     */
    private function processReferenceTableSave(
        string $referenceTable,
        int $referenceUid,
        string $status,
        array $fields,
        CoreDataHandler $parentObject
    ): void {
        $record = Records::getRecord($referenceTable, $referenceUid);
        if ($record === null) {
            return;
        }

        if ((int)($record['sys_language_uid'] ?? 0) > 0) {
            return;
        }

        $parentInfo = TranslationHelper::resolveReferenceParent($referenceTable, $record);
        if ($parentInfo === null) {
            return;
        }

        $pageId = $this->getRecordPid($parentInfo['table'], $parentInfo['uid']);
        if ($pageId === 0 && $parentInfo['table'] === 'pages') {
            $pageId = $parentInfo['uid'];
        }

        if ($pageId === 0) {
            return;
        }

        if (!TranslationHelper::isReferenceAutotranslateEnabled(
            $pageId,
            $parentInfo['table'],
            $referenceTable,
            $parentInfo['column']
        )) {
            return;
        }

        $translator = GeneralUtility::makeInstance(Translator::class, $pageId);

        try {
            $translator->translateReferenceRecord(
                $referenceTable,
                $referenceUid,
                $parentObject,
                $status,
                $fields
            );
        } catch (\Exception $e) {
            $this->reportTranslationError($e);
        }
    }

    /**
     * Session flash messages need a backend user session, which CLI runs
     * (scheduler, console commands, import scripts) do not have.
     */
    private function reportTranslationError(\Exception $e): void
    {
        GeneralUtility::makeInstance(LogManager::class)
            ->getLogger(self::class)
            ->warning('Error during translation: ' . $e->getMessage(), ['exception' => $e]);

        $flashMessage = GeneralUtility::makeInstance(
            FlashMessage::class,
            'Error during translation: ' . $e->getMessage(),
            'Translation Error',
            ContextualFeedbackSeverity::WARNING,
            !Environment::isCli()
        );
        GeneralUtility::makeInstance(FlashMessageService::class)
            ->getMessageQueueByIdentifier()
            ->addMessage($flashMessage);
    }

    /**
     * Get the PID of a record
     */
    private function getRecordPid(string $table, int $uid): int
    {
        $record = BackendUtility::getRecord($table, $uid, 'pid');
        return (int)($record['pid'] ?? 0);
    }

    /**
     * Dynamically enable or disable auto translation depending on command type.
     */
    public function processCmdmap(
        string $command,
        string $table,
        int|string $id,
        mixed $value,
        bool $commandIsProcessed,
        CoreDataHandler $dataHandler,
        mixed $pasteUpdate
    ): void {
        if ($command === 'copy') {
            $this->suspended = true;
        }
    }

    /**
     * Reenable auto translation if it has been suspended in processCmdmap() hook.
     */
    public function processCmdmap_postProcess(
        string $command,
        string $table,
        int|string $id,
        mixed $value,
        CoreDataHandler $dataHandler,
        mixed $pasteUpdate,
        mixed $pasteDatamap
    ): void {
        // Reset unconditionally: this hook is a singleton, so if a previous
        // "copy" aborted before its post-process ran, the suspended flag would
        // otherwise stay set and silently skip auto-translation for the rest of
        // the request.
        $this->suspended = false;
    }
}
