<?php
declare(strict_types=1);

namespace Cvms\Ocr;

use Cvms\Core\Database;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;

/**
 * Windows 11 / XAMPP safe Tesseract CLI OCR Adapter (M-25).
 * Invokes configured Tesseract executable via array-arg proc_open (zero shell injection).
 * Gracefully degrades to FAILED (manual entry ready) if Tesseract is unavailable.
 */
final class TesseractCliOcrAdapter implements OcrEngineInterface
{
    public function __construct(
        private Database $db,
        private SettingsRepository $settings,
        private AadhaarPrivacyParser $parser,
        private array $ocrConfig
    ) {
    }

    public function extract(string $filePath, string $mimeType, string $docTypeCode): OcrExtractionResult
    {
        $started = microtime(true);
        $engineName = 'TESSERACT_WIN';

        if (!is_file($filePath) || !is_readable($filePath)) {
            $this->logTelemetry('ERROR', 0, 'Staged document missing for OCR');
            return new OcrExtractionResult(
                ocrStatus: OcrExtractionResult::STATUS_FAILED,
                engineName: $engineName,
                errorMessage: 'Document unreadable for OCR; manual entry required.'
            );
        }

        if ($mimeType === 'application/pdf') {
            $this->logTelemetry('ERROR', 0, 'PDF rasterization not enabled; manual entry fallback');
            return new OcrExtractionResult(
                ocrStatus: OcrExtractionResult::STATUS_SKIPPED,
                engineName: $engineName,
                errorMessage: 'OCR text extraction applies to image uploads (JPG/PNG). Please enter fields manually for PDF files.'
            );
        }

        $bin = $this->resolveExecutable();
        if ($bin === null) {
            $this->logTelemetry('UNAVAILABLE', 0, 'Tesseract binary not installed or TESSERACT_PATH not set');
            return new OcrExtractionResult(
                ocrStatus: OcrExtractionResult::STATUS_FAILED,
                engineName: $engineName,
                errorMessage: 'Automated OCR engine is not configured on this server; please verify and enter details manually.'
            );
        }

        $lang = preg_replace('/[^a-zA-Z_+]/', '', (string) ($this->ocrConfig['language'] ?? 'eng')) ?: 'eng';
        $timeout = max(5, $this->settings->getInt('ocr.timeout_seconds', (int) ($this->ocrConfig['timeout_seconds'] ?? 15)));

        $cmd = [$bin, $filePath, 'stdout', '-l', $lang, '--psm', '6'];
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($proc)) {
            $lat = (int) round((microtime(true) - $started) * 1000);
            $this->logTelemetry('ERROR', $lat, 'Failed to launch Tesseract process');
            return new OcrExtractionResult(
                ocrStatus: OcrExtractionResult::STATUS_FAILED,
                engineName: $engineName,
                processingDurationMs: $lat,
                errorMessage: 'OCR execution unavailable; please enter details manually.'
            );
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $deadline = microtime(true) + $timeout;
        $timedOut = false;

        while (true) {
            $status = proc_get_status($proc);
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            if (empty($status['running'])) {
                break;
            }
            if (microtime(true) >= $deadline) {
                $timedOut = true;
                proc_terminate($proc);
                break;
            }
            usleep(50000);
        }

        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);
        $lat = (int) round((microtime(true) - $started) * 1000);

        if ($timedOut) {
            $this->logTelemetry('TIMEOUT', $lat, 'OCR timeout exceeded');
            return new OcrExtractionResult(
                ocrStatus: OcrExtractionResult::STATUS_FAILED,
                engineName: $engineName,
                processingDurationMs: $lat,
                errorMessage: 'OCR processing timed out; please verify details manually.'
            );
        }

        if ($exitCode !== 0 || trim($stdout) === '') {
            $this->logTelemetry('ERROR', $lat, 'Tesseract returned empty/error exit=' . $exitCode);
            return new OcrExtractionResult(
                ocrStatus: OcrExtractionResult::STATUS_FAILED,
                engineName: $engineName,
                processingDurationMs: $lat,
                errorMessage: 'Unable to extract readable text from image; please enter details manually.'
            );
        }

        $parsed = $this->parser->parseRawOcrText($stdout, $engineName, $docTypeCode, $lat);
        $this->logTelemetry('SUCCESS', $lat, null);
        return $parsed;
    }

    private function resolveExecutable(): ?string
    {
        $configured = trim((string) ($this->ocrConfig['tesseract_path'] ?? ''));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }
        $candidates = [
            'C:\\Program Files\\Tesseract-OCR\\tesseract.exe',
            'C:\\Program Files (x86)\\Tesseract-OCR\\tesseract.exe',
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    private function logTelemetry(string $outcome, int $latencyMs, ?string $err): void
    {
        try {
            $sql = sprintf(
                'INSERT INTO integration_logs (
                    integration_log_id, service_name, operation_name, outcome_status, latency_ms, error_summary, logged_at
                ) VALUES (%s, \'OCR_ENGINE\', \'EXTRACT_ID_TEXT\', :outcome, :lat, :err, :at)',
                $this->db->castUuid(':lid')
            );
            $this->db->pdo()->prepare($sql)->execute([
                ':lid'     => Security::uuidV4(),
                ':outcome' => $outcome,
                ':lat'     => $latencyMs,
                ':err'     => $err,
                ':at'      => Security::utcNow(),
            ]);
        } catch (\Throwable $e) {
            error_log('[CVMS OCR Telemetry Error] ' . $e->getMessage());
        }
    }
}
