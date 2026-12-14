<?php
declare(strict_types=1);

namespace Cvms\Ocr;

/**
 * Privacy-first parser for Masked Aadhaar and permitted government documents (M-5, M-25).
 * Detects and scrubs full 12-digit Aadhaar patterns before persistence or response.
 */
final class AadhaarPrivacyParser
{
    private const UNMASKED_AADHAAR_REGEX = '/(?<!\d)([2-9]\d{3})[\s\-]?(\d{4})[\s\-]?(\d{4})(?!\d)/';
    private const ANY_12_DIGIT_REGEX     = '/(?<!\d)(\d{4})[\s\-]?(\d{4})[\s\-]?(\d{4})(?!\d)/';
    private const MASKED_AADHAAR_REGEX   = '/(?:X{4}|x{4}|\*{4})[\s\-]?(?:X{4}|x{4}|\*{4})[\s\-]?(\d{4})/';

    public function containsUnmasked12DigitAadhaar(string $text): bool
    {
        return preg_match(self::ANY_12_DIGIT_REGEX, $text) === 1;
    }

    public function maskAadhaarText(string $text): string
    {
        $masked = preg_replace(self::UNMASKED_AADHAAR_REGEX, 'XXXX-XXXX-$3', $text) ?? $text;
        return preg_replace(self::ANY_12_DIGIT_REGEX, 'XXXX-XXXX-$3', $masked) ?? $masked;
    }

    public function parseRawOcrText(
        string $rawText,
        string $engineName,
        string $docTypeCode,
        int $durationMs,
        ?float $confidence = null
    ): OcrExtractionResult {
        $unmaskedDetected = ($docTypeCode === 'MASKED_AADHAAR')
            ? $this->containsUnmasked12DigitAadhaar($rawText)
            : (preg_match('/aadhaar|uidai|government of india/i', $rawText) === 1 && $this->containsUnmasked12DigitAadhaar($rawText));

        $safeText = $this->maskAadhaarText($rawText);

        $maskedId = null;
        if (preg_match(self::MASKED_AADHAAR_REGEX, $safeText, $m)) {
            $maskedId = 'XXXX-XXXX-' . $m[1];
        }

        $dobOrYob = null;
        if (preg_match('/(?:DOB|Date\s*of\s*Birth)\s*[:\-]?\s*(\d{2}[\/\-]\d{2}[\/\-]\d{4}|\d{4})/i', $safeText, $m)) {
            $dobOrYob = $m[1];
        } elseif (preg_match('/(?:Year\s*of\s*Birth|YOB)\s*[:\-]?\s*(\d{4})/i', $safeText, $m)) {
            $dobOrYob = $m[1];
        }

        $gender = null;
        if (preg_match('/\b(MALE|FEMALE|TRANSGENDER)\b/i', $safeText, $m)) {
            $gender = ucfirst(strtolower($m[1]));
        }

        $name = null;
        if (preg_match('/(?:Name)\s*[:\-]\s*([A-Za-z][A-Za-z\s.]{2,80})/i', $safeText, $m)) {
            $name = trim($m[1]);
        } else {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $safeText) ?: [])));
            foreach ($lines as $line) {
                if (preg_match('/government|india|unique|authority|aadhaar|uidai|dob|birth|male|female|xxxx/i', $line)) {
                    continue;
                }
                if (preg_match('/^[A-Za-z][A-Za-z\s.]{3,60}$/', $line)) {
                    $name = $line;
                    break;
                }
            }
        }

        $address = null;
        if (preg_match('/(?:Address|S\/O|D\/O|W\/O|C\/O)\s*[:\-]?\s*(.+)/is', $safeText, $m)) {
            $addrClean = trim(preg_replace('/\s+/', ' ', mb_substr($m[1], 0, 220)) ?? '');
            if ($addrClean !== '') {
                $address = $this->maskAadhaarText($addrClean);
            }
        }

        $fieldsFound = count(array_filter([$name, $maskedId, $dobOrYob, $gender]));
        $status = $fieldsFound >= 2
            ? OcrExtractionResult::STATUS_SUCCESS
            : ($fieldsFound === 1 ? OcrExtractionResult::STATUS_PARTIAL : OcrExtractionResult::STATUS_FAILED);

        return new OcrExtractionResult(
            ocrStatus: $status,
            engineName: $engineName,
            confidenceScore: $confidence ?? ($fieldsFound >= 2 ? 82.0 : ($fieldsFound === 1 ? 55.0 : 0.0)),
            unmaskedAadhaarDetected: $unmaskedDetected,
            extractedName: $name,
            extractedMaskedId: $maskedId,
            extractedDobOrYob: $dobOrYob,
            extractedGender: $gender,
            extractedAddress: $address,
            sanitizedPayload: [
                'name'       => $name,
                'masked_id'  => $maskedId,
                'dob_or_yob' => $dobOrYob,
                'gender'     => $gender,
                'address'    => $address,
            ],
            processingDurationMs: $durationMs,
            errorMessage: $status === OcrExtractionResult::STATUS_FAILED ? 'Could not extract structured fields cleanly; manual entry ready.' : null
        );
    }
}
