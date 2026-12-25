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
 * The core opens no URL, reads neither the clock nor the environment, prints nothing and keeps no static state.
 * Not seen: a function whose name stands in a string, and a class that is imported under another name.
 */
final class CoreSideEffectsTest extends TestCase
{
    /**
     * Only what every PHP has: the dependency check reports the functions of other extensions, such as curl.
     */
    private const FUNCTIONS = '/^(
        # Network. A path can be a URL, also for functions such as is_file().
        checkdnsrr | copy | dir | dns_\w+ | file\w* | fopen | get_headers | get_meta_tags | gethost\w+ | getimagesize
        | getmxrr | http_(clear|get)_last_response_headers | is_(dir|executable|link|readable|writ\w+) | l?ch(grp|mod|own)
        | l?stat | mail | mkdir | opendir | p?fsockopen | php_strip_whitespace | readfile | rename | rmdir | scandir
        | show_source | stream_(context|select|socket)\w* | touch | unlink | \w+_file
        # Clock.
        | (gm|i)?date | date_create\w* | getdate | gettimeofday | (gm)?(mk|strf)time | hrtime | localtime | microtime
        | strtotime | time(_\w+)? | u?sleep | uniqid
        # Environment, with other programs.
        | chdir | chroot | config_get_hash | connection_\w+ | date_default\w+ | disk\w+ | dl | error_reporting | exec
        | extension_loaded | get_(browser|cfg_var|current_user|include_path|loaded_extensions) | getallheaders
        | get(cwd|env|lastmod|my\w+|opt|proto\w+|rusage|serv\w+) | ignore_user_abort | ini_(alter|get|get_all|restore|set)
        | localeconv | memory_\w+ | net_get_interfaces | nl_langinfo | passthru | pclose | php_(ini_\w+|sapi_name|uname)
        | phpversion | popen | proc_\w+ | putenv | request_parse_body | set_(include_path|time_limit) | setlocale
        | shell_exec | stream_(isatty|resolve_include_path) | sys_\w+ | system | umask | zend_\w+
        # Output.
        | closelog | debug_(print_backtrace|zval_dump) | die | error_log | exit | flush | fpassthru | fputcsv | fputs
        | fwrite | header\w* | highlight_string | http_response_code | iptcembed | ob_\w+ | openlog | output_\w+
        | php(credits|info) | print_r | set(raw)?cookie | syslog | (trigger|user)_error | v?f?printf | var_(dump|export)
    )$/xi';

    private const CLASSES = '/^(DateTime(Immutable)?|Phar\w*|\w*(Directory|Filesystem|Glob)Iterator|Spl(File|TempFile)\w+)$/i';

    private const NAMES = [
        '`', 'STDERR', 'STDIN', 'STDOUT', '$argc', '$argv', '$GLOBALS',
        '$_COOKIE', '$_ENV', '$_FILES', '$_GET', '$_POST', '$_REQUEST', '$_SERVER', '$_SESSION',
    ];

    public function test_only_known_classes_have_side_effects(): void
    {
        $root = dirname(__DIR__, 2).'/src/Core/';
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS),
        );
        $found = [];

        foreach ($files as $file) {
            $this->assertInstanceOf(SplFileInfo::class, $file);
            $found[substr($file->getPathname(), strlen($root))] = $this->findSideEffects((string) file_get_contents($file->getPathname()));
        }

        $found = array_filter($found);
        ksort($found);

        $this->assertSame([
            // Reads the files of the project.
            'Scanning/FilesystemSourceReader.php' => ['fopen', 'lstat'],
            // Running out of memory cannot be caught, so the scanner looks at the limit first.
            'Scanning/MemoryBudget.php' => ['ini_get', 'memory_get_usage'],
            // Lists the files of the project.
            'Scanning/SourceFinder.php' => ['is_dir', 'is_file', 'is_link', 'scandir'],
        ], $found);
    }

    public function test_detects_side_effects(): void
    {
        $code = '<?php \file_get_contents($a); "https://example.com/$a"; new \SplFileObject($a); time(); new DateTimeImmutable;'
            .' getenv("A"); $_SERVER["A"]; `ls`; echo 1; exit; print_r(1); STDERR; static $a; global $b; require $a; eval($b);'
            .' sprintf("a"); $a->time(); A::file(); new Copy(); function date() {} static fn () => 1; ini_parse_quantity("1G");';

        $this->assertSame([
            '$_SERVER', 'DateTimeImmutable', 'STDERR', 'SplFileObject', '`', 'echo', 'eval', 'exit', 'file_get_contents',
            'getenv', 'global', 'https://example.com/', 'print_r', 'require', 'static', 'time',
        ], $this->findSideEffects($code));
    }

    /**
     * @return list<string>
     */
    private function findSideEffects(string $code): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code, TOKEN_PARSE),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));
        $names = [];

        foreach ($tokens as $index => $token) {
            $name = ltrim($token->text, '\\');
            $before = $tokens[$index - 1] ?? null;
            $after = $tokens[$index + 1] ?? null;

            $isFunction = $after?->is('(') === true
                && $before?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW]) !== true
                && preg_match(self::FUNCTIONS, $name) === 1;

            $isClass = ($before?->is(T_NEW) === true || $after?->is(T_DOUBLE_COLON) === true)
                && preg_match(self::CLASSES, $name) === 1;

            $isUrl = $token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]) && str_contains($name, '://');

            // The classes are final, so "static" has no other use than in front of a function.
            $isState = $token->is(T_STATIC) && $after?->is([T_FN, T_FUNCTION]) !== true;

            if ($isFunction || $isClass || $isUrl || $isState
                || $token->is([T_ECHO, T_PRINT, T_EXIT, T_INLINE_HTML, T_OPEN_TAG_WITH_ECHO, T_GLOBAL])
                // They run code that this test does not read.
                || $token->is([T_EVAL, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE])
                || in_array($name, self::NAMES, true)) {
                $names[] = $name;
            }
        }

        $names = array_unique($names);
        sort($names);

        return $names;
    }
}
