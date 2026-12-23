<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/**
 * Activation key of the subscription mode, sold by the publisher of Patrimeter: for life and for one instance, the host
 * of its address, exactly. Its text is signed (Ed25519); the instance checks it alone, with the public half of the
 * signing key, without calling any server. Format: PMT1.<JSON>.<signature>, both in URL-safe base64 without padding.
 */
final readonly class ActivationKey
{
    private const string FORMAT = '/\A(PMT1\.([A-Za-z0-9_-]{1,400}))\.([A-Za-z0-9_-]{86})\z/';

    private function __construct(
        public string $domain,
        public string $serial,
        public string $issued,
    ) {}

    /** @param string $publicKey public half of the signing key, in base64 */
    public static function read(string $key, string $publicKey): ?self
    {
        $public = base64_decode($publicKey, true);
        if (preg_match(self::FORMAT, trim($key), $parts) !== 1 || $public === false || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return null;
        }
        try {
            $signature = sodium_base642bin($parts[3], SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            $data = json_decode(sodium_base642bin($parts[2], SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING), true);
        } catch (\SodiumException) {
            return null;
        }
        if ($signature === '' || !sodium_crypto_sign_verify_detached($signature, $parts[1], $public) || !is_array($data)) {
            return null;
        }
        $fields = new Fields($data);
        [$domain, $serial, $issued] = [$fields->text('domain'), $fields->text('serial'), $fields->text('issued')];

        return $domain === null || $serial === null || $issued === null ? null : new self($domain, $serial, $issued);
    }

    public function covers(string $host): bool
    {
        return $this->domain !== '' && strtolower($host) === $this->domain;
    }
}
