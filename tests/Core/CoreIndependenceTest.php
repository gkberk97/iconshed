<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core;

use FilesystemIterator;
use PhpToken;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The core must stay portable: it may use PHP itself and nothing else.
 */
final class CoreIndependenceTest extends TestCase
{
    public function test_core_uses_only_php_and_itself(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(__DIR__.'/../../src/Core', FilesystemIterator::SKIP_DOTS),
        );
        $checked = 0;

        foreach ($files as $file) {
            $this->assertInstanceOf(SplFileInfo::class, $file);
            $this->assertSame([], $this->foreignNames((string) file_get_contents($file->getPathname())), $file->getPathname());
            $checked++;
        }

        $this->assertGreaterThan(0, $checked);
    }

    public function test_detects_foreign_classes_and_helpers(): void
    {
        $code = '<?php use Illuminate\Support\Str; use Iconshed\Laravel\A; use Iconshed\Core\B;'
            .' config("a"); \app(); strlen("a"); $a->config(); B::app(); new C();';

        $this->assertSame(
            ['Illuminate\Support\Str', 'Iconshed\Laravel\A', 'config', 'app'],
            $this->foreignNames($code),
        );
    }

    /**
     * @return list<string>
     */
    private function foreignNames(string $code): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));
        $names = [];

        foreach ($tokens as $index => $token) {
            $name = ltrim($token->text, '\\');

            $isForeignClass = $token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])
                && str_contains($name, '\\')
                && ! str_starts_with($name.'\\', 'Iconshed\\Core\\');

            $isForeignFunction = $token->is([T_STRING, T_NAME_FULLY_QUALIFIED])
                && ($tokens[$index + 1] ?? null)?->is('(') === true
                && ($tokens[$index - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW]) !== true
                && ! in_array(strtolower($name), get_defined_functions()['internal'], true);

            if ($isForeignClass || $isForeignFunction) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
