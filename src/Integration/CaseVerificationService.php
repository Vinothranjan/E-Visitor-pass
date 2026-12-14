<?php
declare(strict_types=1);

namespace Cvms\Integration;

use Cvms\Core\RateLimiter;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;

/**
 * Coordinates CNR lookups, rate limiting, and tamper-proof server session snapshot caching (M-3, M-24).
 */
final class CaseVerificationService
{
    private const SESSION_CACHE_KEY = '_cvms_cnr_snapshots';

    public function __construct(
        private CaseLookupInterface $adapter,
        private RateLimiter $rateLimiter,
        private SettingsRepository $settings
    ) {
    }

    public function lookupAndCache(string $rawCnr): CaseLookupResult
    {
        $cnr = strtoupper(preg_replace('/\s+/', '', trim($rawCnr)) ?? '');
        $bucket = 'cnr:ip:' . Security::clientIp();

        if ($this->rateLimiter->checkBlockedSeconds($bucket) > 0) {
            return new CaseLookupResult(
                status: CaseLookupResult::STATUS_UNAVAILABLE,
                cnrNumber: $cnr,
                isOfficiallyVerified: false,
                message: 'Too many CNR lookup requests. Please wait before trying again.'
            );
        }
        $this->rateLimiter->recordHit($bucket, 'CNR_LOOKUP', 30, 300, 300);

        $result = $this->adapter->lookupByCnr($cnr);

        $_SESSION[self::SESSION_CACHE_KEY][$cnr] = [
            'cached_at' => time(),
            'result'    => $result->toSessionCache(),
        ];

        return $result;
    }

    /**
     * Retrieves server-verified CNR snapshot (re-invoking adapter if cache absent/expired).
     */
    public function resolveAuthoritativeLookup(string $rawCnr): CaseLookupResult
    {
        $cnr = strtoupper(preg_replace('/\s+/', '', trim($rawCnr)) ?? '');
        $cached = $_SESSION[self::SESSION_CACHE_KEY][$cnr] ?? null;

        if (is_array($cached) && (time() - (int) ($cached['cached_at'] ?? 0)) <= 1800) {
            $r = $cached['result'];
            return new CaseLookupResult(
                status: (string) $r['status'],
                cnrNumber: (string) $r['cnr_number'],
                isOfficiallyVerified: (bool) $r['is_officially_verified'],
                caseNumber: $r['case_number'] ?? null,
                caseTitle: $r['case_title'] ?? null,
                courtName: $r['court_name'] ?? null,
                petitioner: $r['petitioner'] ?? null,
                respondent: $r['respondent'] ?? null,
                caseStage: $r['case_stage'] ?? null,
                caseStatus: $r['case_status'] ?? null,
                officialHearingDate: $r['official_hearing_date'] ?? null,
                rawSnapshot: $r['raw_snapshot'] ?? null,
                message: $r['message'] ?? null
            );
        }

        return $this->adapter->lookupByCnr($cnr);
    }

    public function isManualFallbackAllowed(): bool
    {
        return $this->settings->getBool('cnr.manual_fallback_enabled', true);
    }
}
