<?php

/**
 * Handler for Attachments.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

use GuzzleHttp\Client;

/**
 * Handles export and import of QBO Attachments.
 *
 * Attachments are special types that contain file data
 * and are linked to other types (Invoices, Bills, etc.).
 */
class AttachmentHandler extends TypeHandler
{
    protected const TYPE = 'Attachable';
    protected const DISPLAY_NAME = 'Attachments';
    protected const DEPENDS_ON = [
        'Invoice',
        'Bill',
        'Estimate',
        'SalesReceipt',
        'JournalEntry',
        'Payment',
        'Customer',
        'Vendor',
    ];

    /**
     * Maximum file size for upload (25MB).
     */
    protected const MAX_FILE_SIZE = 25 * 1024 * 1024;

    /**
     * Get the attachments directory.
     *
     * @return string The attachments directory path.
     */
    public function getAttachmentsDir(): string
    {
        $dir = $this->getExportDir() . '/attachments';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, TRUE);
        }
        return $dir;
    }

    /**
     * Export all attachments including downloading files.
     *
     * @param callable|null $progressCallback Optional callback for progress updates.
     * @return int The number of attachments exported.
     */
    public function export(?callable $progressCallback = NULL): int
    {
        $attachments = [];
        $count = 0;
        $attachmentsDir = $this->getAttachmentsDir();

        foreach ($this->client->queryAll($this->getType()) as $attachment) {
            $transformed = $this->transformForExport($attachment);

            // Download the file if it has a TempDownloadUri.
            if (isset($attachment['TempDownloadUri'])) {
                $localPath = $this->downloadAttachment($attachment, $attachmentsDir);
                if ($localPath !== NULL) {
                    $transformed['_local_file'] = basename($localPath);
                }
            }

            $attachments[] = $transformed;
            $count++;

            if ($progressCallback !== NULL && $count % 10 === 0) {
                $progressCallback($count);
            }
        }

        $this->saveExport($attachments);

        return $count;
    }

    /**
     * Download an attachment file.
     *
     * @param array $attachment The attachment data.
     * @param string $dir The directory to save to.
     * @return string|null The local file path or NULL on failure.
     */
    protected function downloadAttachment(array $attachment, string $dir): ?string
    {
        $downloadUri = $attachment['TempDownloadUri'] ?? NULL;
        if ($downloadUri === NULL) {
            return NULL;
        }

        $id = $attachment['Id'] ?? 'unknown';
        $fileName = $attachment['FileName'] ?? "attachment_{$id}";

        // Sanitize filename.
        $fileName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileName);
        $localPath = "{$dir}/{$id}_{$fileName}";

        try {
            $client = new Client(['timeout' => 60]);
            $response = $client->get($downloadUri, ['sink' => $localPath]);

            if ($response->getStatusCode() === 200 && file_exists($localPath)) {
                return $localPath;
            }
        }
        catch (\Exception $e) {
            // Log error but continue.
            error_log("Failed to download attachment {$id}: " . $e->getMessage());
        }

        return NULL;
    }

    /**
     * Get attachments linked to a specific QBO type.
     *
     * @param string $linkedType The QBO type (Invoice, Bill, etc.).
     * @param string $linkedId The ID.
     * @return array Attachments.
     */
    public function getByLinkedType(string $linkedType, string $linkedId): array
    {
        // Attachables use AttachableRef to link to other types.
        // Query all and filter in memory since the API doesn't support filtering by ref.
        $all = $this->queryAll();
        $linked = [];

        foreach ($all as $attachment) {
            if (!isset($attachment['AttachableRef'])) {
                continue;
            }

            foreach ($attachment['AttachableRef'] as $ref) {
                // QBO uses EntityRef here - this is QBO's field name.
                if (($ref['EntityRef']['type'] ?? '') === $linkedType &&
                    ($ref['EntityRef']['value'] ?? '') === $linkedId) {
                    $linked[] = $attachment;
                    break;
                }
            }
        }

        return $linked;
    }

    /**
     * Prepare attachment data for import.
     *
     * @param array $attachment The source attachment data.
     * @param array $idMaps Maps of old IDs to new IDs by type.
     * @return array The prepared attachment data.
     */
    public function prepareForImport(array $attachment, array $idMaps = []): array
    {
        $attachment = $this->removeSystemFields($attachment, [
            'TempDownloadUri',
            'Size',
            'ContentType',
        ]);

        // Update AttachableRef references (QBO's EntityRef field).
        if (isset($attachment['AttachableRef'])) {
            foreach ($attachment['AttachableRef'] as &$ref) {
                if (isset($ref['EntityRef'])) {
                    $refType = $ref['EntityRef']['type'] ?? '';
                    $refId = $ref['EntityRef']['value'] ?? '';

                    if (isset($idMaps[$refType][$refId])) {
                        $ref['EntityRef']['value'] = $idMaps[$refType][$refId];
                    }
                }
            }
        }

        return $attachment;
    }

    /**
     * Check if a file is within size limits.
     *
     * @param string $filePath The file path.
     * @return bool TRUE if the file is within limits.
     */
    public function isWithinSizeLimit(string $filePath): bool
    {
        return file_exists($filePath) && filesize($filePath) <= self::MAX_FILE_SIZE;
    }

    /**
     * Get export info including attachment count.
     *
     * @return array Export info.
     */
    public function getExportInfo(): array
    {
        $info = parent::getExportInfo();

        // Count downloaded files.
        $attachmentsDir = $this->getAttachmentsDir();
        if (is_dir($attachmentsDir)) {
            $files = glob("{$attachmentsDir}/*");
            $info['files_downloaded'] = count($files);
        }
        else {
            $info['files_downloaded'] = 0;
        }

        return $info;
    }
}
