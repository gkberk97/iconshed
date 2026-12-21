<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning\Php;

use Iconshed\Core\Scanning\Php\PhpTokens;
use Iconshed\Core\Scanning\Php\TokenSearch;
use PhpToken;
use PHPUnit\Framework\TestCase;

final class TokenSearchTest extends TestCase
{
    public function test_finds_what_a_search_to_the_end_finds_from_every_start_in_any_order(): void
    {
        $code = '<?php use A; f(use B; [x; y]) { use C } z; use D';
        $tokens = new PhpTokens(PhpToken::tokenize($code), $code);
        $starts = range(0, $tokens->count);
        $expected = array_map(static fn (int $start): ?int => $tokens->find($start, $tokens->count, ';', T_USE), $starts);

        foreach ([array_reverse($starts), $starts, [5, 2, 9, 1, 7]] as $order) {
            $search = new TokenSearch($tokens, ';', T_USE);

            foreach ($order as $start) {
                $this->assertSame($expected[$start], $search->from($start), "from {$start}");
            }
        }
    }
}
