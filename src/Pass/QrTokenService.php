<?php
declare(strict_types=1);

namespace Cvms\Pass;

use Cvms\Core\Security;
use InvalidArgumentException;

/**
 * Cryptographic Opaque QR Token Generator & Verifier (M-26).
 * Zero PII is ever placed in QR tokens: payload contains strictly key version,
 * random UUID token ID, and constant-time HMAC-SHA256 tag.
 */
final class QrTokenService
{
    private string $keyVersion;
    private string $hmacSecret;

    public function __construct(array $qrConfig)
    {
        $this->keyVersion = strtoupper(trim((string) ($qrConfig['key_version'] ?? 'CVMS1')));
        $this->hmacSecret = trim((string) ($qrConfig['hmac_secret'] ?? ''));

        if ($this->keyVersion === '' || !preg_match('/^[A-Z0-9]{2,16}$/', $this->keyVersion)) {
            throw new InvalidArgumentException('Invalid QR key version configuration.');
        }
        if (strlen($this->hmacSecret) < 32) {
            throw new InvalidArgumentException('QR HMAC secret must be at least 32 characters.');
        }
    }

    /**
     * Issues a new cryptographic token identity and deterministic signed payload.
     */
    public function mintToken(): array
    {
        $tokenId = Security::uuidV4();
        $payload = $this->reconstructTokenPayload($this->keyVersion, $tokenId);
        return [
            'qr_key_version' => $this->keyVersion,
            'qr_token_id'    => $tokenId,
            'qr_payload'     => $payload,
            'qr_token_hash'  => $this->hashTokenDigest($payload),
        ];
    }

    /**
     * Reconstructs the exact same signed QR payload for an already-issued pass
     * so previewing or re-downloading never mutates or regenerates the QR token.
     */
    public function reconstructTokenPayload(string $keyVersion, string $qrTokenId): string
    {
        $ver = strtoupper(trim($keyVersion));
        $id = strtolower(trim($qrTokenId));
        $base = $ver . '.' . $id;
        $sig = hash_hmac('sha256', $base, $this->hmacSecret);
        return $base . '.' . $sig;
    }

    public function hashTokenDigest(string $payload): string
    {
        return hash('sha256', trim($payload));
    }

    /**
     * Verifies a scanned/submitted QR string in constant time (M-26 gate verification helper).
     * Returns parsed metadata or null if malformed or forged.
     */
    public function verifyTokenPayload(string $rawPayload): ?array
    {
        $trimmed = trim($rawPayload);
        $parts = explode('.', $trimmed);
        if (count($parts) !== 3) {
            return null;
        }
        [$ver, $tokenId, $sig] = $parts;
        if (!preg_match('/^[A-Z0-9]{2,16}$/', $ver)) {
            return null;
        }
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $tokenId)) {
            return null;
        }
        if (!preg_match('/^[0-9a-f]{64}$/i', $sig)) {
            return null;
        }

        $expected = hash_hmac('sha256', $ver . '.' . strtolower($tokenId), $this->hmacSecret);
        if (!hash_equals($expected, strtolower($sig))) {
            return null;
        }

        return [
            'qr_key_version' => $ver,
            'qr_token_id'    => strtolower($tokenId),
            'token_digest'   => $this->hashTokenDigest($ver . '.' . strtolower($tokenId) . '.' . $expected),
        ];
    }
}
