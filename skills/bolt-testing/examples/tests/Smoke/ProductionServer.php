<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use Symfony\Component\Dotenv\Dotenv;

/**
 * The site in production mode for the smoke test (bolt-testing).
 *
 * With SMOKE_BASE_URL set, the test talks to that site (staging or production after an upload) and nothing is
 * started. Otherwise PHP's built-in server runs the project as production would: APP_ENV=prod, APP_DEBUG=0 and every
 * value of `.env` (also the ones `.env.local` overrides on this machine), on copies of the SQLite databases in
 * var/data, with its own cache and log folders and a mailer that sends nothing. The project's databases, var/cache
 * and var/log are never touched.
 *
 * Not redirected: settings that name a file in config/ instead of an environment variable (the request analytics
 * database: the smoke requests are recorded there as a bot), and var/sessions.
 */
final class ProductionServer
{
    private const READY_TIMEOUT = 120;

    private static ?self $server = null;

    /** @var resource|null */
    private $process;

    private function __construct(
        public readonly string $baseUrl,
        private readonly string $directory,
    ) {
    }

    /**
     * The URL of the site under test, starting the local server once per run.
     */
    public static function baseUrl(): string
    {
        $remote = getenv('SMOKE_BASE_URL');
        if (is_string($remote) && $remote !== '') {
            return rtrim($remote, '/');
        }

        self::$server ??= self::start(dirname(__DIR__, 2));

        return self::$server->baseUrl;
    }

    /**
     * Why the local server cannot run, or null when it can.
     */
    public static function unavailable(): ?string
    {
        $remote = getenv('SMOKE_BASE_URL');
        if (is_string($remote) && $remote !== '') {
            return null;
        }
        $project = dirname(__DIR__, 2);
        foreach (self::sqliteVariables($project) as $file) {
            if (! is_file($project . '/var/data/' . $file)) {
                return "var/data/{$file} does not exist: run the smoke test where the site's database is (locally), or against a running site with SMOKE_BASE_URL=https://…";
            }
        }

        return null;
    }

    private static function start(string $project): self
    {
        $directory = sys_get_temp_dir() . '/bolt-smoke-' . bin2hex(random_bytes(4));
        foreach (['data', 'cache', 'log'] as $folder) {
            mkdir($directory . '/' . $folder, 0777, true);
        }

        $environment = self::environment($project, $directory);
        self::run([PHP_BINARY, '-d', 'memory_limit=512M', 'bin/console', 'cache:warmup', '--no-interaction'], $project, $environment);

        $port = self::freePort();
        $server = new self('http://127.0.0.1:' . $port, $directory);
        $server->process = proc_open(
            [PHP_BINARY, '-d', 'variables_order=EGPCS', '-d', 'memory_limit=512M', '-S', '127.0.0.1:' . $port, '-t', 'public', __DIR__ . '/router.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $directory . '/log/server.log', 'a'], 2 => ['file', $directory . '/log/server.log', 'a']],
            $pipes,
            $project,
            $environment,
        ) ?: null;
        if ($server->process === null) {
            throw new \RuntimeException('Could not start PHP\'s built-in server.');
        }
        register_shutdown_function($server->stop(...));

        $deadline = time() + self::READY_TIMEOUT;
        while (time() < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $code, $message, 1);
            if ($socket !== false) {
                fclose($socket);

                return $server;
            }
            usleep(200_000);
        }
        $server->stop();

        throw new \RuntimeException('PHP\'s built-in server did not start; see ' . $directory . '/log/server.log');
    }

    /**
     * The environment production would have: every value of .env (and .env.prod) as a real variable, so .env.local
     * cannot override it, then the overrides that keep the test away from the project's data.
     *
     * @return array<string, string>
     */
    private static function environment(string $project, string $directory): array
    {
        $values = [];
        foreach (['.env', '.env.prod'] as $file) {
            if (is_file($project . '/' . $file)) {
                foreach ((new Dotenv())->parse((string) file_get_contents($project . '/' . $file), $file) as $name => $value) {
                    if (is_string($name) && is_string($value)) {
                        $values[$name] = $value;
                    }
                }
            }
        }

        foreach (self::sqliteVariables($project) as $name => $file) {
            // with the WAL of a database in WAL mode, which may still hold the latest writes
            foreach (['', '-wal'] as $suffix) {
                if (is_file($project . '/var/data/' . $file . $suffix)) {
                    copy($project . '/var/data/' . $file . $suffix, $directory . '/data/' . $file . $suffix);
                }
            }
            $values[$name] = 'sqlite:///' . $directory . '/data/' . $file;
        }

        $environment = [];
        foreach (['PATH', 'HOME', 'TMPDIR', 'LANG', 'SYSTEMROOT'] as $name) {
            $value = getenv($name);
            if (is_string($value)) {
                $environment[$name] = $value;
            }
        }
        foreach ($values as $name => $value) {
            $environment[$name] = $value;
        }

        return [...$environment,
            'APP_ENV' => 'prod',
            'APP_DEBUG' => '0',
            'APP_CACHE_DIR' => $directory . '/cache',
            'APP_LOG_DIR' => $directory . '/log',
            'MAILER_DSN' => 'null://null',
            // The pages are requested as 127.0.0.1; production's trusted hosts stay in force on the server.
            'SYMFONY_TRUSTED_HOSTS' => '',
            'SYMFONY_TRUSTED_PROXIES' => '',
        ];
    }

    /**
     * Variables of .env that point at a SQLite file in var/data, e.g. DATABASE_URL => bolt.sqlite.
     *
     * @return array<string, string>
     */
    private static function sqliteVariables(string $project): array
    {
        $variables = [];
        $source = is_file($project . '/.env') ? (string) file_get_contents($project . '/.env') : '';
        if (preg_match_all('#^([A-Z][A-Z0-9_]*)=["\']?sqlite:///%kernel\.project_dir%/var/data/([^"\'\s]+)#m', $source, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as [, $name, $file]) {
                $variables[$name] = $file;
            }
        }

        return $variables;
    }

    /**
     * @param list<string>          $command
     * @param array<string, string> $environment
     */
    private static function run(array $command, string $project, array $environment): void
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $project, $environment);
        if ($process === false) {
            throw new \RuntimeException('Could not run ' . implode(' ', $command));
        }
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new \RuntimeException('Production cache warmup failed: ' . $output);
        }
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new \RuntimeException('No free port.');
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) mb_substr($name, (int) mb_strrpos($name, ':') + 1);
    }

    private function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
        $this->process = null;
        if (is_dir($this->directory)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                if ($file instanceof \SplFileInfo) {
                    $file->isDir() && ! $file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
                }
            }
            @rmdir($this->directory);
        }
    }
}
