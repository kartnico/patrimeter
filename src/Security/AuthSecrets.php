<?php

declare(strict_types=1);

namespace Patrimeter\Security;

use Patrimeter\Domain\UserId;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Authentication secrets protected by the AUTH_SECRET_KEY server key (32 bytes in base64, only in
 * the environment):
 * - encrypted TOTP secrets (XChaCha20-Poly1305, associated data = user: a secret copied onto
 *   another account cannot be decrypted);
 * - HMAC-SHA256 hashes of the backup codes.
 *
 * A copy of the database alone therefore allows neither generating TOTP codes nor recovering the
 * backup codes. Distinct subkeys are derived from the server key (libsodium KDF).
 *
 * Rotation (docs/installation.md#changer-la-cle-auth_secret_key): the old key, in AUTH_SECRET_KEY_PREVIOUS, still
 * serves to decrypt and to check the backup codes; everything is encrypted with the new one, and
 * app:auth-secrets:rotate encrypts the existing TOTP secrets again.
 */
final class AuthSecrets
{
    private const string VERSION_PREFIX = 'v1.';
    private const int KEY_BYTES = SODIUM_CRYPTO_KDF_KEYBYTES;
    private const int TOTP_SUBKEY_ID = 1;
    private const int BACKUP_SUBKEY_ID = 2;
    private const int INSTANCE_SUBKEY_ID = 3;
    private const string KDF_CONTEXT = 'patrimtr';

    /** @var list<array{totp: string, backup: string, instance: string}> current key, then the old one */
    private readonly array $keys;

    public function __construct(
        #[Autowire('%env(AUTH_SECRET_KEY)%')]
        #[\SensitiveParameter]
        string $encodedKey,
        #[Autowire('%kernel.environment%')]
        string $environment,
        #[Autowire('%env(default::AUTH_SECRET_KEY_PREVIOUS)%')]
        #[\SensitiveParameter]
        ?string $previousEncodedKey = null,
    ) {
        $keys = [self::derive($encodedKey, 'AUTH_SECRET_KEY', $environment)];
        if ($previousEncodedKey !== null && $previousEncodedKey !== '') {
            $keys[] = self::derive($previousEncodedKey, 'AUTH_SECRET_KEY_PREVIOUS', $environment);
        }
        $this->keys = $keys;
    }

    /** True if an old key is still set (rotation in progress). */
    public function hasPreviousKey(): bool
    {
        return count($this->keys) > 1;
    }

    public function encryptTotpSecret(UserId $user, #[\SensitiveParameter] string $secret): string
    {
        return $this->seal('totp', self::totpContext($user), $secret);
    }

    /** @throws \UnexpectedValueException if the ciphertext is altered, from another user or from another key */
    public function decryptTotpSecret(UserId $user, string $stored): string
    {
        return $this->open('totp', self::totpContext($user), $stored)
            ?? throw new \UnexpectedValueException('Secret TOTP indéchiffrable (clé AUTH_SECRET_KEY différente ou donnée altérée).');
    }

    /**
     * Data of the instance itself, outside any user (admin account, admin journal, settings): encrypted with its own
     * subkey of AUTH_SECRET_KEY, bound to $context (table, column and row) so that a value cannot be moved elsewhere.
     */
    public function encryptInstanceValue(string $context, #[\SensitiveParameter] string $value): string
    {
        return $this->seal('instance', $context, $value);
    }

    /** @throws \UnexpectedValueException if the ciphertext is altered, of another context or from another key */
    public function decryptInstanceValue(string $context, string $stored): string
    {
        return $this->open('instance', $context, $stored)
            ?? throw new \UnexpectedValueException('Valeur indéchiffrable (clé AUTH_SECRET_KEY différente ou donnée altérée).');
    }

    /** Same instance value, encrypted with the current key (rotation). */
    public function reencryptInstanceValue(string $context, string $stored): string
    {
        $value = $this->decryptInstanceValue($context, $stored);
        try {
            return $this->encryptInstanceValue($context, $value);
        } finally {
            sodium_memzero($value);
        }
    }

    /** @param 'totp'|'instance' $use */
    private function seal(string $use, string $context, #[\SensitiveParameter] string $value): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($value, $context, $nonce, $this->keys[0][$use]);

        return self::VERSION_PREFIX . sodium_bin2base64($nonce . $cipher, SODIUM_BASE64_VARIANT_ORIGINAL);
    }

    /**
     * Plain value with the current key, then the old one; null if neither opens it.
     *
     * @param 'totp'|'instance' $use
     */
    private function open(string $use, string $context, string $stored): ?string
    {
        if (!str_starts_with($stored, self::VERSION_PREFIX)) {
            return null;
        }
        try {
            $raw = sodium_base642bin(substr($stored, strlen(self::VERSION_PREFIX)), SODIUM_BASE64_VARIANT_ORIGINAL);
        } catch (\SodiumException) {
            return null;
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = substr($raw, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        if (strlen($nonce) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
            return null;
        }
        foreach ($this->keys as $key) {
            $value = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, $context, $nonce, $key[$use]);
            if (is_string($value)) {
                return $value;
            }
        }

        return null;
    }

    /** Same TOTP secret, encrypted with the current key (rotation). */
    public function reencryptTotpSecret(UserId $user, string $stored): string
    {
        $secret = $this->decryptTotpSecret($user, $stored);
        try {
            return $this->encryptTotpSecret($user, $secret);
        } finally {
            sodium_memzero($secret);
        }
    }

    /** Hash of a normalised backup code, specific to the user (current key). */
    public function backupCodeHash(UserId $user, #[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $user->value . ':' . $code, $this->keys[0]['backup']);
    }

    /**
     * Possible hashes of an entered code: current key, then the old one during a rotation (an HMAC hash cannot
     * be recomputed without the code: the codes issued before the rotation depend on it).
     *
     * @return list<string>
     */
    public function backupCodeHashes(UserId $user, #[\SensitiveParameter] string $code): array
    {
        return array_map(static fn(array $key): string => hash_hmac('sha256', $user->value . ':' . $code, $key['backup']), $this->keys);
    }

    /** @return array{totp: string, backup: string, instance: string} */
    private static function derive(#[\SensitiveParameter] string $encodedKey, string $name, string $environment): array
    {
        $key = base64_decode($encodedKey, true);
        if ($key === false || strlen($key) !== self::KEY_BYTES) {
            throw new \RuntimeException("$name absente ou invalide : 32 octets encodés en base64 attendus (voir docs/installation.md).");
        }
        if ($key === str_repeat("\0", self::KEY_BYTES) && !in_array($environment, ['dev', 'test'], true)) {
            throw new \RuntimeException("$name : la clé de développement est interdite en production.");
        }
        $derived = [
            'totp' => sodium_crypto_kdf_derive_from_key(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, self::TOTP_SUBKEY_ID, self::KDF_CONTEXT, $key),
            'backup' => sodium_crypto_kdf_derive_from_key(self::KEY_BYTES, self::BACKUP_SUBKEY_ID, self::KDF_CONTEXT, $key),
            'instance' => sodium_crypto_kdf_derive_from_key(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, self::INSTANCE_SUBKEY_ID, self::KDF_CONTEXT, $key),
        ];
        sodium_memzero($key);

        return $derived;
    }

    private static function totpContext(UserId $user): string
    {
        return 'users.totp_secret:' . $user->value;
    }
}
