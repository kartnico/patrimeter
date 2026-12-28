<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * docker/https.sh, the container that carries HTTPS when there is no reverse proxy, run with stand-ins for nginx and
 * uacme and real certificates (openssl). The real nginx is checked when the image is built (docker/entrypoint.sh,
 * selftest).
 */
final class ContainerHttpsTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string NAME = 'patrimeter.example.fr';
    /** Exit status of the stand-in for « sleep »: it stops the script at its first pause. */
    private const int PAUSED = 77;

    private string $dir;

    #[\Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/patrimeter-https-' . bin2hex(random_bytes(6));
        foreach (['bin', 'etc/nginx', 'etc/patrimeter/certificate', 'run', 'var/lib'] as $folder) {
            mkdir("$this->dir/$folder", 0o700, true);
        }
        copy(self::ROOT . '/docker/nginx-https.conf', $this->dir . '/etc/nginx/patrimeter-https.conf');
        // nginx: the check of its configuration, a new certificate to read again (-s reload), or the server itself, which the
        // script stops when it ends; never before, however slow the machine (20 s were not enough on a busy runner).
        $this->stub('nginx', <<<'SH'
            env | cut -d= -f1 | sort | tr '\n' ' ' >> "$dir/nginx-environment"
            case " $* " in
                *" -t "*) ;;
                *" reload "*) echo reload >> "$dir/nginx-log" ;;
                *) echo $$ > "$dir/run/patrimeter-https/nginx.pid"; exec /bin/sleep 600 ;;
            esac
            SH);
        // The short waits for nginx are real; the pause between two checks stops the script.
        $this->stub('sleep', 'case "$1" in 0.1) exec /bin/sleep 0.1 ;; *) echo "$1" >> "$dir/pauses"; exit ' . self::PAUSED . ' ;; esac');
    }

    #[\Override]
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testYourOwnCertificateIsServed(): void
    {
        $this->certificate(self::NAME);

        [$status, $output] = $this->start('certificate');

        self::assertSame(self::PAUSED, $status, $output);
        self::assertSame(sprintf("patrimeter : %s est servi en HTTPS, avec un certificat valable jusqu'au %s.\n", self::NAME, gmdate('d/m/Y', time() + 90 * 86_400)), $output);
        self::assertSame("reload\n", file_get_contents($this->dir . '/nginx-log'));
        self::assertSame("60\n", file_get_contents($this->dir . '/pauses'), 'its files are looked at again every minute');
        self::assertSame('600', substr(sprintf('%o', fileperms($this->dir . '/run/patrimeter-https/key.pem')), -3));
        $configuration = $this->configuration();
        self::assertStringContainsString('server_name ' . self::NAME . ';', $configuration);
        self::assertStringContainsString('return 301 https://' . self::NAME . '$request_uri;', $configuration);
        self::assertStringContainsString('set $application http://app:8080;', $configuration);
        self::assertDoesNotMatchRegularExpression('/@[A-Z_]+@/', $configuration, 'nothing left to replace');
        // Facing the Internet, nginx never holds the secrets of patrimeter.env.
        self::assertStringNotContainsString('APP_SECRET', (string) file_get_contents($this->dir . '/nginx-environment'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function faults(): iterable
    {
        yield 'no file' => ['missing', 'déposez certificate.pem et key.pem dans le dossier certificate, à côté de compose.yaml.'];
        yield 'another file' => ['text', 'certificate.pem n\'est pas un certificat au format PEM.'];
        yield 'encrypted key' => ['encrypted', 'key.pem n\'est pas une clé privée au format PEM, sans mot de passe.'];
        yield 'key of another certificate' => ['mismatch', 'key.pem n\'est pas la clé de certificate.pem.'];
        yield 'certificate of another site' => ['name', 'certificate.pem n\'est pas au nom de ' . self::NAME . ', celui de DEFAULT_URI.'];
        yield 'expired certificate' => ['expired', 'certificate.pem a expiré : remplacez-le.'];
    }

    /** What is wrong is said in words, and nothing is served: neither another certificate nor the site over HTTP. */
    #[DataProvider('faults')]
    public function testAFaultInYourCertificateIsSaidInWords(string $fault, string $message): void
    {
        $folder = $this->dir . '/etc/patrimeter/certificate';
        match ($fault) {
            'missing' => null,
            'name' => $this->certificate('autre.example.fr'),
            'expired' => $this->certificate(self::NAME, '-not_before 20200101000000Z -not_after 20200201000000Z'),
            default => $this->certificate(self::NAME),
        };
        match ($fault) {
            'text' => file_put_contents("$folder/certificate.pem", "autre chose\n"),
            'encrypted' => $this->openssl("pkey -in $folder/key.pem -aes256 -passout pass:secret -out $folder/key.pem.new && mv $folder/key.pem.new $folder/key.pem"),
            'mismatch' => $this->openssl("ecparam -name prime256v1 -genkey -noout -out $folder/key.pem"),
            default => null,
        };

        [$status, $output] = $this->start('certificate');

        self::assertSame([self::PAUSED, "patrimeter : $message\n"], [$status, $output]);
        self::assertStringNotContainsString('ssl_certificate', $this->configuration(), 'no HTTPS yet');
        self::assertStringContainsString('return 301 https://', $this->configuration());
        self::assertFileDoesNotExist($this->dir . '/nginx-log');
    }

    public function testLetsEncryptGivesACertificateThenItsAccountIsKept(): void
    {
        $this->certificate(self::NAME);
        $this->uacme(0);

        [$status, $output] = $this->start('letsencrypt');

        self::assertSame(self::PAUSED, $status, $output);
        self::assertStringContainsString(self::NAME . ' est servi en HTTPS', $output);
        self::assertSame("new\nissue " . self::NAME . "\n", file_get_contents($this->dir . '/uacme-log'), 'the account first');
        self::assertSame("21600\n", file_get_contents($this->dir . '/pauses'), 'the server is asked again every 6 hours');
        self::assertStringNotContainsString('APP_SECRET', (string) file_get_contents($this->dir . '/uacme-environment'));

        // Container started again: the certificate kept is served at once, without another account.
        unlink($this->dir . '/uacme-log');
        $this->uacme(1);
        [, $output] = $this->start('letsencrypt');
        self::assertSame(1, substr_count($output, 'est servi en HTTPS'));
        self::assertSame('issue ' . self::NAME . "\n", file_get_contents($this->dir . '/uacme-log'));
    }

    public function testAFailureOfLetsEncryptIsExplainedAndLeavesTheCertificateInPlace(): void
    {
        $this->certificate(self::NAME);
        $this->uacme(2);
        [$status, $output] = $this->start('letsencrypt');
        self::assertSame(self::PAUSED, $status, $output);
        self::assertStringContainsString('pas encore de certificat pour ' . self::NAME . '. Ce nom doit pointer vers ce serveur, et le port 80 être ouvert depuis Internet', $output);
        self::assertSame("900\n", file_get_contents($this->dir . '/pauses'), 'at most 4 attempts an hour');
        self::assertStringNotContainsString('ssl_certificate', $this->configuration());

        // A renewal that fails: the certificate still valid goes on being served.
        $this->uacme(0);
        $this->start('letsencrypt');
        $this->uacme(2);
        unlink($this->dir . '/pauses');
        [, $output] = $this->start('letsencrypt');
        self::assertStringContainsString('le certificat de ' . self::NAME . ' n\'a pas pu être renouvelé ; celui-ci reste valable jusqu\'au', $output);
        self::assertSame("21600\n", file_get_contents($this->dir . '/pauses'));
        self::assertStringContainsString('ssl_certificate', $this->configuration());
    }

    /** Only the address of a site served on the usual port makes sense here, with a name to write in the certificate. */
    public function testTheAddressOfTheSiteIsRequired(): void
    {
        foreach (['', 'http://patrimeter.example.fr', 'https://patrimeter.example.fr:8443', 'https://patrimeter.example.fr/suivi', 'https://a b.fr', "https://a.fr\nuser root;"] as $address) {
            [$status, $output] = $this->start('certificate', $address);
            self::assertSame(1, $status, $address);
            self::assertStringContainsString('DEFAULT_URI (patrimeter.env) doit être l\'adresse du site en https://', $output, $address);
        }
        $this->certificate(self::NAME);
        [$status] = $this->start('certificate', 'https://Patrimeter.Example.fr/');
        self::assertSame(self::PAUSED, $status);
        self::assertStringContainsString('server_name ' . self::NAME . ';', $this->configuration(), 'in lower case, without the last slash');
    }

    /** @return array{int, string} exit status, and what the container's log would show */
    private function start(string $mode, string $address = 'https://' . self::NAME): array
    {
        exec(sprintf(
            'env -i PATH=%s dir=%s PATRIMETER_HTTPS_ROOT=%2$s DEFAULT_URI=%s APP_SECRET=secret bash %s %s 2>&1',
            escapeshellarg("$this->dir/bin:" . (string) getenv('PATH')),
            escapeshellarg($this->dir),
            escapeshellarg($address),
            escapeshellarg(self::ROOT . '/docker/https.sh'),
            escapeshellarg($mode),
        ), $output, $status);

        return [$status, implode("\n", $output) . "\n"];
    }

    private function configuration(): string
    {
        return (string) file_get_contents($this->dir . '/run/patrimeter-https/nginx.conf');
    }

    /** A certificate in the user's folder, valid for 90 days. */
    private function certificate(string $name, string $dates = '-days 90'): void
    {
        $folder = $this->dir . '/etc/patrimeter/certificate';
        $this->openssl("req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes $dates -subj /CN=$name -addext subjectAltName=DNS:$name -keyout $folder/key.pem -out $folder/certificate.pem");
    }

    private function openssl(string $arguments): void
    {
        exec("openssl $arguments 2>&1", $output, $status);
        self::assertSame(0, $status, implode("\n", $output));
    }

    /** Stand-in for uacme, with this answer to « issue » (0: new certificate, 1: nothing to renew, 2: failure). */
    private function uacme(int $answer): void
    {
        $this->stub('uacme', <<<SH
            dir="\${0%/bin/uacme}"
            env | cut -d= -f1 | sort | tr '\\n' ' ' >> "\$dir/uacme-environment"
            while [ "\$1" != new ] && [ "\$1" != issue ]; do shift; done
            echo "\$*" >> "\$dir/uacme-log"
            [ "\$1" = issue ] || exit 0
            if [ $answer = 0 ]; then
                state="\$dir/var/lib/patrimeter-https"
                mkdir -p "\$state/\$2" "\$state/private/\$2"
                cp "\$dir/etc/patrimeter/certificate/certificate.pem" "\$state/\$2/cert.pem"
                cp "\$dir/etc/patrimeter/certificate/key.pem" "\$state/private/\$2/key.pem"
            fi
            exit $answer
            SH);
    }

    private function stub(string $command, string $body): void
    {
        $path = $this->dir . '/bin/' . $command;
        // Started without environment by the script: the folder comes from the stand-in's own address.
        file_put_contents($path, "#!/bin/sh\ndir=\"\${0%/bin/$command}\"\n$body\nexit 0\n");
        chmod($path, 0o700);
    }
}
