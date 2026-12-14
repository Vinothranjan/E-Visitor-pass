<?php
declare(strict_types=1);

namespace Cvms\Core;

use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Non-webroot secure document vault & RBAC file streaming handler (M-5, M-17, M-18, M-28).
 */
final class DocumentVault
{
    private const MIME_TO_EXT = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'application/pdf' => 'pdf',
    ];

    public function __construct(
        private Database $db,
        private string $vaultRoot,
        private int $maxBytes = 5242880,
        private array $allowedMimes = ['image/jpeg', 'image/png', 'application/pdf'],
        private ?string $stagingRoot = null
    ) {
        if ($this->stagingRoot === null) {
            $this->stagingRoot = dirname(rtrim($this->vaultRoot, '/\\')) . DIRECTORY_SEPARATOR . 'staging';
        }
    }

    /**
     * Validates an uploaded file via magic bytes, size, and raster/PDF integrity,
     * moves/copies it into non-webroot vault storage, and inserts metadata into `documents`.
     */
    public function storeUploadedStaffDocument(
        array $uploadedFile,
        string $docTypeCode,
        ?string $uploadedByUserId = null,
        bool $isUploadedPhpFile = true
    ): string {
        $meta = $this->validateAndInspectUpload($uploadedFile, $isUploadedPhpFile);
        $docTypeId = $this->resolveDocTypeId($docTypeCode, ['STAFF', 'EMPLOYEE', 'POLICE', 'ANY']);
        $documentId = Security::uuidV4();

        [$relativePath, $absoluteTarget] = $this->allocateVaultTarget($documentId, $meta['ext']);

        $stored = $isUploadedPhpFile
            ? move_uploaded_file($meta['tmp_path'], $absoluteTarget)
            : copy($meta['tmp_path'], $absoluteTarget);

        if (!$stored) {
            throw new RuntimeException('Failed to store document inside secure vault.');
        }

        $sql = sprintf(
            'INSERT INTO documents (
                document_id, uploaded_by_user_id, doc_type_id, original_filename_sanitized,
                storage_relative_path, mime_type, file_size_bytes, sha256_checksum, verification_status, uploaded_at
            ) VALUES (%s, %s, :doc_type_id, :orig_name, :rel_path, :mime, :size, :sha256, \'PENDING\', :uploaded_at)',
            $this->db->castUuid(':doc_id'),
            $this->db->castUuid(':uid')
        );

        try {
            $stmt = $this->db->pdo()->prepare($sql);
            $stmt->execute([
                ':doc_id'      => $documentId,
                ':uid'         => $uploadedByUserId,
                ':doc_type_id' => $docTypeId,
                ':orig_name'   => $meta['orig_name_sanitized'],
                ':rel_path'    => $relativePath,
                ':mime'        => $meta['mime_type'],
                ':size'        => $meta['file_size_bytes'],
                ':sha256'      => $meta['sha256_checksum'],
                ':uploaded_at' => Security::utcNow(),
            ]);
        } catch (\Throwable $e) {
            @unlink($absoluteTarget);
            throw $e;
        }

        return $documentId;
    }

    /**
     * Stages a visitor supporting document outside public webroot prior to OCR & final submit (M-5).
     */
    public function stageVisitorDocument(
        array $uploadedFile,
        string $docTypeCode,
        bool $isUploadedPhpFile = true
    ): array {
        $meta = $this->validateAndInspectUpload($uploadedFile, $isUploadedPhpFile);
        $docTypeId = $this->resolveDocTypeId($docTypeCode, ['VISITOR', 'ANY']);
        $stagedToken = bin2hex(random_bytes(16));

        $stagingDir = rtrim((string) $this->stagingRoot, '/\\');
        if (!is_dir($stagingDir) && !mkdir($stagingDir, 0750, true) && !is_dir($stagingDir)) {
            throw new RuntimeException('Unable to initialize secure document staging directory.');
        }

        $stagedPath = $stagingDir . DIRECTORY_SEPARATOR . $stagedToken . '.' . $meta['ext'];
        $stored = $isUploadedPhpFile
            ? move_uploaded_file($meta['tmp_path'], $stagedPath)
            : copy($meta['tmp_path'], $stagedPath);

        if (!$stored) {
            throw new RuntimeException('Failed to stage uploaded document.');
        }

        return [
            'staged_token'                => $stagedToken,
            'doc_type_id'                 => $docTypeId,
            'doc_type_code'               => $docTypeCode,
            'original_filename_sanitized' => $meta['orig_name_sanitized'],
            'mime_type'                   => $meta['mime_type'],
            'ext'                         => $meta['ext'],
            'file_size_bytes'             => $meta['file_size_bytes'],
            'sha256_checksum'             => $meta['sha256_checksum'],
            'staging_absolute_path'       => $stagedPath,
        ];
    }

    /**
     * Commits a staged visitor document into permanent non-webroot vault storage and inserts `documents`.
     */
    public function commitStagedVisitorDocument(array $stagedInfo, string $applicationId, string $personId): string
    {
        $stagedPath = (string) ($stagedInfo['staging_absolute_path'] ?? '');
        if ($stagedPath === '' || !is_file($stagedPath)) {
            throw new InvalidArgumentException('Staged supporting document is no longer available. Please upload again.');
        }

        $actualHash = hash_file('sha256', $stagedPath);
        if (!is_string($actualHash) || !hash_equals((string) $stagedInfo['sha256_checksum'], $actualHash)) {
            throw new RuntimeException('Staged document integrity verification failed.');
        }

        $documentId = Security::uuidV4();
        [$relativePath, $absoluteTarget] = $this->allocateVaultTarget($documentId, (string) $stagedInfo['ext']);

        if (!@rename($stagedPath, $absoluteTarget)) {
            if (!@copy($stagedPath, $absoluteTarget)) {
                throw new RuntimeException('Failed to move staged document into permanent vault.');
            }
            @unlink($stagedPath);
        }

        $sql = sprintf(
            'INSERT INTO documents (
                document_id, application_id, person_id, doc_type_id, original_filename_sanitized,
                storage_relative_path, mime_type, file_size_bytes, sha256_checksum, verification_status, uploaded_at
            ) VALUES (%s, %s, %s, :doc_type_id, :orig_name, :rel_path, :mime, :size, :sha256, \'PENDING\', :uploaded_at)',
            $this->db->castUuid(':doc_id'),
            $this->db->castUuid(':app_id'),
            $this->db->castUuid(':person_id')
        );

        try {
            $stmt = $this->db->pdo()->prepare($sql);
            $stmt->execute([
                ':doc_id'      => $documentId,
                ':app_id'      => $applicationId,
                ':person_id'   => $personId,
                ':doc_type_id' => (int) $stagedInfo['doc_type_id'],
                ':orig_name'   => (string) $stagedInfo['original_filename_sanitized'],
                ':rel_path'    => $relativePath,
                ':mime'        => (string) $stagedInfo['mime_type'],
                ':size'        => (int) $stagedInfo['file_size_bytes'],
                ':sha256'      => (string) $stagedInfo['sha256_checksum'],
                ':uploaded_at' => Security::utcNow(),
            ]);
        } catch (\Throwable $e) {
            @unlink($absoluteTarget);
            throw $e;
        }

        return $documentId;
    }

    public function deleteStagedFile(string $stagedPath): void
    {
        if ($stagedPath !== '' && is_file($stagedPath)) {
            @unlink($stagedPath);
        }
    }

    /**
     * Verifies integrity, logs restricted document access in document_access_logs, and returns stream payload info.
     */
    public function prepareAuthorizedStream(string $documentId, string $actorUserId, string $action = 'VIEW_STREAM'): array
    {
        $sql = sprintf(
            'SELECT d.document_id, d.original_filename_sanitized, d.storage_relative_path,
                    d.mime_type, d.file_size_bytes, d.sha256_checksum, d.is_purged,
                    dt.doc_type_code, dt.display_name AS doc_type_name
             FROM documents d
             JOIN document_types dt ON dt.doc_type_id = d.doc_type_id
             WHERE d.document_id = %s',
            $this->db->castUuid(':doc_id')
        );
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([':doc_id' => $documentId]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$doc) {
            throw new InvalidArgumentException('Document not found.');
        }
        if (!empty($doc['is_purged'])) {
            throw new RuntimeException('Document binary has been purged under retention policy.');
        }

        $rel = str_replace(['..', '\\'], ['', '/'], (string) $doc['storage_relative_path']);
        $absPath = rtrim($this->vaultRoot, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($rel, '/'));
        if (!is_file($absPath) || !is_readable($absPath)) {
            throw new RuntimeException('Stored document file is missing from secure vault.');
        }

        $actualHash = hash_file('sha256', $absPath);
        if (!is_string($actualHash) || !hash_equals((string) $doc['sha256_checksum'], $actualHash)) {
            throw new RuntimeException('Document integrity checksum verification failed.');
        }

        $logSql = sprintf(
            'INSERT INTO document_access_logs (access_id, document_id, accessed_by_user_id, access_action, ip_address, accessed_at)
             VALUES (%s, %s, %s, :action, %s, :accessed_at)',
            $this->db->castUuid(':aid'),
            $this->db->castUuid(':doc_id'),
            $this->db->castUuid(':uid'),
            $this->db->castInet(':ip')
        );
        $logStmt = $this->db->pdo()->prepare($logSql);
        $logStmt->execute([
            ':aid'         => Security::uuidV4(),
            ':doc_id'      => $documentId,
            ':uid'         => $actorUserId,
            ':action'      => $action,
            ':ip'          => Security::clientIp(),
            ':accessed_at' => Security::utcNow(),
        ]);

        $doc['absolute_path'] = $absPath;
        return $doc;
    }

    private function validateAndInspectUpload(array $uploadedFile, bool $isUploadedPhpFile): array
    {
        $error = (int) ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException($this->uploadErrorMessage($error));
        }

        $tmpPath = (string) ($uploadedFile['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new InvalidArgumentException('Uploaded document file is missing.');
        }

        if ($isUploadedPhpFile && !is_uploaded_file($tmpPath)) {
            throw new InvalidArgumentException('Invalid file upload source.');
        }

        $size = (int) filesize($tmpPath);
        if ($size <= 0 || $size > $this->maxBytes) {
            $maxMb = round($this->maxBytes / 1048576, 1);
            throw new InvalidArgumentException("Document file size must be between 1 byte and {$maxMb} MB.");
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
        if (!in_array($detectedMime, $this->allowedMimes, true) || !isset(self::MIME_TO_EXT[$detectedMime])) {
            throw new InvalidArgumentException('Unsupported file type. Allowed formats: JPG, PNG, PDF.');
        }

        if (str_starts_with($detectedMime, 'image/')) {
            $imgInfo = @getimagesize($tmpPath);
            if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
                throw new InvalidArgumentException('Uploaded image file is corrupt or unreadable.');
            }
        } elseif ($detectedMime === 'application/pdf') {
            $head = file_get_contents($tmpPath, false, null, 0, 5);
            if ($head !== '%PDF-') {
                throw new InvalidArgumentException('Uploaded PDF file header is invalid.');
            }
        }

        $sha256 = hash_file('sha256', $tmpPath);
        if ($sha256 === false) {
            throw new RuntimeException('Failed to compute document checksum.');
        }

        $ext = self::MIME_TO_EXT[$detectedMime];
        $origName = basename((string) ($uploadedFile['name'] ?? ('document.' . $ext)));
        $origNameSanitized = mb_substr(preg_replace('/[^A-Za-z0-9._-]/', '_', $origName) ?? ('doc.' . $ext), 0, 200);

        return [
            'tmp_path'                => $tmpPath,
            'mime_type'               => $detectedMime,
            'ext'                     => $ext,
            'file_size_bytes'         => $size,
            'sha256_checksum'         => $sha256,
            'orig_name_sanitized'     => $origNameSanitized,
        ];
    }

    private function allocateVaultTarget(string $documentId, string $ext): array
    {
        $subDir = gmdate('Y') . DIRECTORY_SEPARATOR . gmdate('m');
        $targetDir = rtrim($this->vaultRoot, '/\\') . DIRECTORY_SEPARATOR . $subDir;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Unable to initialize secure document vault directory.');
        }
        $targetFilename = $documentId . '.' . $ext;
        $relativePath = str_replace('\\', '/', $subDir . '/' . $targetFilename);
        return [$relativePath, $targetDir . DIRECTORY_SEPARATOR . $targetFilename];
    }

    private function resolveDocTypeId(string $docTypeCode, array $allowedScopes = []): int
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT doc_type_id, doc_scope FROM document_types WHERE doc_type_code = :code AND is_active = TRUE'
        );
        $stmt->execute([':code' => $docTypeCode]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new InvalidArgumentException('Permitted document type is unavailable: ' . $docTypeCode);
        }
        if ($allowedScopes !== [] && !in_array((string) $row['doc_scope'], $allowedScopes, true)) {
            throw new InvalidArgumentException('Document type is not permitted in this workflow: ' . $docTypeCode);
        }
        return (int) $row['doc_type_id'];
    }

    private function uploadErrorMessage(int $errorCode): string
    {
        return match ($errorCode) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded document exceeds allowed maximum file size.',
            UPLOAD_ERR_PARTIAL   => 'Document upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_FILE   => 'Please attach the required supporting document.',
            default              => 'Document upload failed due to a server storage error.',
        };
    }
}
