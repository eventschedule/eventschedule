<?php

/**
 * A mail server for a test, on 127.0.0.1 and a free port, which it prints on its first line. It talks
 * enough SMTP for one sender, in the way its first argument names, and writes what it was handed to
 * the file named second. Run as a process of its own (tests/Support/FakeSmtpServer.php). It ends by
 * itself after a minute.
 *
 *   accept        takes everything, and any password
 *   bad-password  535 to every sign-in
 *   bad-sender    550 to MAIL FROM
 *   bad-recipient 554 to RCPT TO
 *   refuses-mail  554 after the message itself
 *   busy          451 to MAIL FROM
 *   silent        takes the connection and says nothing
 */
[, $mode, $file] = $argv + [1 => 'accept', 2 => '/dev/null'];

$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
echo explode(':', (string) stream_socket_get_name($server, false))[1]."\n";

$until = time() + 60;

while (time() < $until) {
    $client = @stream_socket_accept($server, 1);
    if (! $client) {
        continue;
    }

    if ($mode === 'silent') {
        sleep(20);

        continue;
    }

    $say = fn (string $line) => fwrite($client, $line."\r\n");
    $say('220 fake ready');
    $data = null;
    $log = '';

    while (($line = fgets($client)) !== false) {
        $log .= $line;

        if ($data !== null) {
            if (rtrim($line, "\r\n") !== '.') {
                continue;
            }
            $data = null;
            $say($mode === 'refuses-mail' ? '554 5.7.1 not confirmed' : '250 2.0.0 queued');

            continue;
        }

        $verb = strtoupper((string) strtok($line, " \r\n"));

        match (true) {
            $verb === 'EHLO' => $say("250-fake\r\n250 AUTH PLAIN"),
            $verb === 'AUTH' => $say($mode === 'bad-password' ? '535 5.7.8 secret-words-of-the-server' : '235 2.7.0 ok'),
            $verb === 'MAIL' => $say(['bad-sender' => '550 5.7.1 sender', 'busy' => '451 4.7.1 later'][$mode] ?? '250 ok'),
            $verb === 'RCPT' => $say($mode === 'bad-recipient' ? '554 5.7.1 recipient' : '250 ok'),
            $verb === 'DATA' => [$say('354 go on'), $data = ''],
            $verb === 'QUIT' => [$say('221 bye'), fclose($client)],
            default => $say('250 ok'),
        };

        if (! is_resource($client)) {
            break;
        }
    }

    file_put_contents($file, $log, FILE_APPEND);
}
