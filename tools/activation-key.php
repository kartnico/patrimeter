<?php

declare(strict_types=1);

/*
 * Activation key of the subscription mode (src/Subscription/ActivationKey.php), for one instance. For the publisher of
 * Patrimeter, who holds the signing key; the keys sold are signed the same way by the site.
 *
 * Usage: php tools/activation-key.php <file of the signing key> <domain>
 *   signing key: 32 random bytes in base64, the seed of an Ed25519 pair, whose public half is in config/services.yaml
 *   domain:      host of the instance (its DEFAULT_URI), for example patrimoine.example.org
 */

[, $file, $domain] = $argv + [null, '', ''];
$seed = is_readable($file) ? base64_decode(trim((string) file_get_contents($file)), true) : false;
if ($seed === false || strlen($seed) !== SODIUM_CRYPTO_SIGN_SEEDBYTES || preg_match('/\A([a-z0-9-]+\.)+[a-z0-9-]+\z/', $domain) !== 1) {
    fwrite(STDERR, "Usage: php tools/activation-key.php <file of the signing key> <domain, in lower case>\n");
    exit(1);
}
$encode = static fn(string $bytes): string => sodium_bin2base64($bytes, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
$pair = sodium_crypto_sign_seed_keypair($seed);
$text = 'PMT1.' . $encode(json_encode(['domain' => $domain, 'serial' => strtoupper(bin2hex(random_bytes(5))), 'issued' => gmdate('Y-m-d')], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
echo $text, '.', $encode(sodium_crypto_sign_detached($text, sodium_crypto_sign_secretkey($pair))), "\n";
fwrite(STDERR, 'Public half of the signing key: ' . base64_encode(sodium_crypto_sign_publickey($pair)) . "\n");
