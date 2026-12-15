<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rollgate\Exception\InvalidFlagException;
use Rollgate\Flag;
use Rollgate\FlagdDocument;

final class FlagdDocumentTest extends TestCase
{
    public function testParsesFlagsAndInlinesEvaluators(): void
    {
        $json = <<<'JSON'
        {
          "$schema": "https://flagd.dev/schema/v0/flags.json",
          "flags": {
            "new-checkout": {
              "state": "ENABLED",
              "variants": {"on": true, "off": false},
              "defaultVariant": "off",
              "targeting": {"if": [{"$ref": "isStaff"}, "on", null]}
            },
            "banner": {
              "variants": {"a": "Hello", "b": "Hi"},
              "defaultVariant": "a"
            }
          },
          "$evaluators": {
            "isStaff": {"ends_with": [{"var": "email"}, "@example.com"]}
          }
        }
        JSON;

        $flags = FlagdDocument::parse($json);

        self::assertSame(['new-checkout', 'banner'], array_keys($flags));
        self::assertSame(
            ['if' => [['ends_with' => [['var' => 'email'], '@example.com']], 'on', null]],
            $flags['new-checkout']->targeting,
        );
        self::assertTrue($flags['banner']->enabled);
    }

    public function testParsesTheExampleFile(): void
    {
        $flags = FlagdDocument::parse((string) file_get_contents(__DIR__.'/../../examples/flags.json'));

        self::assertSame(['new-checkout', 'search-backend', 'max-upload-mb'], array_keys($flags));
    }

    public function testDumpThenParseIsLossless(): void
    {
        $flags = [
            Flag::boolean('a', true),
            new Flag('b', false, ['small' => 1.0, 'big' => 2.5], 'small', ['fractional' => [['small', 50], ['big', 50]]], ['owner' => 'me']),
        ];

        $parsed = FlagdDocument::parse(FlagdDocument::dump($flags));

        self::assertEquals($flags[0], $parsed['a']);
        self::assertEquals($flags[1], $parsed['b']);
        self::assertSame(1.0, $parsed['b']->variants['small']);
    }

    public function testDumpsAnEmptyFlagsObject(): void
    {
        self::assertStringContainsString('"flags": {}', FlagdDocument::dump([]));
    }

    public function testRejectsUnknownEvaluator(): void
    {
        $this->expectException(InvalidFlagException::class);
        $this->expectExceptionMessage('unknown evaluator "nope"');

        FlagdDocument::parse('{"flags": {"a": {"variants": {"on": true}, "targeting": {"$ref": "nope"}}}}');
    }

    public function testRejectsCircularEvaluators(): void
    {
        $this->expectException(InvalidFlagException::class);

        FlagdDocument::parse('{"flags": {"a": {"variants": {"on": true}, "targeting": {"$ref": "x"}}}, "$evaluators": {"x": {"$ref": "x"}}}');
    }

    public function testRejectsInvalidJson(): void
    {
        $this->expectException(InvalidFlagException::class);

        FlagdDocument::parse('{nope');
    }

    public function testRequiresFlags(): void
    {
        $this->expectException(InvalidFlagException::class);

        FlagdDocument::parse('{"flag": {}}');
    }
}
