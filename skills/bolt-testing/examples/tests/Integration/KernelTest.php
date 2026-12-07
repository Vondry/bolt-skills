<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Kernel;
use Bolt\Configuration\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(Kernel::class)]
final class KernelTest extends KernelTestCase
{
    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        date_default_timezone_set($this->timezone);
    }

    public function testBootSetsThePhpTimezone(): void
    {
        date_default_timezone_set('UTC');

        self::bootKernel();

        self::assertSame('Europe/Prague', date_default_timezone_get());
    }

    /**
     * Bolt converts dates with PHP's timezone and shows them in its configured one: if the two
     * differ, every save shifts publish dates by the offset (bolt-timezone).
     */
    public function testThePhpTimezoneMatchesBoltsConfiguredTimezone(): void
    {
        date_default_timezone_set('UTC');
        self::bootKernel();

        $config = self::getContainer()->get(Config::class);
        self::assertInstanceOf(Config::class, $config);

        self::assertSame($config->get('general/timezone'), date_default_timezone_get());
    }
}
