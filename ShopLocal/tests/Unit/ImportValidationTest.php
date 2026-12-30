<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\ShopLocal\tests\Unit;

use Piwik\Plugins\ShopLocal\Journey;
use Piwik\Plugins\ShopLocal\Shopify;

/**
 * @group ShopLocal
 * @group ImportValidationTest
 * @group Plugins
 */
class ImportValidationTest extends \PHPUnit\Framework\TestCase
{
    private const HEADER = 'day,order_id,line_id,product,variant,currency,gross,discount,refund';

    public function testCsvReturnsEveryRowOfAValidExport(): void
    {
        $rows = Shopify::csv($this->stream(
            self::HEADER . "\n2026-01-02,1001,1,P1,V1,EUR,1500,100,0\n2026-01-02,1001,2,P2,V2,EUR,300,0,300\n"
        ));

        $this->assertCount(2, $rows);
        $this->assertSame(['2026-01-02', '1001', '2', 'P2', 'V2', 'EUR', '300', '0', '300'], $rows[1]);
    }

    public function testCsvAcceptsTheQuantityColumns(): void
    {
        $rows = Shopify::csv($this->stream(
            self::HEADER . ",quantity,current_quantity\n2026-01-02,1001,1,P1,V1,EUR,1500,0,0,2,2\n"
        ));

        $this->assertSame(['2', '2'], array_slice($rows[0], 9));
    }

    /**
     * @dataProvider getRejectedCsv
     */
    public function testCsvRejectsTheWholeFileBeforeImport(string $csv): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Shopify::csv($this->stream($csv));
    }

    public static function getRejectedCsv(): iterable
    {
        yield 'header only' => [self::HEADER . "\n"];
        yield 'empty file' => [''];
        yield 'unknown header' => ["day,order,net\n2026-01-02,1,10\n"];
        yield 'reordered header' => [
            "order_id,day,line_id,product,variant,currency,gross,discount,refund\n1,2026-01-02,1,P,V,EUR,1,0,0\n",
        ];
        yield 'short line' => [self::HEADER . "\n2026-01-02,1001,1,P1,V1,EUR,1500,100,0\n2026-01-02,1002\n"];
    }

    /**
     * @dataProvider getJourneyIds
     */
    public function testValidIdAllowsOnlyShortOpaqueIdentifiers($id, bool $expected): void
    {
        $this->assertSame($expected, Journey::validId($id));
    }

    public static function getJourneyIds(): iterable
    {
        yield 'letters, digits, dash and underscore' => ['ab_C-9', true];
        yield 'sixty-four characters' => [str_repeat('a', 64), true];
        yield 'empty' => ['', false];
        yield 'sixty-five characters' => [str_repeat('a', 65), false];
        yield 'space' => ['a b', false];
        yield 'formula' => ['=1+1', false];
        yield 'trailing newline' => ["abc\n", false];
        yield 'integer' => [123, false];
        yield 'null' => [null, false];
    }

    private function stream(string $contents)
    {
        $stream = fopen('php://memory', 'w+');
        fwrite($stream, $contents);
        rewind($stream);
        return $stream;
    }
}
