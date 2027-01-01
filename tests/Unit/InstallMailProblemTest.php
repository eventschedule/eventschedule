<?php

namespace Tests\Unit;

use App\Services\Mail\InstallMailProblem;
use App\Services\Mail\InstallSmtp;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Tests\Support\FakeSmtpServer;
use Tests\TestCase;

/** What a mail server's refusal is called, from the exceptions PHP and Symfony really throw. */
class InstallMailProblemTest extends TestCase
{
    /** @return array<string, array{0: string, 1: int, 2: string}> */
    public static function messages(): array
    {
        $to = 'Connection could not be established with host "';

        return [
            'no such name, Linux' => [$to.'smtp.nowhere.test:587": stream_socket_client(): php_network_getaddresses: getaddrinfo for smtp.nowhere.test failed: Name or service not known', 0, InstallMailProblem::NO_SUCH_SERVER],
            'no such name, over SSL' => [$to.'ssl://smtp.nowhere.test:465": stream_socket_client(): php_network_getaddresses: getaddrinfo for smtp.nowhere.test failed: nodename nor servname provided, or not known', 0, InstallMailProblem::NO_SUCH_SERVER],
            'nobody at that port' => [$to.'ssl://smtp.example.test:465": stream_socket_client(): Unable to connect to ssl://smtp.example.test:465 (Connection refused)', 0, InstallMailProblem::REFUSED],
            'a port that is blocked' => [$to.'smtp.example.test:25": stream_socket_client(): Unable to connect to smtp.example.test:25 (Connection timed out)', 0, InstallMailProblem::NO_ANSWER],
            'no way there' => [$to.'smtp.example.test:587": stream_socket_client(): Unable to connect to smtp.example.test:587 (Network is unreachable)', 0, InstallMailProblem::NO_ANSWER],
            'SSL to a plain port' => [$to."ssl://smtp.example.test:587\": stream_socket_client(): SSL operation failed with code 1. OpenSSL Error messages:\nerror:0A00010B:SSL routines::wrong version number", 0, InstallMailProblem::SECURITY],
            'a certificate nobody signed' => [$to."ssl://smtp.example.test:465\": stream_socket_client(): SSL operation failed with code 1. OpenSSL Error messages:\nerror:0A000086:SSL routines::certificate verify failed", 0, InstallMailProblem::CERTIFICATE],
            'a certificate for another name' => ['Unable to connect with STARTTLS: stream_socket_enable_crypto(): Peer certificate CN=`a.test\' did not match expected CN=`b.test\'', 0, InstallMailProblem::CERTIFICATE],
            'no STARTTLS on offer' => ['TLS required but neither TLS or STARTTLS are in use.', 0, InstallMailProblem::SECURITY],
            'the SSL port without SSL' => ['Connection to "smtp.example.test:465" timed out.', 0, InstallMailProblem::SECURITY],
            'silence after SSL' => ['Connection to "ssl://smtp.example.test:465" timed out.', 0, InstallMailProblem::NO_ANSWER],
            'a mail before a sign-in' => ['Expected response code "250" but got code "530", with message "530 5.7.0 Authentication Required".', 530, InstallMailProblem::SIGN_IN],
            'something else' => ['It broke.', 0, InstallMailProblem::UNKNOWN],
        ];
    }

    #[DataProvider('messages')]
    public function test_each_failure_has_its_name(string $message, int $code, string $problem): void
    {
        $this->assertSame($problem, InstallMailProblem::of(new TransportException($message, $code)));
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function servers(): array
    {
        return [
            'says nothing' => ['silent', 'none', InstallMailProblem::NO_ANSWER],
            'speaks no SSL' => ['accept', 'ssl', InstallMailProblem::SECURITY],
            'offers no STARTTLS, and never sees the password' => ['accept', 'tls', InstallMailProblem::SECURITY],
        ];
    }

    #[DataProvider('servers')]
    public function test_a_real_connection_that_fails(string $mode, string $encryption, string $problem): void
    {
        $server = new FakeSmtpServer($mode);
        $smtp = InstallSmtp::to(['host' => '127.0.0.1', 'port' => $server->port, 'encryption' => $encryption, 'username' => 'sam'], 'hush', 1);

        try {
            $smtp->start();
            $this->fail('It connected.');
        } catch (TransportExceptionInterface $e) {
            $this->assertSame($problem, InstallMailProblem::of($e), $e->getMessage());
        }

        if ($mode === 'accept') {
            $this->assertStringNotContainsString('AUTH', $server->heard());
        }
    }

    public function test_every_problem_has_its_sentence(): void
    {
        foreach (InstallMailProblem::ALL as $problem) {
            $this->assertNotSame('messages.site_email_problem_'.$problem, __('messages.site_email_problem_'.$problem));
        }
    }
}
