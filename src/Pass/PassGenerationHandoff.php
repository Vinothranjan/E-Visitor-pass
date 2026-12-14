<?php
declare(strict_types=1);

namespace Cvms\Pass;

/**
 * Coordinates Phase 5 -> Phase 6 M-6 Pass Generation output metadata.
 */
final class PassGenerationHandoff
{
    public function prepareHandoffPayload(
        string $applicationId,
        string $referenceNumber,
        string $passHolderPersonId,
        string $categoryCode,
        string $purposeCode,
        string $requestedVisitDate,
        bool $requiresAdminApproval,
        string $workflowStatus,
        bool $isCaseOfficiallyVerified,
        ?array $issuedPass = null
    ): array {
        $eligibleNow = !$requiresAdminApproval && in_array($workflowStatus, ['APPROVED', 'PASS_GENERATED'], true);

        if ($issuedPass !== null) {
            $nextStage = 'PASS_GENERATED';
        } elseif ($requiresAdminApproval) {
            $nextStage = 'AWAIT_ADMIN_APPROVAL_M7';
        } else {
            $nextStage = 'READY_FOR_M6_PASS_GENERATION';
        }

        return [
            'application_id'              => $applicationId,
            'reference_number'            => $referenceNumber,
            'pass_holder_person_id'       => $passHolderPersonId,
            'category_code'               => $categoryCode,
            'purpose_code'                => $purposeCode,
            'requested_visit_date'        => $requestedVisitDate,
            'requires_admin_approval'     => $requiresAdminApproval,
            'workflow_status'             => $workflowStatus,
            'is_case_officially_verified' => $isCaseOfficiallyVerified,
            'eligible_for_m6_handoff'     => $eligibleNow,
            'next_stage'                  => $nextStage,
            'pass_id'                     => $issuedPass['pass_id'] ?? null,
            'pass_number'                 => $issuedPass['pass_number'] ?? null,
            'pass_status'                 => $issuedPass['pass_status'] ?? null,
        ];
    }
}
