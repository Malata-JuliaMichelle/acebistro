<?php

declare(strict_types=1);

namespace Gfh\Tests\Unit;

use Gfh\Core\App;
use Gfh\Core\Config\Config;
use Gfh\Core\Error\ErrorHandler;
use Gfh\Core\Http\HttpException;
use Gfh\Core\Http\Request;
use Gfh\Core\Scms\ScmsDatabase;
use Gfh\Core\Scms\ScmsService;
use Gfh\Core\Scms\Support\ScmsMoneyQty;
use Gfh\Core\Support\Logger;
use Gfh\Core\View\View;
use PHPUnit\Framework\TestCase;

/**
 * Pure database-free unit tests for Ace Bistro SCMS invariants, Decimal math, role helpers, and 503 failure handling.
 * Full PostgreSQL domain integration tests live in tests/Database/Scms/.
 */
final class ScmsBackendTest extends TestCase
{
    private App $app;

    protected function setUp(): void
    {
        $this->app = App::boot(dirname(__DIR__, 2));
        ScmsDatabase::useTestPdo(null);
    }

    protected function tearDown(): void
    {
        ScmsDatabase::useTestPdo(null);
        restore_error_handler();
        restore_exception_handler();
    }

    public function testRequiredPhpExtensionsAndNoLocalSqliteFallback(): void
    {
        foreach (['pdo', 'pdo_pgsql', 'pgsql', 'sodium', 'gd', 'mbstring', 'dom', 'xml'] as $ext) {
            $this->assertTrue(extension_loaded($ext), "Extension {$ext} must be loaded");
        }
        $this->assertFileDoesNotExist($this->app->path('storage/scms.sqlite'));
        $this->assertFalse(method_exists(ScmsDatabase::class, 'ensureMigratedAndSeeded'));
        $this->assertFalse(method_exists(ScmsDatabase::class, 'execSqlFile'));

        $seedSql = (string) file_get_contents($this->app->path('database/scms/seeds/0001_scms_seed.sql'));
        $this->assertStringNotContainsString('$2y$', $seedSql);
        $this->assertStringNotContainsString('password123', $seedSql);
    }

    public function testConnectionFailureThrowsAndRenders503WithoutLocalFallback(): void
    {
        $brokenConfig = new Config([
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'SCMS_DB_HOST' => '127.0.0.1',
            'SCMS_DB_PORT' => '59999',
            'SCMS_DB_NAME' => 'ace_bistro_scms_test',
            'SCMS_DB_USER' => 'gfh_app',
            'SCMS_DB_PASSWORD' => 'unreachable',
            'SCMS_DB_SSLMODE' => 'disable',
        ]);
        $brokenDb = new ScmsDatabase($brokenConfig);

        $caught = null;
        try {
            $brokenDb->pdo();
        } catch (HttpException $exception) {
            $caught = $exception;
        }

        $this->assertInstanceOf(HttpException::class, $caught);
        $this->assertSame(503, $caught->status());
        $this->assertFileDoesNotExist($this->app->path('storage/scms.sqlite'));

        $errorHandler = new ErrorHandler(
            $brokenConfig,
            new Logger(sys_get_temp_dir() . '/scms-503-unit.log', 'error'),
            new View($this->app->path('core/pages')),
        );
        $response = $errorHandler->toResponse($caught, new Request('GET', '/dashboard.html'));
        $this->assertSame(503, $response->status());
    }

    public function testAllScmsPhpFilesStayUnder500LinesAndFreeOfFloatMath(): void
    {
        $scmsRoot = $this->app->path('core/Scms');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($scmsRoot));
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $contents = (string) file_get_contents($file->getPathname());
            $lines = substr_count(str_replace("\r\n", "\n", $contents), "\n") + 1;
            $this->assertLessThan(500, $lines, sprintf('%s must be under 500 lines (got %d)', $file->getFilename(), $lines));
            $this->assertDoesNotMatchRegularExpression('/\(\s*float\s*\)|floatval\s*\(/i', $contents, sprintf('%s must not use float math', $file->getFilename()));
        }
    }

    public function testDecimalMoneyAndQuantityHelpers(): void
    {
        $this->assertSame(108000, ScmsMoneyQty::lineCostFromMilli(48000, 1800) + ScmsMoneyQty::lineCostFromMilli(24000, 900));
        $this->assertSame('1,080.00', ScmsMoneyQty::formatPesosWithCents(108000));
        $this->assertSame('1,080', ScmsMoneyQty::formatWholePesos(108000));
        $this->assertSame('3.2', ScmsMoneyQty::formatQtyTrimmed(3200));
        $this->assertSame('0.0333', ScmsMoneyQty::formatRecipeTrimmed(333));
        $this->assertSame(879, ScmsMoneyQty::lineCostFromRecipe(333, 26400));
        $this->assertSame(3000, ScmsMoneyQty::suggestedOrderQtyMilli(1500, 500));

        $this->assertSame('CJ', ScmsService::initials('Carl John'));
        $this->assertSame('dashboard.html', ScmsService::startPage('admin'));
        $this->assertSame('orders.html', ScmsService::startPage('cashier'));
        $this->assertSame('inventory.html', ScmsService::startPage('kitchen'));
        $this->assertSame('inventory.html', ScmsService::startPage('inventory'));
        $this->assertSame('procurement.html', ScmsService::startPage('procurement'));
    }
}
