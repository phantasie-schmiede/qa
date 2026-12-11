<?php

declare(strict_types=1);

/*
 * This file is part of PSBits QA.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use PhpCsFixer\Tokenizer\Tokens;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use PSBits\Qa\PhpCsFixer\Fixer\DocblockOpeningFixer;

final class DocblockOpeningFixerTest extends TestCase
{
    /**
     * @throws ExpectationFailedException
     */
    public function testFixIsIdempotent(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /** @return list<array<string, mixed>>
                 * @throws \RuntimeException
                 */
                public function run(): array
                {
                    return [];
                }
            }
            php;
        $fixer = new DocblockOpeningFixer();
        $once  = $this->fix($fixer, $code);

        self::assertSame($once, $this->fix($fixer, $once));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testKeepsADocblockWithABareOpeningLine(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.
                 */
                public function run(): void
                {
                }
            }
            php;

        self::assertSame($code, $this->fix(new DocblockOpeningFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testKeepsASingleLineDocblock(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /** @var list<array<string, mixed>> */
                private array $items = [];
            }
            php;

        self::assertSame($code, $this->fix(new DocblockOpeningFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLiftsAnInlineDescription(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /** Counts the items.
                 * @return int
                 */
                public function run(): int
                {
                    return 0;
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            final class Service
            {
                /**
                 * Counts the items.
                 * @return int
                 */
                public function run(): int
                {
                    return 0;
                }
            }
            php, $this->fix(new DocblockOpeningFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLiftsAnInlineTag(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /** @return list<array<string, mixed>>
                 * @throws \RuntimeException
                 */
                public function run(): array
                {
                    return [];
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            final class Service
            {
                /**
                 * @return list<array<string, mixed>>
                 * @throws \RuntimeException
                 */
                public function run(): array
                {
                    return [];
                }
            }
            php, $this->fix(new DocblockOpeningFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLiftsATwoLineDocblock(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /** @return int
                 */
                public function run(): int
                {
                    return 0;
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            final class Service
            {
                /**
                 * @return int
                 */
                public function run(): int
                {
                    return 0;
                }
            }
            php, $this->fix(new DocblockOpeningFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLiftsWithWindowsLineEndings(): void
    {
        $code = str_replace("\n", "\r\n", <<<'php'
            <?php

            final class Service
            {
                /** @return int
                 * @throws \RuntimeException
                 */
                public function run(): int
                {
                    return 0;
                }
            }
            php);

        self::assertSame(str_replace("\n", "\r\n", <<<'php'
            <?php

            final class Service
            {
                /**
                 * @return int
                 * @throws \RuntimeException
                 */
                public function run(): int
                {
                    return 0;
                }
            }
            php), $this->fix(new DocblockOpeningFixer(), $code));
    }

    private function fix(
        DocblockOpeningFixer $fixer,
        string               $code,
    ): string {
        $tokens = Tokens::fromCode($code);
        $fixer->fix(new SplFileInfo(__FILE__), $tokens);

        return $tokens->generateCode();
    }
}
