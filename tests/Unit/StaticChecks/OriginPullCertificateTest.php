<?php

namespace Tests\Unit\StaticChecks;

use PHPUnit\Framework\TestCase;

/**
 * The origin-pull certificate of D-146 (ENVIRONMENTS ENV-23 and section 16;
 * OPERATIONS_RUNBOOK RB-14 part B): scripts/operations/ingress/
 * origin-pull-certificate.sh makes a dedicated trust CA and a client leaf
 * certificate, because Cloudflare's per-hostname authenticated origin pulls
 * refuse a root CA, and proves the result. Every certificate here is
 * disposable and synthetic, in a temporary folder outside the tree. The made
 * pair passes: a leaf with CA:FALSE, digitalSignature and clientAuth, issued
 * by a CA with CA:TRUE and keyCertSign, its key matching, and no CA key left.
 * The self-signed CA:TRUE certificate of the former procedure, a key of
 * another leaf, a leaf of another CA, a leaf without the client purpose and a
 * CA key left behind are refused.
 */
final class OriginPullCertificateTest extends TestCase
{
    use RunsChecks;

    private const string SCRIPT = 'scripts/operations/ingress/origin-pull-certificate.sh';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = self::makeTemporaryDirectory('origin-pull');
    }

    protected function tearDown(): void
    {
        self::removeTemporaryDirectory($this->folder);

        parent::tearDown();
    }

    public function test_make_writes_a_client_leaf_and_its_ca_that_pass_every_check(): void
    {
        $pair = $this->made('pair');

        foreach (['ca.pem', 'leaf.pem', 'leaf.key'] as $file) {
            $this->assertFileExists($pair.'/'.$file);
        }
        $this->assertFileDoesNotExist($pair.'/ca.key');

        $this->assertCheck($pair, 0, 'ORIGIN PULL CERTIFICATE OK leaf until ');
        $this->assertStringContainsString('CA:FALSE', $this->openssl(['x509', '-in', $pair.'/leaf.pem', '-noout', '-ext', 'basicConstraints']));
        $this->assertStringContainsString('TLS Web Client Authentication', $this->openssl(['x509', '-in', $pair.'/leaf.pem', '-noout', '-ext', 'extendedKeyUsage']));
        $this->assertStringContainsString('CA:TRUE', $this->openssl(['x509', '-in', $pair.'/ca.pem', '-noout', '-ext', 'basicConstraints']));
    }

    public function test_make_refuses_a_folder_that_is_not_empty(): void
    {
        file_put_contents($this->folder.'/kept.txt', 'kept');

        $process = self::runCheck(['bash', self::SCRIPT, 'make', $this->folder]);

        $this->assertSame(1, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString('FAIL the folder is not empty', $process->getOutput());
        $this->assertFileExists($this->folder.'/kept.txt');
    }

    public function test_the_self_signed_certificate_of_the_former_procedure_is_refused(): void
    {
        $pair = $this->made('pair');
        $this->openssl([
            'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '3650', '-subj', '/CN=bantukasir-origin-pull',
            '-keyout', $pair.'/leaf.key', '-out', $pair.'/leaf.pem',
        ]);

        $this->assertStringContainsString('CA:TRUE', $this->openssl(['x509', '-in', $pair.'/leaf.pem', '-noout', '-ext', 'basicConstraints']));
        $this->assertCheck($pair, 1, 'FAIL leaf.pem is not a leaf');
    }

    public function test_a_key_of_another_leaf_is_refused(): void
    {
        $pair = $this->made('pair');
        $other = $this->made('other');
        copy($other.'/leaf.key', $pair.'/leaf.key');

        $this->assertCheck($pair, 1, 'FAIL leaf.key does not match leaf.pem');
    }

    public function test_a_leaf_of_another_ca_is_refused(): void
    {
        $pair = $this->made('pair');
        $other = $this->made('other');
        copy($other.'/ca.pem', $pair.'/ca.pem');

        $this->assertCheck($pair, 1, 'FAIL leaf.pem does not chain to ca.pem');
    }

    public function test_a_leaf_without_the_client_purpose_is_refused(): void
    {
        $pair = $this->folder.'/plain';
        mkdir($pair, 0700);
        file_put_contents($pair.'/leaf.ext', "basicConstraints = critical, CA:FALSE\nkeyUsage = critical, digitalSignature\n");

        $this->openssl([
            'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '400', '-subj', '/CN=synthetic-ca',
            '-addext', 'basicConstraints=critical,CA:TRUE', '-addext', 'keyUsage=critical,keyCertSign,cRLSign',
            '-keyout', $pair.'/ca.key', '-out', $pair.'/ca.pem',
        ]);
        $this->openssl([
            'req', '-new', '-newkey', 'rsa:2048', '-nodes', '-subj', '/CN=synthetic-leaf',
            '-keyout', $pair.'/leaf.key', '-out', $pair.'/leaf.csr',
        ]);
        $this->openssl([
            'x509', '-req', '-in', $pair.'/leaf.csr', '-CA', $pair.'/ca.pem', '-CAkey', $pair.'/ca.key',
            '-set_serial', '1', '-days', '300', '-extfile', $pair.'/leaf.ext', '-out', $pair.'/leaf.pem',
        ]);
        unlink($pair.'/ca.key');

        $this->assertCheck($pair, 1, "FAIL leaf.pem's extended key usage lacks clientAuth");
    }

    public function test_a_ca_key_left_behind_is_refused(): void
    {
        $pair = $this->made('pair');
        file_put_contents($pair.'/ca.key', 'synthetic');

        $this->assertCheck($pair, 1, "FAIL the CA's private key is still present");
    }

    private function made(string $name): string
    {
        $pair = $this->folder.'/'.$name;
        $process = self::runCheck(['bash', self::SCRIPT, 'make', $pair]);

        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());

        return $pair;
    }

    private function assertCheck(string $pair, int $exitCode, string $output): void
    {
        $process = self::runCheck(['bash', self::SCRIPT, 'check', $pair]);

        $this->assertSame($exitCode, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        $this->assertStringContainsString($output, $process->getOutput());
    }

    /**
     * @param  list<string>  $arguments
     */
    private function openssl(array $arguments): string
    {
        $process = self::runCheck(['openssl', ...$arguments]);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        return $process->getOutput();
    }
}
