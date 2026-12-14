<?php
declare(strict_types=1);

namespace Cvms\Notification;

use Cvms\Core\Database;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;
use PDO;
use Throwable;

/**
 * M-27 Non-Blocking Notification Service.
 * Dispatches status & pass notifications using configurable channels without
 * ever rolling back visitor registration, Admin approval, or pass generation.
 */
final class NotificationService
{
    public function __construct(
        private Database $db,
        private SettingsRepository $settings,
        private array $notifyConfig = [],
        private ?NotificationTransportInterface $transport = null
    ) {
    }

    public function notifyPassGenerated(
        string $applicationId,
        string $referenceNumber,
        string $passNumber,
        ?string $email,
        ?string $mobile,
        string $visitDate
    ): void {
        $this->dispatchBestEffort(
            'VISITOR_PASS_GENERATED',
            'application',
            $applicationId,
            $email,
            $mobile,
            "Visitor Pass Ready: {$passNumber}",
            [
                'reference_number' => $referenceNumber,
                'pass_number'      => $passNumber,
                'visit_date'       => $visitDate,
            ]
        );
    }

    public function notifyApplicationSubmitted(
        string $applicationId,
        string $referenceNumber,
        ?string $email,
        ?string $mobile
    ): void {
        $this->dispatchBestEffort(
            'VISITOR_APP_SUBMITTED_TRACKED',
            'application',
            $applicationId,
            $email,
            $mobile,
            "Application Received ({$referenceNumber})",
            ['reference_number' => $referenceNumber]
        );
    }

    public function notifyApplicationRejected(
        string $applicationId,
        string $referenceNumber,
        string $publicReason,
        ?string $email,
        ?string $mobile
    ): void {
        $this->dispatchBestEffort(
            'VISITOR_APP_REJECTED',
            'application',
            $applicationId,
            $email,
            $mobile,
            "Application Status Update ({$referenceNumber})",
            [
                'reference_number' => $referenceNumber,
                'reason'           => $publicReason,
            ]
        );
    }

    public function notifyPassRevoked(
        string $applicationId,
        string $passNumber,
        string $reason,
        ?string $email,
        ?string $mobile
    ): void {
        $this->dispatchBestEffort(
            'VISITOR_PASS_REVOKED',
            'application',
            $applicationId,
            $email,
            $mobile,
            "Visitor Pass Cancelled: {$passNumber}",
            [
                'pass_number' => $passNumber,
                'reason'      => $reason,
            ]
        );
    }

    /**
     * Never propagates exceptions back to pass generation or approval callers.
     */
    private function dispatchBestEffort(
        string $eventType,
        string $entityType,
        string $entityId,
        ?string $email,
        ?string $mobile,
        string $subject,
        array $templateData
    ): void {
        try {
            $emailEnabled = $this->settings->getBool('notify.email_enabled', true);
            $smsEnabled = $this->settings->getBool('notify.sms_enabled', false);

            if ($email !== null && trim($email) !== '') {
                $this->recordAndSend(
                    $eventType,
                    'EMAIL',
                    trim($email),
                    Security::maskEmail(trim($email)),
                    $subject,
                    $templateData,
                    $entityType,
                    $entityId,
                    $emailEnabled
                );
            }

            if ($mobile !== null && trim($mobile) !== '') {
                $cleanMob = trim($mobile);
                $maskedMob = str_repeat('*', max(0, strlen($cleanMob) - 4)) . substr($cleanMob, -4);
                $this->recordAndSend(
                    $eventType,
                    'SMS',
                    $cleanMob,
                    $maskedMob,
                    $subject,
                    $templateData,
                    $entityType,
                    $entityId,
                    $smsEnabled
                );
            }
        } catch (Throwable $e) {
            error_log('[CVMS Notification Warning] ' . $e->getMessage());
        }
    }

    private function recordAndSend(
        string $eventType,
        string $channel,
        string $rawRecipient,
        string $maskedContact,
        string $subject,
        array $templateData,
        string $entityType,
        string $entityId,
        bool $channelEnabled
    ): void {
        $notifId = Security::uuidV4();
        $now = Security::utcNow();
        $json = json_encode($templateData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        if (!$channelEnabled) {
            $status = 'SKIPPED_DISABLED';
            $gatewayCode = 'CHANNEL_DISABLED';
            $detail = 'Notification channel disabled in system_settings.';
        } elseif ($this->transport !== null) {
            try {
                $res = $this->transport->send($channel, $rawRecipient, $subject, $templateData);
                $status = in_array($res['status'] ?? '', ['SENT', 'FAILED', 'SKIPPED_DISABLED'], true)
                    ? (string) $res['status']
                    : 'FAILED';
                $gatewayCode = (string) ($res['code'] ?? 'TRANSPORT_RESULT');
                $detail = $res['detail'] ?? null;
            } catch (Throwable $ex) {
                $status = 'FAILED';
                $gatewayCode = 'TRANSPORT_EXCEPTION';
                $detail = $ex->getMessage();
            }
        } else {
            // Local XAMPP environment default: SMTP/SMS gateway unconfigured -> SKIPPED_DISABLED without blocking pass
            $status = 'SKIPPED_DISABLED';
            $gatewayCode = 'GATEWAY_UNCONFIGURED';
            $detail = 'External SMTP/SMS gateway is not configured on this host; notification logged.';
        }

        $pdo = $this->db->pdo();
        $insNotif = sprintf(
            'INSERT INTO notifications (
                notification_id, event_type, channel, recipient_user_id, recipient_contact_masked,
                subject_summary, template_data_jsonb, related_entity_type, related_entity_id,
                current_status, attempt_count, created_at, sent_at
            ) VALUES (
                %s, :evt, :chn, NULL, :mask,
                :subj, %s, :rtype, %s,
                :stat, 1, :cat, :sat
            )',
            $this->db->castUuid(':nid'),
            $this->db->castJsonb(':tdata'),
            $this->db->castUuid(':reid')
        );
        $stmtN = $pdo->prepare($insNotif);
        $stmtN->execute([
            ':nid'   => $notifId,
            ':evt'   => $eventType,
            ':chn'   => $channel,
            ':mask'  => $maskedContact,
            ':subj'  => $subject,
            ':tdata' => $json,
            ':rtype' => $entityType,
            ':reid'  => $entityId,
            ':stat'  => $status,
            ':cat'   => $now,
            ':sat'   => $status === 'SENT' ? $now : null,
        ]);

        $insAtt = sprintf(
            'INSERT INTO notification_attempts (
                attempt_id, notification_id, attempt_number, attempt_status,
                gateway_response_code, error_detail, attempted_at
            ) VALUES (%s, %s, 1, :stat, :code, :err, :at)',
            $this->db->castUuid(':aid'),
            $this->db->castUuid(':nid')
        );
        $pdo->prepare($insAtt)->execute([
            ':aid'  => Security::uuidV4(),
            ':nid'  => $notifId,
            ':stat' => $status,
            ':code' => $gatewayCode,
            ':err'  => $detail,
            ':at'   => $now,
        ]);
    }
}
