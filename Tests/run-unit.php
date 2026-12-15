<?php
/**
 * Runner unitario autónomo para entornos sin PHPUnit instalado.
 */

namespace PHPUnit\Framework {
    abstract class TestCase
    {
        protected function setUp(): void
        {
        }

        protected function tearDown(): void
        {
        }

        public static function assertSame($expected, $actual, string $message = ''): void
        {
            if ($expected !== $actual) {
                self::fail($message ?: 'Failed asserting that values are identical');
            }
        }

        public static function assertNotSame($expected, $actual, string $message = ''): void
        {
            if ($expected === $actual) {
                self::fail($message ?: 'Failed asserting that values are not identical');
            }
        }

        public static function assertTrue($actual, string $message = ''): void
        {
            if ($actual !== true) {
                self::fail($message ?: 'Failed asserting true');
            }
        }

        public static function assertFalse($actual, string $message = ''): void
        {
            if ($actual !== false) {
                self::fail($message ?: 'Failed asserting false');
            }
        }

        public static function assertNull($actual, string $message = ''): void
        {
            if ($actual !== null) {
                self::fail($message ?: 'Failed asserting null');
            }
        }

        public static function assertNotNull($actual, string $message = ''): void
        {
            if ($actual === null) {
                self::fail($message ?: 'Failed asserting not null');
            }
        }

        public static function assertCount(int $expected, $actual, string $message = ''): void
        {
            if (!is_countable($actual) || count($actual) !== $expected) {
                self::fail($message ?: 'Failed asserting count');
            }
        }

        public static function assertContains($needle, iterable $haystack, string $message = ''): void
        {
            foreach ($haystack as $value) {
                if ($value === $needle) {
                    return;
                }
            }
            self::fail($message ?: 'Failed asserting iterable contains value');
        }

        public static function assertGreaterThan($expected, $actual, string $message = ''): void
        {
            if (!($actual > $expected)) {
                self::fail($message ?: 'Failed asserting greater than');
            }
        }

        public static function assertLessThanOrEqual($expected, $actual, string $message = ''): void
        {
            if (!($actual <= $expected)) {
                self::fail($message ?: 'Failed asserting less than or equal');
            }
        }

        public static function assertEqualsWithDelta($expected, $actual, float $delta, string $message = ''): void
        {
            if (abs($expected - $actual) > $delta) {
                self::fail($message ?: 'Failed asserting equality within delta');
            }
        }

        public static function assertStringStartsWith(string $prefix, string $string, string $message = ''): void
        {
            if (!str_starts_with($string, $prefix)) {
                self::fail($message ?: "Failed asserting that '{$string}' starts with '{$prefix}'");
            }
        }

        public static function assertStringEndsWith(string $suffix, string $string, string $message = ''): void
        {
            if (!str_ends_with($string, $suffix)) {
                self::fail($message ?: "Failed asserting that '{$string}' ends with '{$suffix}'");
            }
        }

        public static function assertStringContainsString(string $needle, string $haystack, string $message = ''): void
        {
            if ($needle !== '' && !str_contains($haystack, $needle)) {
                self::fail($message ?: "Failed asserting that string contains '{$needle}'");
            }
        }

        public static function assertStringNotContainsString(string $needle, string $haystack, string $message = ''): void
        {
            if ($needle !== '' && str_contains($haystack, $needle)) {
                self::fail($message ?: "Failed asserting that string does not contain '{$needle}'");
            }
        }

        public static function assertFileExists(string $filename, string $message = ''): void
        {
            if (!file_exists($filename)) {
                self::fail($message ?: "Failed asserting that file '{$filename}' exists");
            }
        }

        public static function fail(string $message = ''): void
        {
            throw new \RuntimeException($message);
        }
    }
}

namespace FacturaScripts\Core {
    /** Core-free runner: persistence decoding is also tested against the real Core in run-template.php. */
    final class Tools
    {
        /** @var array<string, array<string, mixed>> */
        private static array $settings = [];

        public static function fixHtml(?string $text = null): ?string
        {
            return $text === null ? null : str_replace(['&lt;', '&gt;', '&quot;', '&#39;'], ['<', '>', '"', "'"], trim($text));
        }

        public static function settings(string $group, string $property, $default = null)
        {
            return self::$settings[$group][$property] ?? $default;
        }

        public static function settingsSet(string $group, string $property, $value): void
        {
            self::$settings[$group][$property] = $value;
        }

        public static function decimals(): int
        {
            return (int) self::settings('default', 'decimals', 2);
        }

        public static function round(?float $num): float
        {
            if ($num === null) {
                return 0.0;
            }

            return round($num, self::decimals());
        }
    }
}

namespace {
    require __DIR__ . '/bootstrap.php';

    $classes = [
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfAssetServiceTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfBrandingLogoServiceTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfWhiteLabelTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfBuyerFiscalIdentityTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfCertificationRenderOnlyTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfConfigTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfConfigValidatorTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfCorporateHeaderGeometryTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfDocumentExtensionRegistryTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfDocumentLabelsTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfDocumentTotalsConsistencyTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfEncryptionFailClosedTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfMergeFailClosedTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfInconsistentDocumentGuardTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfDocumentCacheServiceTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfGenericReportBufferTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfInternalFormatPolicyTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfLineColumnConfigTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfLineAmountsTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfLineTableLayoutTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfLogoPathResolverTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfParentDocumentLinesTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfPaymentDateResolverTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfReceiptPaymentInfoTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfPreviewLogoTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfRectificationDataTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\ReleaseWorkflowContractTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfRichTextLiteTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfStyleResolverTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfStyleSelectionContractTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfTemplateLayoutGuardTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfXmlTranslationTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\TablePortableDdlContractTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfTemplateToolContractTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfTheme8GuardTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfFs20268CompatGuardTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfHardeningP1Test::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\BeplyPdfUserDocsContractTest::class,
        \FacturaScripts\Test\Plugins\BeplyPDFStudio\Bep5083ParallelRenderConcurrencyTest::class,
    ];

    foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
        require_once $file;
    }

    $total = 0;
    $failed = 0;
    foreach ($classes as $class) {
        $ref = new \ReflectionClass($class);
        foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (strpos($method->name, 'test') !== 0) {
                continue;
            }
            $total++;
            $test = null;
            try {
                $test = $ref->newInstance();
                if ($ref->hasMethod('setUp')) {
                    $setUp = $ref->getMethod('setUp');
                    $setUp->setAccessible(true);
                    $setUp->invoke($test);
                }
                $method->invoke($test);
                echo "PASS {$class}::{$method->name}\n";
            } catch (\Throwable $e) {
                $failed++;
                echo "FAIL {$class}::{$method->name}: {$e->getMessage()}\n";
            } finally {
                if ($test !== null && $ref->hasMethod('tearDown')) {
                    try {
                        $tearDown = $ref->getMethod('tearDown');
                        $tearDown->setAccessible(true);
                        $tearDown->invoke($test);
                    } catch (\Throwable $te) {
                        $failed++;
                        echo "FAIL {$class}::{$method->name} (tearDown): {$te->getMessage()}\n";
                    }
                }
            }
        }
    }

    echo "UNIT total={$total} failed={$failed}\n";
    exit($failed === 0 ? 0 : 1);
}
