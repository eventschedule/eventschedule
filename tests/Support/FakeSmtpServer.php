<?php

namespace Tests\Support;

/** Runs fake-smtp-server.php beside a test, and stops it with the test. */
final class FakeSmtpServer
{
    public readonly int $port;

    private string $log;

    /** @var resource|null */
    private $process;

    public function __construct(string $mode)
    {
        $this->log = (string) tempnam(sys_get_temp_dir(), 'smtp');
        $pipes = [];
        $this->process = proc_open([PHP_BINARY, __DIR__.'/fake-smtp-server.php', $mode, $this->log], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        $this->port = (int) fgets($pipes[1]);
    }

    /** Everything that was said to it, once the conversation is over. */
    public function heard(): string
    {
        for ($i = 0; $i < 40 && filesize($this->log) === 0; $i++) {
            usleep(50000);
            clearstatcache(true, $this->log);
        }

        return (string) file_get_contents($this->log);
    }

    public function stop(): void
    {
        if ($this->process) {
            proc_terminate($this->process, 9);
            proc_close($this->process);
            $this->process = null;
            @unlink($this->log);
        }
    }

    public function __destruct()
    {
        $this->stop();
    }
}
