<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use Iconshed\Core\Scanning\KnownPrefixes;
use PHPUnit\Framework\TestCase;

/**
 * The prefix data that the PHP package shares with the Rust crate.
 */
final class IconPrefixesTest extends TestCase
{
    public function test_prefix_data_covers_the_first_seven_sets(): void
    {
        $data = json_decode((string) file_get_contents(__DIR__.'/../../../spec/icon-prefixes.json'), true, flags: JSON_THROW_ON_ERROR);

        // Verified against the set packages and the Iconify API, see S-103.
        $this->assertSame([
            'heroicon' => ['set' => 'Heroicons', 'iconify' => ['heroicons']],
            'fas' => ['set' => 'Font Awesome', 'iconify' => ['fa7-solid', 'fa6-solid']],
            'far' => ['set' => 'Font Awesome', 'iconify' => ['fa7-regular', 'fa6-regular']],
            'fab' => ['set' => 'Font Awesome', 'iconify' => ['fa7-brands', 'fa6-brands']],
            'lucide' => ['set' => 'Lucide', 'iconify' => ['lucide']],
            'ri' => ['set' => 'Remix Icon', 'iconify' => ['ri']],
            'tabler' => ['set' => 'Tabler Icons', 'iconify' => ['tabler']],
            'phosphor' => ['set' => 'Phosphor', 'iconify' => ['ph']],
            'bi' => ['set' => 'Bootstrap Icons', 'iconify' => ['bi']],
        ], $data);

        $this->assertTrue((new KnownPrefixes(array_keys($data)))->isName('heroicon-o-home'));
    }
}
