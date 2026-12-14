<?php
declare(strict_types=1);

namespace Cvms\Integration;

use Cvms\Core\Database;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;

/**
 * Authorized Court REST API adapter for CNR lookups (M-24).
 * When official API URL/credentials are not configured, fails closed into
 * SERVICE_UNAVAILABLE so M-3 activates permitted unverified manual fallback.
 */
final class CourtApiCaseLookupAdapter implements CaseLookupInterface
{
    public function __construct(
        private Database $db,
        private SettingsRepository $settings,
        private array $cnrConfig
    ) {
    }

    public function lookupByCnr(string $cnrNumber): CaseLookupResult
    {
        $cnr = strtoupper(preg_replace('/\s+/', '', trim($cnrNumber)) ?? '');
        if (!self::isValidCnrSyntax($cnr)) {
            return new CaseLookupResult(
                status: CaseLookupResult::STATUS_INVALID_FORMAT,
                cnrNumber: $cnr,
                isOfficiallyVerified: false,
                message: 'CNR must be a valid 16-character alphanumeric code (e.g., MHAU010012342026).'
            );
        }

        $enabled = $this->settings->getBool('cnr.integration_enabled', true);
        $apiUrl = trim((string) ($this->cnrConfig['api_url'] ?? ''));
        $apiKey = trim((string) ($this->cnrConfig['api_key'] ?? ''));

        if (!$enabled || $apiUrl === '' || $apiKey === '') {
            $reason = !$enabled
                ? 'CNR integration disabled in system settings.'
                : 'Authorized Court CNR API endpoint/credentials not yet configured.';
            $this->logTelemetry($cnr, 'UNAVAILABLE', null, 0, $reason);

            return new CaseLookupResult(
                status: CaseLookupResult::STATUS_UNAVAILABLE,
                cnrNumber: $cnr,
                isOfficiallyVerified: false,
                message: 'Official court case integration is unavailable. Permitted manual fallback is enabled.'
            );
        }

        if (!function_exists('curl_init')) {
            $this->logTelemetry($cnr, 'ERROR', null, 0, 'PHP cURL extension unavailable');
            return new CaseLookupResult(
                status: CaseLookupResult::STATUS_UNAVAILABLE,
                cnrNumber: $cnr,
                isOfficiallyVerified: false,
                message: 'Official court case integration is temporarily unavailable.'
            );
        }

        $timeout = max(2, $this->settings->getInt('cnr.timeout_seconds', (int) ($this->cnrConfig['timeout_seconds'] ?? 5)));
        $endpoint = rtrim($apiUrl, '/') . '/' . rawurlencode($cnr);
        $verifyTls = (bool) ($this->cnrConfig['verify_tls'] ?? true);

        $started = microtime(true);
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(3, $timeout),
            CURLOPT_SSL_VERIFYPEER => $verifyTls,
            CURLOPT_SSL_VERIFYHOST => $verifyTls ? 2 : 0,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
        ]);

        $rawBody = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrNo = curl_errno($ch);
        $curlErr = curl_error($ch);
        curl_close($ch);
        $latencyMs = (int) round((microtime(true) - $started) * 1000);

        if ($curlErrNo !== 0) {
            $outcome = $curlErrNo === CURLE_OPERATION_TIMEDOUT ? 'TIMEOUT' : 'UNAVAILABLE';
            $this->logTelemetry($cnr, $outcome, null, $latencyMs, 'Network error: ' . $curlErr);
            return new CaseLookupResult(
                status: CaseLookupResult::STATUS_UNAVAILABLE,
                cnrNumber: $cnr,
                isOfficiallyVerified: false,
                message: 'Official court case service timed out or could not be reached.'
            );
        }

        if ($httpCode === 404) {
            $this->logTelemetry($cnr, 'NOT_FOUND', 404, $latencyMs, 'Case not found');
            return new CaseLookupResult(
                status: CaseLookupResult::STATUS_NOT_FOUND,
                cnrNumber: $cnr,
                isOfficiallyVerified: false,
                message: 'CNR number was not found in official court records.'
            );
        }

        if ($httpCode < 200 || $httpCode >= 300 || !is_string($rawBody)) {
            $this->logTelemetry($cnr, 'UNAVAILABLE', $httpCode, $latencyMs, 'Upstream HTTP ' . $httpCode);
            return new CaseLookupResult(
                status: CaseLookupResult::STATUS_UNAVAILABLE,
                cnrNumber: $cnr,
                isOfficiallyVerified: false,
                message: 'Official court case integration returned an unavailable response.'
            );
        }

        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded) || empty($decoded['case_title'])) {
            $this->logTelemetry($cnr, 'ERROR', $httpCode, $latencyMs, 'Malformed JSON payload from CNR service');
            return new CaseLookupResult(
                status: CaseLookupResult::STATUS_UNAVAILABLE,
                cnrNumber: $cnr,
                isOfficiallyVerified: false,
                message: 'Official court response could not be parsed; manual fallback enabled.'
            );
        }

        $this->logTelemetry($cnr, 'SUCCESS', $httpCode, $latencyMs, null);

        return new CaseLookupResult(
            status: CaseLookupResult::STATUS_FOUND_VERIFIED,
            cnrNumber: $cnr,
            isOfficiallyVerified: true,
            caseNumber: (string) ($decoded['case_number'] ?? ''),
            caseTitle: (string) ($decoded['case_title'] ?? ''),
            courtName: (string) ($decoded['court_name'] ?? ''),
            petitioner: (string) ($decoded['petitioner'] ?? ''),
            respondent: (string) ($decoded['respondent'] ?? ''),
            caseStage: (string) ($decoded['case_stage'] ?? ''),
            caseStatus: strtoupper((string) ($decoded['case_status'] ?? 'PENDING')),
            officialHearingDate: isset($decoded['next_hearing_date']) ? (string) $decoded['next_hearing_date'] : null,
            rawSnapshot: $decoded,
            message: 'Case retrieved and verified from official court records.'
        );
    }

    public static function isValidCnrSyntax(string $cnr): bool
    {
        return preg_match('/^[A-Z]{4}[A-Z0-9]{12}$/', $cnr) === 1;
    }

    private function logTelemetry(
        string $cnr,
        string $outcome,
        ?int $httpCode,
        int $latencyMs,
        ?string $errorSummary
    ): void {
        try {
            $sql = sprintf(
                'INSERT INTO integration_logs (
                    integration_log_id, service_name, operation_name, request_reference,
                    outcome_status, http_status_code, latency_ms, error_summary, logged_at
                ) VALUES (%s, \'CNR_CASE_API\', \'LOOKUP_BY_CNR\', :ref, :outcome, :code, :lat, :err, :at)',
                $this->db->castUuid(':lid')
            );
            $this->db->pdo()->prepare($sql)->execute([
                ':lid'     => Security::uuidV4(),
                ':ref'     => $cnr,
                ':outcome' => $outcome,
                ':code'    => $httpCode,
                ':lat'     => $latencyMs,
                ':err'     => $errorSummary,
                ':at'      => Security::utcNow(),
            ]);
        } catch (\Throwable $e) {
            error_log('[CVMS CNR Telemetry Error] ' . $e->getMessage());
        }
    }
}
