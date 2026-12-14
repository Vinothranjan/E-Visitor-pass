<?php
declare(strict_types=1);

namespace Cvms\Pass;

/**
 * Classifies stored case_records metadata into the four Phase 6 verification states
 * without ever treating manual entries as officially verified.
 */
final class CaseVerificationClassifier
{
    /**
     * @return array{code: string, label: string, badge: string, detail: string}
     */
    public static function classify(?array $caseRow, ?string $purposeCode, string $workflowStatus): array
    {
        if ($caseRow === null) {
            return [
                'code'   => 'NOT_APPLICABLE',
                'label'  => 'Not Applicable',
                'badge'  => 'cvms-badge--neutral',
                'detail' => 'Case verification does not apply to this visitor category.',
            ];
        }

        $outcome = strtoupper((string) ($caseRow['lookup_outcome'] ?? ''));
        $isVerified = !empty($caseRow['is_officially_verified']);
        $officialStatus = strtoupper((string) ($caseRow['official_case_status'] ?? ''));
        $recheckOutcome = strtoupper((string) ($caseRow['cnr_recheck_outcome'] ?? ''));

        if ($outcome === 'FOUND_VERIFIED' && $isVerified) {
            if ($officialStatus === 'DISPOSED') {
                return [
                    'code'   => 'VERIFICATION_FAILED',
                    'label'  => 'Verification Failed',
                    'badge'  => 'cvms-badge--danger',
                    'detail' => 'Official court record shows this case is DISPOSED.',
                ];
            }
            return [
                'code'   => 'OFFICIALLY_VERIFIED',
                'label'  => 'Officially Verified',
                'badge'  => 'cvms-badge--success',
                'detail' => 'Case details retrieved and verified from authorized court integration.',
            ];
        }

        if ($recheckOutcome === 'NOT_FOUND' || $workflowStatus === 'REJECTED') {
            return [
                'code'   => 'VERIFICATION_FAILED',
                'label'  => 'Verification Failed',
                'badge'  => 'cvms-badge--danger',
                'detail' => 'Case verification did not succeed or application was rejected.',
            ];
        }

        if (strtoupper((string) $purposeCode) === 'CASE_HEARING') {
            return [
                'code'   => 'VERIFICATION_PENDING',
                'label'  => 'Verification Pending',
                'badge'  => 'cvms-badge--warn',
                'detail' => 'Official CNR hearing-date verification is pending; manual entry cannot authorize a Case Hearing pass.',
            ];
        }

        return [
            'code'   => 'MANUAL_ENTRY_UNVERIFIED',
            'label'  => 'Manual Entry – Unverified',
            'badge'  => 'cvms-badge--warn',
            'detail' => 'Submitted via permitted manual fallback / context entry. Never marked officially verified.',
        ];
    }
}
